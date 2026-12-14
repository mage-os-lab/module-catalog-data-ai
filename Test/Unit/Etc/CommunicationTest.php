<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Etc;

use Laminas\Code\Reflection\ClassReflection;
use Magento\Framework\Reflection\TypeProcessor;
use PHPUnit\Framework\TestCase;

class CommunicationTest extends TestCase
{
    public function testMagentoCanReadEnrichmentRequestTypes(): void
    {
        $config = simplexml_load_file(dirname(__DIR__, 3) . '/etc/communication.xml');
        $topic = $config->xpath('/config/topic[@name="mageos.product.enrich"]')[0];
        $request = new ClassReflection((string) $topic['request']);
        $processor = new TypeProcessor();

        foreach (['getId' => 'int', 'getOverwrite' => 'bool', 'getStoreId' => 'int'] as $getter => $type) {
            $metadata = $processor->getGetterReturnType($request->getMethod($getter));
            self::assertSame($type, $metadata['type'], $getter);
        }
    }
}
