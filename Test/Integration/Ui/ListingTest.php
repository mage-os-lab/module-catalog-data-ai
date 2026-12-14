<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Integration\Ui;

use Magento\Framework\Api\Search\SearchResultInterface;
use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use Magento\Framework\View\Element\UiComponent\DataProvider\CollectionFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
class ListingTest extends TestCase
{
    public function testAllAdminListingsCanLoadTogether(): void
    {
        $factory = Bootstrap::getObjectManager()->get(CollectionFactory::class);
        $sources = [
            'catalogai_enrichment_listing_data_source' => 'entity_id',
            'mageos_catalogai_prompt_rule_listing_data_source' => 'rule_id',
            'mageos_catalogai_extraction_rule_listing_data_source' => 'rule_id',
        ];
        foreach ($sources as $source => $idField) {
            $collection = $factory->getReport($source);
            self::assertInstanceOf(SearchResultInterface::class, $collection);
            self::assertInstanceOf(AbstractCollection::class, $collection);
            self::assertSame($idField, $collection->getIdFieldName());
            $collection->setPageSize(1);
            self::assertIsArray($collection->getItems());
        }
    }
}
