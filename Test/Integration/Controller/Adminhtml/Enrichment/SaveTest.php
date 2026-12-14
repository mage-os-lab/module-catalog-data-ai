<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Integration\Controller\Adminhtml\Enrichment;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\RequestInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Api\EnrichmentRepositoryInterface;
use MageOS\CatalogDataAI\Controller\Adminhtml\Enrichment\Save;
use MageOS\CatalogDataAI\Model\Product\EnrichmentRecorder;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
#[DataFixture(ProductFixture::class, ['meta_title' => 'Default title'], 'product')]
class SaveTest extends TestCase
{
    public function testRevisionsUpdateOnlyTheReviewedStoreAndClearingAnEditRestoresGeneratedText(): void
    {
        $review = $this->createReview();
        $this->submit($review, EnrichmentInterface::STATUS_APPROVED, 'First edit');
        self::assertSame('First edit', $this->title($review, 1));

        $this->submit($review, EnrichmentInterface::STATUS_APPLIED, 'Revised title');
        self::assertSame('Revised title', $this->title($review, 1));
        self::assertSame('Default title', $this->title($review, 0));

        $this->submit($review, EnrichmentInterface::STATUS_APPLIED, '');
        self::assertSame('Generated title', $this->title($review, 1));
        self::assertSame('Default title', $this->title($review, 0));
    }

    public function testNotesOnlyDoNotOverwriteAManualProductChange(): void
    {
        $review = $this->createReview();
        $this->submit($review, EnrichmentInterface::STATUS_APPROVED, 'Approved title');
        $om = Bootstrap::getObjectManager();
        $products = $om->get(ProductRepositoryInterface::class);
        /** @var Product $product */
        $product = $products->getById($review->getProductId(), false, 1, true);
        $product->setData('meta_title', 'Manual change');
        $products->save($product);

        $this->submit($review, EnrichmentInterface::STATUS_APPLIED, 'Approved title', 'Checked by editor');
        self::assertSame('Manual change', $this->title($review, 1));
        $saved = $om->get(EnrichmentRepositoryInterface::class)->getById($review->getEntityId());
        self::assertSame('Checked by editor', $saved->getAdminNotes());
        self::assertSame(EnrichmentInterface::STATUS_APPLIED, $saved->getStatus());
    }

    public function testAnEditSavedAsDeniedDoesNotReachTheProduct(): void
    {
        $review = $this->createReview();
        $this->submit($review, EnrichmentInterface::STATUS_APPROVED, 'Approved title');
        $this->submit($review, EnrichmentInterface::STATUS_DENIED, 'Rejected change');
        self::assertSame('Approved title', $this->title($review, 1));
    }

    private function createReview(): EnrichmentInterface
    {
        $product = DataFixtureStorageManager::getStorage()->get('product');
        self::assertInstanceOf(Product::class, $product);
        return Bootstrap::getObjectManager()->get(EnrichmentRecorder::class)->recordWithStatus(
            (int)$product->getId(),
            1,
            'meta_title',
            hash('sha256', 'Title'),
            'Title',
            'Generated title',
            EnrichmentInterface::STATUS_PENDING
        );
    }

    private function submit(EnrichmentInterface $review, string $status, string $value, string $notes = ''): void
    {
        $om = Bootstrap::getObjectManager();
        $om->get(RequestInterface::class)->setPostValue([
            'entity_id' => $review->getEntityId(),
            'status' => $status,
            'applied_value' => $value,
            'admin_notes' => $notes,
        ]);
        $om->create(Save::class)->execute();
    }

    private function title(EnrichmentInterface $review, int $storeId): ?string
    {
        $products = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class);
        /** @var Product $product */
        $product = $products->getById($review->getProductId(), false, $storeId, true);
        return $product->getData('meta_title');
    }
}
