<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use MageOS\CatalogDataAI\Api\ProductContextBuilderInterface;
use MageOS\CatalogDataAI\Model\Config;

class ProductContextBuilder implements ProductContextBuilderInterface
{
    /**
     * @param Config $config
     */
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * @inheritdoc
     */
    public function build(Product $product): string
    {
        $maxLength = $this->config->getContextValueMaxLength();
        $lines = [];

        /** @var Attribute $attribute */
        foreach ($product->getAttributes() as $attribute) {
            if (!$attribute->getIsVisibleOnFront() && !$attribute->getIsSearchable()) {
                continue;
            }

            $code = $attribute->getAttributeCode();
            $value = $product->getDataUsingMethod($code);
            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $input = $attribute->getFrontendInput();
            if (is_array($value) && $input !== 'multiselect') {
                continue;
            }
            if (in_array($input, ['select', 'multiselect', 'boolean'], true)) {
                $value = $this->getOptionLabel($product, $attribute, $value);
            }
            if (!is_scalar($value) && !$value instanceof \Stringable) {
                continue;
            }
            $value = trim((string)$value);
            if ($value === '') {
                continue;
            }
            if ($maxLength > 0 && mb_strlen($value) > $maxLength) {
                $value = mb_substr($value, 0, $maxLength) . '...';
            }

            $lines[] = ($attribute->getStoreLabel($product->getStoreId()) ?: $code) . ': ' . $value;
        }

        return implode("\n", $lines);
    }

    /**
     * Resolve options in the product's store without leaking it to the next queue item.
     *
     * @param Product $product
     * @param Attribute $attribute
     * @param mixed $value
     * @return string
     */
    private function getOptionLabel(Product $product, Attribute $attribute, mixed $value): string
    {
        $storeId = $attribute->getData('store_id');
        $attribute->setData('store_id', $product->getStoreId());
        try {
            // Before save a multiselect can still be an array of option IDs.
            $label = is_array($value)
                ? $attribute->getSource()->getOptionText(implode(',', $value))
                : $attribute->getFrontend()->getValue($product);
            return is_array($label) ? implode(', ', $label) : (string)$label;
        } finally {
            if ($storeId === null) {
                $attribute->unsetData('store_id');
            } else {
                $attribute->setData('store_id', $storeId);
            }
        }
    }
}
