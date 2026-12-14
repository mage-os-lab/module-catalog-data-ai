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
