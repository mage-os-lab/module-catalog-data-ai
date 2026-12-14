<?php

/**
 * Copyright © 2025 MageOS. All rights reserved.
 */

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\ResourceModel\Enrichment;

use Magento\Framework\Model\ResourceModel\Db\Collection\AbstractCollection;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Model\Enrichment;
use MageOS\CatalogDataAI\Model\ResourceModel\Enrichment as EnrichmentResource;

class Collection extends AbstractCollection
{
    /**
     * @return void
     */
    protected function _construct(): void
    {
        $this->_init(Enrichment::class, EnrichmentResource::class);
    }

    /**
     * Load the decision for exactly one product and generation input.
     *
     * @param int $productId
     * @param string $hash
     * @param string $attributeCode
     * @param int $storeId
     * @return EnrichmentInterface|null
     */
    public function findReview(
        int $productId,
        string $hash,
        string $attributeCode,
        int $storeId
    ): ?EnrichmentInterface {
        $this->addFieldToFilter('product_id', $productId)
            ->addFieldToFilter('prompt_hash', $hash)
            ->addFieldToFilter('attribute_code', $attributeCode)
            ->addFieldToFilter('store_id', $storeId)
            ->setPageSize(1);

        /** @var Enrichment $item */
        $item = $this->getFirstItem();
        return $item->getEntityId() !== null ? $item : null;
    }
}
