<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Integration\Model;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\CatalogDataAI\Api\AiClientInterface;
use MageOS\CatalogDataAI\Api\BatchAiClientInterface;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Api\EnrichmentRepositoryInterface;
use MageOS\CatalogDataAI\Model\Product\Enricher;
use MageOS\CatalogDataAI\Model\Product\EnrichmentRecorder;
use MageOS\CatalogDataAI\Service\EnrichmentApplier;
use PHPUnit\Framework\TestCase;

#[DbIsolation(true)]
#[DataFixture(ProductFixture::class, as: 'blue')]
#[DataFixture(ProductFixture::class, as: 'red')]
class ProductReviewTest extends TestCase
{
    #[Config('ai_integration/catalog_ai/settings/enrichment_cache', '1')]
    #[Config('ai_integration/catalog_ai/settings/approval_workflow', '1')]
    public function testDefaultMetadataReferencesTheBatchAndPendingReviewsAreReused(): void
    {
        $client = $this->createMock(BatchAiClientInterface::class);
        $client->expects(self::never())->method('generate');
        $client->expects(self::once())->method('generateBatch')
            ->willReturnCallback(static function (string $system, string $context, array $prompts): array {
                self::assertArrayHasKey('short_description', $prompts);
                self::assertStringContainsString('short_description', $prompts['meta_keyword']);
                self::assertStringContainsString('short_description', $prompts['meta_description']);
                return array_fill_keys(array_keys($prompts), 'Sample mug');
            });
        $enricher = Bootstrap::getObjectManager()->create(Enricher::class, ['aiClient' => $client]);
        $mug = $this->getMug('blue');
        foreach (['short_description', 'meta_keyword', 'meta_description'] as $code) {
            $mug->setData($code, null);
        }
        $enricher->execute($mug);
        $enricher->execute($mug);
        self::assertNull($mug->getData('short_description'));
        self::assertNull($mug->getData('meta_description'));
    }

    #[Config('ai_integration/catalog_ai/settings/enrichment_cache', '1')]
    #[Config('ai_integration/catalog_ai/settings/approval_workflow', '0')]
    public function testSameNameWithDifferentProductContextCannotReuseAnotherSkusBatch(): void
    {
        $client = $this->createMock(BatchAiClientInterface::class);
        $client->expects(self::never())->method('generate');
        $client->expects(self::exactly(2))->method('generateBatch')
            ->willReturnCallback(static function (string $system, string $context, array $prompts): array {
                self::assertArrayHasKey('meta_title', $prompts);
                self::assertStringContainsString('Sample Mug', $prompts['meta_title']);
                $color = str_contains($context, 'Blue glaze') ? 'Blue' : 'Red';
                self::assertStringContainsString($color . ' glaze', $context);
                return array_fill_keys(array_keys($prompts), $color . ' mug');
            });
        $enricher = Bootstrap::getObjectManager()->create(Enricher::class, ['aiClient' => $client]);
        $blue = $this->getMug('blue');
        $red = $this->getMug('red');
        foreach (['Blue' => $blue, 'Red' => $red] as $color => $mug) {
            $mug->setData('description', $color . ' glaze');
            $enricher->execute($mug);
            self::assertSame($color . ' mug', $mug->getData('meta_title'));
        }
        self::assertNotSame($this->getReview($blue)->getPromptHash(), $this->getReview($red)->getPromptHash());
    }

    #[Config('ai_integration/catalog_ai/settings/enrichment_cache', '1')]
    #[Config('ai_integration/catalog_ai/settings/approval_workflow', '1')]
    public function testIdenticalPromptsShareOnlyTheGeneratedValue(): void
    {
        $om = Bootstrap::getObjectManager();
        $client = $this->createMock(AiClientInterface::class);
        $client->expects(self::once())->method('generate')->willReturn('Sample mug');
        $enricher = $om->create(Enricher::class, ['aiClient' => $client]);
        $blue = $this->getMug('blue');
        $red = $this->getMug('red');

        foreach ([$blue, $red, $blue, $red] as $product) {
            $enricher->enrichAttribute($product, 'meta_title');
            self::assertNull($product->getData('meta_title'));
        }
        $blueReview = $this->getReview($blue);
        $redReview = $this->getReview($red);
        self::assertSame($blueReview->getPromptHash(), $redReview->getPromptHash());
        self::assertSame(EnrichmentInterface::STATUS_PENDING, $blueReview->getStatus());
        self::assertSame(EnrichmentInterface::STATUS_PENDING, $redReview->getStatus());

        $blueReview->setAppliedValue('Blue stoneware mug');
        $om->get(EnrichmentApplier::class)->apply($blueReview);
        $enricher->enrichAttribute($red, 'meta_title');
        self::assertNull($red->getData('meta_title'));
        $redReview->setStatus(EnrichmentInterface::STATUS_DENIED);
        $om->get(EnrichmentRepositoryInterface::class)->save($redReview);

        $blue->setData('meta_title', null);
        $enricher->enrichAttribute($blue, 'meta_title');
        $enricher->enrichAttribute($red, 'meta_title');
        self::assertSame('Blue stoneware mug', $blue->getData('meta_title'));
        self::assertNull($red->getData('meta_title'));
        self::assertSame(EnrichmentInterface::STATUS_APPLIED, $this->getReview($blue)->getStatus());
        self::assertSame(EnrichmentInterface::STATUS_DENIED, $this->getReview($red)->getStatus());
    }

    public function testDuplicateInsertReturnsOnlyTheSameProductsReview(): void
    {
        $recorder = Bootstrap::getObjectManager()->get(EnrichmentRecorder::class);
        $blue = $this->getMug('blue');
        $red = $this->getMug('red');
        $hash = hash('sha256', 'Mug');
        $recorder->record((int)$blue->getId(), 1, 'meta_title', $hash, 'Mug', 'First');
        $review = $recorder->record((int)$red->getId(), 1, 'meta_title', $hash, 'Mug', 'Second');
        $retry = $recorder->record((int)$red->getId(), 1, 'meta_title', $hash, 'Mug', 'Retry');
        self::assertSame($review->getEntityId(), $retry->getEntityId());
        self::assertSame('Second', $this->getReview($red)->getGeneratedValue());
    }

    private function getMug(string $fixture): Product
    {
        $product = DataFixtureStorageManager::getStorage()->get($fixture);
        self::assertInstanceOf(Product::class, $product);
        $product->setStoreId(1);
        $product->setData('name', 'Sample Mug');
        $product->setData('meta_title', null);
        return $product;
    }

    private function getReview(Product $product): EnrichmentInterface
    {
        $om = Bootstrap::getObjectManager();
        $criteria = $om->create(SearchCriteriaBuilder::class)
            ->addFilter('product_id', $product->getId())
            ->addFilter('attribute_code', 'meta_title')
            ->create();
        $items = $om->get(EnrichmentRepositoryInterface::class)->getList($criteria)->getItems();
        self::assertCount(1, $items);
        return reset($items);
    }
}
