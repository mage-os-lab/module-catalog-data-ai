<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Integration\Model;

use Magento\Catalog\Model\Product;
use Magento\CatalogRule\Model\Rule\Condition\Combine;
use Magento\CatalogRule\Model\Rule\Condition\Product as ProductCondition;
use Magento\Framework\App\RequestInterface;
use Magento\Rule\Model\Action\Collection;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\CatalogDataAI\Controller\Adminhtml\ExtractionRule\Save as SaveExtractionRule;
use MageOS\CatalogDataAI\Controller\Adminhtml\PromptRule\Save as SavePromptRule;
use MageOS\CatalogDataAI\Model\ExtractionRule;
use MageOS\CatalogDataAI\Model\Product\PromptResolver;
use MageOS\CatalogDataAI\Model\PromptRule;
use MageOS\CatalogDataAI\Model\ResourceModel\ExtractionRule as ExtractionResource;
use MageOS\CatalogDataAI\Model\ResourceModel\PromptRule as PromptResource;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class RuleTest extends TestCase
{
    public function testPromptPriorityRespectsStoreAndProductAfterReload(): void
    {
        $om = Bootstrap::getObjectManager();
        $resource = $om->get(PromptResource::class);
        $om->get(RequestInterface::class)->setPostValue([
            'rule_id' => '',
            'name' => 'Default',
            'attribute_code' => 'description',
            'store_ids' => ['0'],
            'is_active' => 1,
            'priority' => 1,
            'prompt' => 'Describe the product',
        ]);
        $om->create(SavePromptRule::class)->execute();

        $specific = $om->create(PromptRule::class);
        $specific->setData([
            'name' => 'Mugs',
            'attribute_code' => 'description',
            'store_ids' => '1',
            'is_active' => 1,
            'priority' => 10,
            'prompt' => 'Describe the mug',
        ]);
        $specific->loadPost($this->mugConditions());
        $resource->save($specific);

        $loaded = $om->create(PromptRule::class);
        $resource->load($loaded, $specific->getId());
        self::assertInstanceOf(Collection::class, $loaded->getActions());
        $product = $om->create(Product::class);
        $product->setSku('mug')->setStoreId(1);
        $resolver = $om->get(PromptResolver::class);
        self::assertSame('Describe the mug', $resolver->resolve('description', $product));
        $product->setStoreId(0);
        self::assertSame('Describe the product', $resolver->resolve('description', $product));
        $product->setStoreId(1)->setSku('bowl');
        self::assertSame('Describe the product', $resolver->resolve('description', $product));
    }

    public function testExtractionRuleCanBeSavedWithAndWithoutConditions(): void
    {
        $om = Bootstrap::getObjectManager();
        $resource = $om->get(ExtractionResource::class);
        $om->get(RequestInterface::class)->setPostValue([
            'rule_id' => '',
            'name' => 'Color',
            'source_attributes' => ['description'],
            'target_attribute' => 'color',
            'extraction_prompt' => 'Find the color',
            'store_ids' => ['1', '2'],
        ]);
        $om->create(SaveExtractionRule::class)->execute();

        $loaded = $om->create(ExtractionRule::class);
        $resource->load($loaded, 'Color', 'name');
        self::assertNotNull($loaded->getId());
        $product = $om->create(Product::class);
        $product->setSku('bowl');
        self::assertInstanceOf(Collection::class, $loaded->getActions());
        self::assertTrue($loaded->matchesProduct($product));
        self::assertTrue($loaded->matchesStore(2));
        self::assertFalse($loaded->matchesStore(3));

        $loaded->loadPost($this->mugConditions());
        $resource->save($loaded);
        $updated = $om->create(ExtractionRule::class);
        $resource->load($updated, $loaded->getId());
        self::assertFalse($updated->matchesProduct($product));
        $product->setSku('mug');
        self::assertTrue($updated->matchesProduct($product));
    }

    private function mugConditions(): array
    {
        return ['conditions' => [
            '1' => ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1'],
            '1--1' => [
                'type' => ProductCondition::class,
                'attribute' => 'sku',
                'operator' => '==',
                'value' => 'mug',
            ],
        ]];
    }
}
