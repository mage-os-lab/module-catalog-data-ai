<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use Magento\Framework\MessageQueue\PublisherInterface;

class Publisher
{
    public const TOPIC_NAME = 'mageos.product.enrich';
    public const EXTRACTION_TOPIC = 'mageos.product.extract';

    /**
     * Publisher constructor.
     */
    public function __construct(
        private readonly PublisherInterface $publisher,
        private readonly RequestFactory     $requestFactory,
    ) {
    }

    public function execute(int|string $productId, bool $overwrite = false, int $storeId = 0): void
    {
        $this->publish(self::TOPIC_NAME, $productId, $overwrite, $storeId);
    }

    /**
     * Schedule structured attribute extraction for review.
     *
     * @param int|string $productId
     * @param int $storeId
     * @return void
     */
    public function extract(int|string $productId, int $storeId): void
    {
        $this->publish(self::EXTRACTION_TOPIC, $productId, false, $storeId);
    }

    /**
     * Publish the product request to the selected operation's topic.
     *
     * @param string $topic
     * @param int|string $productId
     * @param bool $overwrite
     * @param int $storeId
     * @return void
     */
    private function publish(string $topic, int|string $productId, bool $overwrite, int $storeId): void
    {
        $request = $this->requestFactory->create([
            'id' => (int)$productId,
            'overwrite' => $overwrite,
            'storeId' => $storeId,
        ]);
        $this->publisher->publish($topic, $request);
    }
}
