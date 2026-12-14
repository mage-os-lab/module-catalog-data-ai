<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Integration\Model;

use Magento\Catalog\Model\Product;
use Magento\CatalogRule\Model\Rule\Condition\Combine;
use Magento\CatalogRule\Model\Rule\Condition\Product as ProductCondition;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\LayoutInterface;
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

        $om->get(RequestInterface::class)->setPostValue([
            'rule_id' => '',
            'name' => 'Mugs',
            'attribute_code' => 'description',
            'store_ids' => '1',
            'is_active' => 1,
            'priority' => 10,
            'prompt' => 'Describe the mug',
            'rule' => $this->mugConditions(),
        ]);
        $om->create(SavePromptRule::class)->execute();

        $loaded = $om->create(PromptRule::class);
        $resource->load($loaded, 'Mugs', 'name');
        self::assertNotNull($loaded->getId());
        $this->assertConditionsRendered('prompt', (int)$loaded->getId());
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
        $originalConditions = $loaded->getData('conditions_serialized');
        self::assertTrue($loaded->matchesProduct($product));
        self::assertTrue($loaded->matchesStore(2));
        self::assertFalse($loaded->matchesStore(3));

        $om->get(RequestInterface::class)->setPostValue([
            'rule_id' => $loaded->getId(),
            'conditions_serialized' => $originalConditions,
            'rule' => $this->mugConditions(),
        ]);
        $om->create(SaveExtractionRule::class)->execute();
        $updated = $om->create(ExtractionRule::class);
        $resource->load($updated, $loaded->getId());
        $savedConditions = $updated->getData('conditions_serialized');
        $this->assertConditionsRendered('extraction', (int)$updated->getId());
        self::assertFalse($updated->matchesProduct($product));
        $product->setSku('mug');
        self::assertTrue($updated->matchesProduct($product));

        $om->get(RequestInterface::class)->setPostValue([
            'rule_id' => $updated->getId(),
            'conditions_serialized' => $savedConditions,
            'rule' => ['conditions' => ['1' => ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1']]],
        ]);
        $om->create(SaveExtractionRule::class)->execute();
        $cleared = $om->create(ExtractionRule::class);
        $resource->load($cleared, $updated->getId());
        self::assertTrue($cleared->matchesProduct($product->setSku('bowl')));
    }

    private function assertConditionsRendered(string $type, int $ruleId): void
    {
        $om = Bootstrap::getObjectManager();
        $om->get(RequestInterface::class)->setParam('rule_id', $ruleId);
        $layout = $om->create(LayoutInterface::class);
        $layout->getUpdate()->load(['catalogai_' . $type . 'rule_edit']);
        $layout->generateXml();
        $layout->generateElements();
        $html = $layout->getBlock('catalogai_' . $type . '_conditions')->toHtml();
        self::assertStringContainsString('data-form-part="mageos_catalogai_' . $type . '_rule_form"', $html);
        self::assertStringContainsString('rule[conditions][1--1--1][value]', $html);
        self::assertStringContainsString('value="mug"', $html);
    }

    private function mugConditions(): array
    {
        return ['conditions' => [
            '1' => ['type' => Combine::class, 'aggregator' => 'all', 'value' => '1'],
            '1--1' => ['type' => Combine::class, 'aggregator' => 'any', 'value' => '1'],
            '1--1--1' => [
                'type' => ProductCondition::class,
                'attribute' => 'sku',
                'operator' => '==',
                'value' => 'mug',
            ],
        ]];
    }
}
