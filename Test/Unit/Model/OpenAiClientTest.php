<?php

/**
 * Copyright © 2025 Mage-OS. All rights reserved.
 */

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Model;

use GuzzleHttp\Psr7\Response;
use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Model\OpenAiClient;
use OpenAI\Exceptions\ErrorException;
use OpenAI\Exceptions\RateLimitException;
use OpenAI\Exceptions\ServerException;
use OpenAI\Factory;
use OpenAI\Resources\Chat;
use OpenAI\Responses\Chat\CreateResponse;
use OpenAI\Responses\Meta\MetaInformation;
use OpenAI\Testing\ClientFake;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class OpenAiClientTest extends TestCase
{
    private Config $config;
    private OpenAiClient $client;

    protected function setUp(): void
    {
        $this->config = $this->createStub(Config::class);

        // OpenAI\Factory is final — use a real instance (it has no side effects in constructor)
        $this->client = new OpenAiClient(
            new Factory(),
            $this->config
        );
    }

    public function testExtractUsesJsonModeAndAcceptsAResponseWithoutRateLimitHeaders(): void
    {
        $sdk = new ClientFake([
            CreateResponse::fake([
                'choices' => [['message' => ['content' => '{"value":"Blue"}']]],
            ], MetaInformation::from([])),
        ]);
        $client = $this->getMockBuilder(OpenAiClient::class)
            ->setConstructorArgs([new Factory(), $this->config])
            ->onlyMethods(['getChat'])
            ->getMock();
        $client->expects(self::once())->method('getChat')->willReturn($sdk->chat());

        self::assertSame('Blue', $client->extract('Extract color'));
        $sdk->assertSent(Chat::class, static function (string $method, array $parameters): bool {
            return $method === 'create'
                && $parameters['response_format'] === ['type' => 'json_object']
                && $parameters['messages'][1]['content'] === 'Extract color';
        });
    }

    public function testStrToSecondsFullFormat(): void
    {
        $result = $this->client->strToSeconds('1h2m3s');

        $this->assertSame(3723, $result);
    }

    public function testStrToSecondsSecondsOnly(): void
    {
        $result = $this->client->strToSeconds('30s');

        $this->assertSame(30, $result);
    }

    public function testStrToSecondsEmptyString(): void
    {
        $result = $this->client->strToSeconds('');

        $this->assertSame(0, $result);
    }

    public function testBuildBatchSchemaCreatesRequiredStringProperties(): void
    {
        $prompts = [
            'description' => 'Write a description',
            'meta_title' => 'Write a meta title',
        ];

        $schema = $this->client->buildBatchSchema($prompts);

        $this->assertSame('object', $schema['type']);
        $this->assertFalse($schema['additionalProperties']);
        $this->assertSame(['description', 'meta_title'], $schema['required']);
        $this->assertSame('string', $schema['properties']['description']['type']);
        $this->assertSame('Write a description', $schema['properties']['description']['description']);
        $this->assertSame('string', $schema['properties']['meta_title']['type']);
    }

    public function testBuildBatchPromptCombinesContextAndInstructions(): void
    {
        $context = "Name: Widget\nSKU: ABC";
        $prompts = [
            'description' => 'Describe this product',
            'meta_title' => 'Write a title',
        ];

        $result = $this->client->buildBatchPrompt($context, $prompts);

        $this->assertStringContainsString('Product information:', $result);
        $this->assertStringContainsString("Name: Widget\nSKU: ABC", $result);
        $this->assertStringContainsString('description: Describe this product', $result);
        $this->assertStringContainsString('meta_title: Write a title', $result);
    }

    public function testParseBatchResponseValidJson(): void
    {
        $json = '{"description": "A great widget", "meta_title": "Widget Title"}';
        $requested = ['description' => 'prompt1', 'meta_title' => 'prompt2'];

        $result = $this->client->parseBatchResponse($json, $requested);

        $this->assertSame([
            'description' => 'A great widget',
            'meta_title' => 'Widget Title',
        ], $result);
    }

    public function testParseBatchResponseFiltersUnrequestedKeys(): void
    {
        $json = '{"description": "text", "meta_title": "title", "extra": "ignored"}';
        $requested = ['description' => 'prompt1', 'meta_title' => 'prompt2'];

        $result = $this->client->parseBatchResponse($json, $requested);

        $this->assertArrayNotHasKey('extra', $result);
        $this->assertCount(2, $result);
    }

    public function testParseBatchResponseInvalidJsonReturnsEmpty(): void
    {
        $result = $this->client->parseBatchResponse('not json', ['description' => 'p']);

        $this->assertSame([], $result);
    }

    public function testParseBatchResponseNullReturnsEmpty(): void
    {
        $result = $this->client->parseBatchResponse(null, ['description' => 'p']);

        $this->assertSame([], $result);
    }

    public function testBatchReturnsOnlyRequestedNonBlankStringsIncludingZero(): void
    {
        $sdk = new ClientFake([
            CreateResponse::fake(['choices' => [['message' => [
                'content' => '{"title":"0","empty":"  ","array":[],"number":3,"other":"ignore","missing":null}',
            ]]]], MetaInformation::from([])),
        ]);
        $client = $this->mockClient($sdk);
        $fields = array_fill_keys(['title', 'empty', 'array', 'number', 'missing'], 'Write');
        self::assertSame(['title' => '0'], $client->generateBatch('System', 'Mug', $fields));
        $sdk->assertSent(Chat::class, static function (string $method, array $parameters) use ($fields): bool {
            $format = $parameters['response_format'];
            return $method === 'create'
                && $format['type'] === 'json_schema'
                && $format['json_schema']['strict'] === true
                && $format['json_schema']['schema']['required'] === array_keys($fields);
        });
    }

    public function testUnsupportedStructuredOutputAllowsIndividualFallback(): void
    {
        $sdk = new ClientFake([
            new ErrorException(['message' => "response_format 'json_schema' is not supported"], new Response(400)),
        ]);
        $client = $this->mockClient($sdk);
        $client->expects(self::never())->method('wait');
        self::assertSame([], $client->generateBatch('System', 'Mug', ['name' => 'Name']));
        $sdk->assertSent(Chat::class, 1);
    }

    public function testBatchRetriesOnlyTheThrottledCall(): void
    {
        $sdk = new ClientFake([
            new RateLimitException(new Response(429, ['retry-after-ms' => '125'])),
            CreateResponse::fake([
                'choices' => [['message' => ['content' => '{"name":"Mug"}']]],
            ], MetaInformation::from([])),
        ]);
        $client = $this->mockClient($sdk);
        $client->expects(self::once())->method('wait')->with(0.125);
        self::assertSame(['name' => 'Mug'], $client->generateBatch('System', 'Mug', ['name' => 'Name']));
        $sdk->assertSent(Chat::class, 2);
    }

    public function testBatchStopsAfterASecondTransientFailure(): void
    {
        $error = new ServerException(new Response(503));
        $sdk = new ClientFake([new ServerException(new Response(503)), $error]);
        $client = $this->mockClient($sdk);
        $client->expects(self::once())->method('wait')->with(1.0);
        $this->expectExceptionObject($error);
        $client->generateBatch('System', 'Mug', ['name' => 'Name']);
    }

    public function testInvalidModelAndLongRateLimitsDoNotTriggerBatchFallback(): void
    {
        foreach ([
            new ErrorException(['message' => 'Invalid model'], new Response(400)),
            new RateLimitException(new Response(429, ['Retry-After' => '10'])),
        ] as $error) {
            $sdk = new ClientFake([$error]);
            $client = $this->mockClient($sdk);
            $client->expects(self::never())->method('wait');
            try {
                $client->generateBatch('System', 'Mug', ['name' => 'Name']);
                self::fail('Expected the provider error');
            } catch (ErrorException | RateLimitException $caught) {
                self::assertSame($error, $caught);
            }
            $sdk->assertSent(Chat::class, 1);
        }
    }

    public function testResetDurationsRequireACompleteMatch(): void
    {
        self::assertSame(0.25, $this->client->strToSeconds('250ms'));
        self::assertSame(1.5, $this->client->strToSeconds('1.5s'));
        self::assertSame(90, $this->client->strToSeconds('1m30s'));
        self::assertSame(62.25, $this->client->strToSeconds('1m2s250ms'));
        self::assertSame(0, $this->client->strToSeconds('3s invalid'));
        self::assertSame(0, $this->client->strToSeconds('250msx'));
    }

    public function testMissingOrIncompleteLimitsDoNotDelayTheClient(): void
    {
        $client = $this->mockClient();
        $client->expects(self::never())->method('wait');
        $client->backoff(MetaInformation::from([]));
        $client->backoff(MetaInformation::from(['x-ratelimit-remaining-requests' => ['0']]));
        $client->backoff(MetaInformation::from([
            'x-ratelimit-remaining-tokens' => ['2000'],
            'x-ratelimit-reset-tokens' => ['30s'],
        ]));
    }

    public function testSuccessfulResponseWaitsOnceForTheLongerResetWithinTheCap(): void
    {
        $client = $this->mockClient();
        $delays = [];
        $client->expects(self::exactly(2))->method('wait')
            ->willReturnCallback(static function (float $seconds) use (&$delays): void {
                $delays[] = $seconds;
            });
        foreach (['1.5s', '1h'] as $reset) {
            $client->backoff(MetaInformation::from([
                'x-ratelimit-remaining-requests' => ['0'],
                'x-ratelimit-reset-requests' => ['250ms'],
                'x-ratelimit-remaining-tokens' => ['100'],
                'x-ratelimit-reset-tokens' => [$reset],
            ]));
        }
        self::assertSame([1.5, 2.0], $delays);
    }

    public function testGenerationRetriesThrottlingAfterFractionalReset(): void
    {
        $sdk = new ClientFake([
            new RateLimitException(new Response(429, [
                'x-ratelimit-remaining-requests' => '0',
                'x-ratelimit-reset-requests' => '250ms',
            ])),
            CreateResponse::fake(['choices' => [['message' => ['content' => 'Mug']]]], MetaInformation::from([])),
        ]);
        $client = $this->mockClient($sdk);
        $client->expects(self::once())->method('wait')->with(0.25);
        self::assertSame('Mug', $client->generate('System', 'Describe'));
        $sdk->assertSent(Chat::class, 2);
    }

    public function testExtractionPropagatesTheSecondTransientFailure(): void
    {
        $retryFailed = new ServerException(new Response(503));
        $sdk = new ClientFake([new ServerException(new Response(503)), $retryFailed]);
        $client = $this->mockClient($sdk);
        $client->expects(self::once())->method('wait')->with(1.0);
        $this->expectExceptionObject($retryFailed);
        $client->extract('Color');
    }

    public function testExplicitRetryDelayTakesPrecedenceOverResetHeaders(): void
    {
        $sdk = new ClientFake([
            new RateLimitException(new Response(429, [
                'retry-after-ms' => '125',
                'x-ratelimit-remaining-requests' => '0',
                'x-ratelimit-reset-requests' => '30s',
            ])),
            CreateResponse::fake(['choices' => [['message' => ['content' => '{"value":"Blue"}']]]]),
        ]);
        $client = $this->mockClient($sdk);
        $client->expects(self::once())->method('wait')->with(0.125);
        self::assertSame('Blue', $client->extract('Color'));
        $sdk->assertSent(Chat::class, 2);
    }

    public function testInvalidRequestsAndLongRetryIntervalsFailImmediately(): void
    {
        $errors = [
            new ErrorException(['message' => 'Invalid model'], new Response(400)),
            new RateLimitException(new Response(429, ['Retry-After' => '3600'])),
        ];
        foreach ($errors as $error) {
            $sdk = new ClientFake([$error]);
            $client = $this->mockClient($sdk);
            $client->expects(self::never())->method('wait');
            try {
                $client->generate('System', 'Describe');
                self::fail('Expected the provider error');
            } catch (ErrorException | RateLimitException $caught) {
                self::assertSame($error, $caught);
            }
            $sdk->assertSent(Chat::class, 1);
        }
    }

    private function mockClient(?ClientFake $sdk = null): OpenAiClient&MockObject
    {
        $client = $this->getMockBuilder(OpenAiClient::class)
            ->setConstructorArgs([new Factory(), $this->config])
            ->onlyMethods(['getChat', 'wait'])
            ->getMock();
        if ($sdk !== null) {
            $client->expects(self::once())->method('getChat')->willReturn($sdk->chat());
        }
        return $client;
    }
}
