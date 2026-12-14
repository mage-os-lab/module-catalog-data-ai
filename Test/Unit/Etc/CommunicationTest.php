<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Etc;

use Laminas\Code\Reflection\ClassReflection;
use Magento\Framework\Api\SimpleDataObjectConverter;
use Magento\Framework\Reflection\NameFinder;
use Magento\Framework\Reflection\TypeProcessor;
use MageOS\CatalogDataAI\Model\Product\Request;
use PHPUnit\Framework\TestCase;

class CommunicationTest extends TestCase
{
    public function testMagentoCanHydrateTheSerializedStoreId(): void
    {
        $request = new Request(42, true);
        self::assertSame(0, $request->getStoreId());

        $field = SimpleDataObjectConverter::snakeCaseToUpperCamelCase('store_id');
        $setter = (new NameFinder())->getSetterMethodName(new ClassReflection(Request::class), $field);
        $request->{$setter}(3);

        self::assertSame(3, $request->getStoreId());
        self::assertSame(42, $request->getId());
        self::assertTrue($request->getOverwrite());
    }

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
