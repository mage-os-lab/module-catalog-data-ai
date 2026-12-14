<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Etc;

use MageOS\CatalogDataAI\Model\Product\Consumer;
use MageOS\CatalogDataAI\Model\Product\ExtractionConsumer;
use MageOS\CatalogDataAI\Model\Product\Publisher;
use PHPUnit\Framework\TestCase;

class QueueRoutingTest extends TestCase
{
    public function testTheProductWorkerDispatchesByTopic(): void
    {
        $etc = dirname(__DIR__, 3) . '/etc/';
        $consumer = simplexml_load_file($etc . 'queue_consumer.xml')->consumer;
        $bindings = simplexml_load_file($etc . 'queue_topology.xml');
        $topics = simplexml_load_file($etc . 'communication.xml');
        $publishers = simplexml_load_file($etc . 'queue_publisher.xml');

        self::assertSame('mageosEnrichProductProcessor', (string)$consumer['name']);
        // A consumer-level handler takes precedence over both topic handlers.
        self::assertFalse(isset($consumer['handler']));
        $handlers = [
            Publisher::TOPIC_NAME => Consumer::class,
            Publisher::EXTRACTION_TOPIC => ExtractionConsumer::class,
        ];
        foreach ($handlers as $topic => $handler) {
            self::assertCount(1, $publishers->xpath("//publisher[@topic='$topic']"));
            $binding = $bindings->xpath("//binding[@topic='$topic']")[0];
            self::assertSame((string)$consumer['queue'], (string)$binding['destination']);
            $handlerConfig = $topics->xpath("//topic[@name='$topic']/handler")[0];
            self::assertSame($handler, (string)$handlerConfig['type']);
            self::assertSame('execute', (string)$handlerConfig['method']);
        }
    }
}
