<?php

/**
 * Copyright © 2025 Mage-OS. All rights reserved.
 */

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Model;

use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Model\OpenAiClient;
use OpenAI\Factory;
use OpenAI\Resources\Chat;
use OpenAI\Responses\Chat\CreateResponse;
use OpenAI\Responses\Meta\MetaInformation;
use OpenAI\Testing\ClientFake;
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
}
