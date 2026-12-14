<?php

/**
 * Copyright © 2025 Mage-OS. All rights reserved.
 */

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model;

use MageOS\CatalogDataAI\Api\BatchAiClientInterface;
use OpenAI\Client;
use OpenAI\Contracts\Resources\ChatContract;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\RateLimitException;
use OpenAI\Exceptions\ServerException;
use OpenAI\Factory;
use OpenAI\Responses\Chat\CreateResponse;
use OpenAI\Responses\Meta\MetaInformation;
use Psr\Http\Message\ResponseInterface;

class OpenAiClient implements BatchAiClientInterface
{
    private const MAX_WAIT_SECONDS = 2.0;
    private const RETRYABLE_STATUSES = [408, 429, 500, 502, 503, 504];

    private Client $client;

    /**
     * @param Factory $clientFactory
     * @param Config $config
     */
    public function __construct(
        private readonly Factory $clientFactory,
        private readonly Config $config
    ) {
    }

    /**
     * Get the chat resource shared by text generation and extraction.
     *
     * @return ChatContract
     */
    protected function getChat(): ChatContract
    {
        return $this->getClient()->chat();
    }

    /**
     * Extract a single attribute value using JSON mode.
     *
     * @param string $prompt
     * @return string|null
     */
    public function extract(string $prompt): ?string
    {
        $response = $this->createCompletion([
            'model' => $this->config->getApiModel(),
            'temperature' => 0,
            'max_completion_tokens' => 256,
            'response_format' => ['type' => 'json_object'],
            'messages' => [
                [
                    'role' => 'developer',
                    'content' => 'Extract the requested value and return only a JSON object with a "value" key.',
                ],
                ['role' => 'user', 'content' => $prompt],
            ],
        ]);
        $decoded = json_decode($response->choices[0]->message->content ?? '', true);
        $value = $decoded['value'] ?? null;
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) && trim((string)$value) !== '' ? (string)$value : null;
    }

    /**
     * @inheritdoc
     */
    public function generate(string $systemPrompt, string $userPrompt): ?string
    {
        $response = $this->createCompletion([
            'model' => $this->config->getApiModel(),
            'temperature' => $this->config->getTemperature(),
            'frequency_penalty' => $this->config->getFrequencyPenalty(),
            'presence_penalty' => $this->config->getPresencePenalty(),
            'max_completion_tokens' => $this->config->getApiMaxTokens(),
            'messages' => [
                [
                    'role' => 'developer',
                    'content' => $systemPrompt,
                ],
                [
                    'role' => 'user',
                    'content' => $userPrompt,
                ],
            ],
        ]);

        $result = $response->choices[0] ?? null;
        return $result?->message?->content;
    }

    /**
     * Require a string response for every requested field.
     *
     * @param array $attributePrompts
     * @return array<string, mixed>
     */
    public function buildBatchSchema(array $attributePrompts): array
    {
        $properties = [];
        foreach ($attributePrompts as $code => $prompt) {
            $properties[$code] = ['type' => 'string', 'description' => $prompt];
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => array_keys($attributePrompts),
            'additionalProperties' => false,
        ];
    }

    /**
     * Combine shared product context with the individual instructions.
     *
     * @param string $productContext
     * @param array $attributePrompts
     * @return string
     */
    public function buildBatchPrompt(string $productContext, array $attributePrompts): string
    {
        $prompt = "Product information:\n" . $productContext . "\n\n"
            . "Generate content for each of the following product attributes:\n";

        foreach ($attributePrompts as $code => $instruction) {
            $prompt .= "\n{$code}: {$instruction}";
        }

        return $prompt;
    }

    /**
     * Keep valid results even when some fields need individual fallback.
     *
     * @param string|null $json
     * @param array $requestedKeys
     * @return array<string, string>
     */
    public function parseBatchResponse(?string $json, array $requestedKeys): array
    {
        $decoded = json_decode($json ?? '', true);

        if (!is_array($decoded)) {
            return [];
        }

        return array_filter(
            array_intersect_key($decoded, $requestedKeys),
            static fn ($value): bool => is_string($value) && trim($value) !== ''
        );
    }

    /**
     * @inheritdoc
     */
    public function generateBatch(
        string $systemPrompt,
        string $productContext,
        array $attributePrompts
    ): array {
        if (!$attributePrompts) {
            return [];
        }

        $parameters = [
            'model' => $this->config->getApiModel(),
            'temperature' => $this->config->getTemperature(),
            'frequency_penalty' => $this->config->getFrequencyPenalty(),
            'presence_penalty' => $this->config->getPresencePenalty(),
            'max_completion_tokens' => $this->config->getApiMaxTokens() * count($attributePrompts),
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => [
                    'name' => 'product_enrichment',
                    'strict' => true,
                    'schema' => $this->buildBatchSchema($attributePrompts),
                ],
            ],
            'messages' => [
                ['role' => 'developer', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $this->buildBatchPrompt($productContext, $attributePrompts)],
            ],
        ];

        try {
            $response = $this->createCompletion($parameters);
        } catch (ErrorException $error) {
            // Only a rejected structured format can be fixed by switching to plain text.
            if ($error->getStatusCode() === 400
                && preg_match('/response[_ ]format|json[_ ]schema|structured outputs?/i', $error->getMessage())
            ) {
                return [];
            }
            throw $error;
        }

        return $this->parseBatchResponse($response->choices[0]->message->content ?? null, $attributePrompts);
    }

    private function getClient(): Client
    {
        if (!isset($this->client)) {
            $this->client = $this->clientFactory
                ->withOrganization($this->config->getOrganizationId())
                ->withApiKey($this->config->getApiKey())
                ->withProject($this->config->getProjectId())
                ->make();
        }

        return $this->client;
    }

    /**
     * Retry one transient request without repeating product or review processing.
     *
     * @param array $parameters
     * @return CreateResponse
     */
    private function createCompletion(array $parameters): CreateResponse
    {
        $chat = $this->getChat();
        try {
            $response = $chat->create($parameters);
        } catch (RateLimitException | ServerException | ErrorException $error) {
            $http = $error->response ?? null;
            if ($http === null || !in_array($http->getStatusCode(), self::RETRYABLE_STATUSES, true)) {
                throw $error;
            }
            $delay = $this->retryDelay($http);
            if ($delay > self::MAX_WAIT_SECONDS) {
                // Do not block a product save or retry earlier than the provider requested.
                throw $error;
            }
            if ($delay > 0) {
                $this->wait($delay);
            }
            $response = $chat->create($parameters);
        }

        $this->backoff($response->meta());
        return $response;
    }

    /**
     * Prefer an explicit retry interval, then use the exhausted limits or a one-second fallback.
     *
     * @param ResponseInterface $response
     * @return float
     */
    private function retryDelay(ResponseInterface $response): float
    {
        $milliseconds = $response->getHeaderLine('retry-after-ms');
        if (is_numeric($milliseconds) && $milliseconds >= 0) {
            return (float)$milliseconds / 1000;
        }
        $retryAfter = $response->getHeaderLine('Retry-After');
        if (is_numeric($retryAfter) && $retryAfter >= 0) {
            return (float)$retryAfter;
        }
        if ($retryAfter !== '') {
            $date = \DateTimeImmutable::createFromFormat(\DateTimeInterface::RFC7231, $retryAfter);
            if ($date !== false) {
                return max(0, $date->getTimestamp() - time());
            }
        }
        return $this->resetDelay(MetaInformation::from($response->getHeaders())) ?: 1.0;
    }

    public function backoff(MetaInformation $meta): void
    {
        $seconds = min(self::MAX_WAIT_SECONDS, $this->resetDelay($meta));
        if ($seconds > 0) {
            $this->wait($seconds);
        }
    }

    /**
     * Request and token reset clocks run concurrently.
     *
     * @param MetaInformation $meta
     * @return float
     */
    private function resetDelay(MetaInformation $meta): float
    {
        $requests = $meta->requestLimit;
        $tokens = $meta->tokenLimit;
        return max(
            $requests !== null && $requests->remaining < 1 ? $this->strToSeconds($requests->reset ?? '') : 0,
            $tokens !== null && $tokens->remaining < 1000 ? $this->strToSeconds($tokens->reset ?? '') : 0
        );
    }

    /**
     * Wait for a bounded interval, including fractional seconds.
     *
     * @param float $seconds
     * @return void
     */
    protected function wait(float $seconds): void
    {
        usleep((int)ceil($seconds * 1_000_000));
    }

    public function strToSeconds(string $time): float|int
    {
        $pattern = '/\A(?:(\d+)h)?(?:(\d+)m)?(?:(\d+(?:\.\d+)?)s)?(?:(\d+(?:\.\d+)?)ms)?\z/';
        if (!preg_match($pattern, trim($time), $parts, PREG_UNMATCHED_AS_NULL)) {
            return 0;
        }
        return ($parts[1] ?? 0) * 3600 + ($parts[2] ?? 0) * 60 + ($parts[3] ?? 0) + ($parts[4] ?? 0) / 1000;
    }
}
