<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;

class ExtractionConsumer
{
    /**
     * @param AttributeExtractor $extractor
     * @param ProductRepositoryInterface $productRepository
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly AttributeExtractor $extractor,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    /**
     * Extract pending values without writing generated text to the product.
     *
     * @param Request $request
     * @return void
     */
    public function execute(Request $request): void
    {
        $previousStore = $this->storeManager->getStore();
        try {
            $this->storeManager->setCurrentStore($request->getStoreId());
            $product = $this->productRepository->getById($request->getId(), false, $request->getStoreId());
            $this->extractor->execute($product);
        } finally {
            $this->storeManager->setCurrentStore($previousStore);
        }
    }
}
