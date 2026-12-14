<?php

/**
 * Copyright © 2025 MageOS. All rights reserved.
 */

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterfaceFactory;
use MageOS\CatalogDataAI\Api\EnrichmentRepositoryInterface;
use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Model\ResourceModel\Enrichment\CollectionFactory;

class EnrichmentRecorder
{
    /**
     * @param EnrichmentRepositoryInterface $enrichmentRepository
     * @param EnrichmentInterfaceFactory $enrichmentFactory
     * @param Config $config
     * @param CollectionFactory $collectionFactory
     */
    public function __construct(
        private readonly EnrichmentRepositoryInterface $enrichmentRepository,
        private readonly EnrichmentInterfaceFactory $enrichmentFactory,
        private readonly Config $config,
        private readonly CollectionFactory $collectionFactory
    ) {
    }

    /**
     * Find a reusable generation for this attribute and store, regardless of product.
     *
     * @param string $hash
     * @param string $attributeCode
     * @param int $storeId
     * @return EnrichmentInterface|null
     */
    public function findByHash(string $hash, string $attributeCode, int $storeId): ?EnrichmentInterface
    {
        return $this->enrichmentRepository->getByHash($hash, $attributeCode, $storeId);
    }

    /**
     * Find this product's review, including any edit or denial.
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
        return $this->collectionFactory->create()->findReview($productId, $hash, $attributeCode, $storeId);
    }

    /**
     * Record generated text using the configured approval workflow.
     *
     * @param int $productId
     * @param int $storeId
     * @param string $attributeCode
     * @param string $promptHash
     * @param string $parsedPrompt
     * @param string $generatedValue
     * @return EnrichmentInterface
     */
    public function record(
        int $productId,
        int $storeId,
        string $attributeCode,
        string $promptHash,
        string $parsedPrompt,
        string $generatedValue
    ): EnrichmentInterface {
        $status = $this->config->isApprovalRequired()
            ? EnrichmentInterface::STATUS_PENDING
            : EnrichmentInterface::STATUS_APPROVED;

        return $this->recordWithStatus(
            $productId,
            $storeId,
            $attributeCode,
            $promptHash,
            $parsedPrompt,
            $generatedValue,
            $status
        );
    }

    /**
     * Persist a review record with its initial status.
     *
     * @param int $productId
     * @param int $storeId
     * @param string $attributeCode
     * @param string $promptHash
     * @param string $parsedPrompt
     * @param string $generatedValue
     * @param string $status
     * @return EnrichmentInterface
     */
    public function recordWithStatus(
        int $productId,
        int $storeId,
        string $attributeCode,
        string $promptHash,
        string $parsedPrompt,
        string $generatedValue,
        string $status
    ): EnrichmentInterface {
        $enrichment = $this->enrichmentFactory->create();
        $enrichment->setProductId($productId);
        $enrichment->setStoreId($storeId);
        $enrichment->setAttributeCode($attributeCode);
        $enrichment->setPromptHash($promptHash);
        $enrichment->setParsedPrompt($parsedPrompt);
        $enrichment->setGeneratedValue($generatedValue);
        $enrichment->setStatus($status);

        return $this->enrichmentRepository->save($enrichment);
    }
}
