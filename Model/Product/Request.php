<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use MageOS\CatalogDataAI\Api\RequestInterface;

/**
 * Data model for enrichment message queue.
 */
class Request implements RequestInterface
{
    /**
     * @param int $id
     * @param bool $overwrite
     * @param int $storeId
     */
    public function __construct(
        private readonly int $id,
        private readonly bool $overwrite,
        private int $storeId = 0
    ) {
    }

    /**
     * @inheritDoc
     */
    public function getId(): int
    {
        return $this->id;
    }

    /**
     * @inheritDoc
     */
    public function getOverwrite(): bool
    {
        return $this->overwrite;
    }

    /**
     * @inheritDoc
     */
    public function getStoreId(): int
    {
        return $this->storeId;
    }

    /**
     * Magento hydrates the queue's store_id field through a setter after construction.
     *
     * @param int $storeId
     * @return void
     */
    public function setStoreId(int $storeId): void
    {
        $this->storeId = $storeId;
    }
}
