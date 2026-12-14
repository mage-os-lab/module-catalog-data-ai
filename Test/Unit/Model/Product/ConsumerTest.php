<?php

/**
 * Copyright © 2025 Mage-OS. All rights reserved.
 */

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ProductRepository;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use MageOS\CatalogDataAI\Model\Product\Consumer;
use MageOS\CatalogDataAI\Model\Product\Enricher;
use MageOS\CatalogDataAI\Model\Product\Request;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConsumerTest extends TestCase
{
    private Enricher&MockObject $enricher;
    private ProductRepository&MockObject $productRepository;
    private Consumer $consumer;
    private int $currentStore = 0;

    protected function setUp(): void
    {
        $this->enricher = $this->createMock(Enricher::class);
        $this->enricher->method('getAttributes')->willReturn(['description', 'meta_title']);
        $this->productRepository = $this->createMock(ProductRepository::class);
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturnCallback(function (): StoreInterface {
            $store = $this->createStub(StoreInterface::class);
            $store->method('getId')->willReturn($this->currentStore);
            return $store;
        });
        $storeManager->method('setCurrentStore')->willReturnCallback(function ($store): void {
            $this->currentStore = $store instanceof StoreInterface ? (int)$store->getId() : $store;
        });
        $this->consumer = new Consumer($this->enricher, $this->productRepository, $storeManager);
    }

    public function testUnchangedContentSkipsSaveAcrossStoreViews(): void
    {
        $stores = [];
        $this->productRepository->expects(self::exactly(2))->method('getById')
            ->willReturnCallback(function ($id, $editMode, $storeId, $forceReload) use (&$stores) {
                self::assertSame(42, $id);
                self::assertFalse($editMode);
                self::assertTrue($forceReload);
                self::assertSame($this->currentStore, $storeId);
                $stores[] = $storeId;
                return $this->product();
            });
        $this->productRepository->expects(self::never())->method('save');
        $this->enricher->expects(self::exactly(2))->method('execute')
            ->willReturnCallback(function (Product $product): void {
                self::assertSame($this->currentStore === 2, (bool)$product->getData('mageos_catalogai_overwrite'));
                $product->setData('description', 'Existing');
                $product->setData('unrelated_flag', true);
            });

        $this->consumer->execute(new Request(42, false, 1));
        self::assertSame(0, $this->currentStore);
        $this->consumer->execute(new Request(42, true, 2));
        self::assertSame(0, $this->currentStore);
        self::assertSame([1, 2], $stores);
    }

    public function testSavesChangedTargetsOnceWithoutTheOverwriteFlag(): void
    {
        $product = $this->product();
        $this->productRepository->method('getById')->willReturn($product);
        $this->enricher->expects(self::once())->method('execute')
            ->willReturnCallback(static function (Product $product): void {
                self::assertTrue($product->getData('mageos_catalogai_overwrite'));
                $product->setData('description', 'Changed');
                $product->setData('meta_title', 'New title');
            });
        $this->productRepository->expects(self::once())->method('save')
            ->with($product)->willReturnCallback(function (Product $product) {
                self::assertSame(1, $this->currentStore);
                self::assertFalse($product->hasData('mageos_catalogai_overwrite'));
                return $product;
            });

        $this->consumer->execute(new Request(42, true, 1));
        self::assertSame(0, $this->currentStore);
    }

    public function testRestoresStoreAndClearsFlagOnFailure(): void
    {
        $this->currentStore = 3;
        $product = $this->product();
        $this->productRepository->method('getById')->willReturn($product);
        $this->productRepository->expects(self::never())->method('save');
        $failure = new \RuntimeException('Provider unavailable');
        $this->enricher->expects(self::once())->method('execute')->willThrowException($failure);

        try {
            $this->consumer->execute(new Request(42, true, 0));
            self::fail('Expected the original exception');
        } catch (\RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
        self::assertSame(3, $this->currentStore);
        self::assertFalse($product->hasData('mageos_catalogai_overwrite'));
    }

    private function product(): Product
    {
        // Keep Magento's real data and change tracking.
        $product = (new \ReflectionClass(Product::class))->newInstanceWithoutConstructor();
        $product->setData('description', 'Existing');
        $product->setDataChanges(false);
        return $product;
    }
}
