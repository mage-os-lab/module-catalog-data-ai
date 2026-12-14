<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ProductRepository;
use Magento\Store\Model\StoreManagerInterface;

class Consumer
{
    public function __construct(
        private readonly Enricher              $enricher,
        private readonly ProductRepository     $productRepository,
        private readonly StoreManagerInterface $storeManager
    ) {
    }

    public function execute(Request $request): void
    {
        $previousStore = $this->storeManager->getStore();
        $storeId = $request->getStoreId();
        try {
            $this->storeManager->setCurrentStore($storeId);
            // A long-running worker may have cached this product before a merchant edited it.
            /** @var Product $product */
            $product = $this->productRepository->getById($request->getId(), false, $storeId, true);
            $before = [];
            foreach ($this->enricher->getAttributes($storeId) as $code) {
                $before[$code] = $product->getData($code);
            }

            $this->enrich($product, $request->getOverwrite());
            foreach ($before as $code => $value) {
                if ($product->getData($code) !== $value) {
                    $this->productRepository->save($product);
                    break;
                }
            }
        } finally {
            $this->storeManager->setCurrentStore($previousStore);
        }
    }

    /**
     * Limit the overwrite flag to the current operation.
     *
     * @param Product $product
     * @param bool $overwrite
     * @return void
     */
    private function enrich(Product $product, bool $overwrite): void
    {
        if ($overwrite) {
            $product->setData('mageos_catalogai_overwrite', true);
        }
        try {
            $this->enricher->execute($product);
        } finally {
            $product->unsetData('mageos_catalogai_overwrite');
        }
    }
}
