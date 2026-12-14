<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Model\Product;

use Magento\Catalog\Model\Product;
use MageOS\CatalogDataAI\Api\BatchAiClientInterface;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Api\ProductContextBuilderInterface;
use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Model\Product\Enricher;
use MageOS\CatalogDataAI\Model\Product\EnrichmentRecorder;
use MageOS\CatalogDataAI\Model\Product\HashGenerator;
use MageOS\CatalogDataAI\Model\Product\PromptResolver;
use MageOS\CatalogDataAI\Test\Unit\Trait\ProductMockTrait;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BatchEnricherTest extends TestCase
{
    use ProductMockTrait;

    /** @var BatchAiClientInterface&MockObject */
    private BatchAiClientInterface&MockObject $client;
    /** @var ProductContextBuilderInterface&MockObject */
    private ProductContextBuilderInterface&MockObject $context;
    /** @var EnrichmentRecorder&MockObject */
    private EnrichmentRecorder&MockObject $recorder;
    /** @var Config&MockObject */
    private Config&MockObject $config;
    /** @var PromptResolver&MockObject */
    private PromptResolver&MockObject $resolver;
    /** @var Enricher */
    private Enricher $enricher;

    protected function setUp(): void
    {
        $this->client = $this->createMock(BatchAiClientInterface::class);
        $this->context = $this->createMock(ProductContextBuilderInterface::class);
        $this->recorder = $this->createMock(EnrichmentRecorder::class);
        $this->config = $this->createMock(Config::class);
        $this->resolver = $this->createMock(PromptResolver::class);
        $this->enricher = new Enricher(
            $this->client,
            $this->config,
            new HashGenerator(),
            $this->recorder,
            $this->resolver,
            $this->context
        );
    }

    public function testNothingToGenerateSkipsContextAndApiCalls(): void
    {
        $this->config->method('getConfiguredAttributes')->willReturnOnConsecutiveCalls([], ['title', 'size']);
        $this->context->expects(self::never())->method('build');
        $this->client->expects(self::never())->method('generateBatch');
        $this->client->expects(self::never())->method('generate');
        $this->resolver->expects(self::never())->method('resolve');
        $product = $this->createProductMock(['title' => '0', 'size' => 0]);
        $this->enricher->execute($product);
        $this->enricher->execute($product);
    }

    public function testCacheOffIgnoresStoredApprovalFlagAndAppliesOneStoreScopedBatch(): void
    {
        $product = $this->configure(['description' => 'Describe {{name}}', 'meta_title' => 'Title'], cache: false);
        $this->config->method('isApprovalRequired')->willReturn(true);
        $this->context->method('build')->willReturn('SKU: Blue');
        $this->recorder->expects(self::never())->method('findReview');
        $this->recorder->expects(self::never())->method('findByHash');
        $this->recorder->expects(self::never())->method('record');
        $this->client->expects(self::never())->method('generate');
        $this->client->expects(self::once())->method('generateBatch')
            ->with('German', 'SKU: Blue', ['description' => 'Describe Mug', 'meta_title' => 'Title'])
            ->willReturn(['description' => 'Blue mug', 'meta_title' => 'Mug']);

        $this->enricher->execute($product);
        self::assertSame(['description' => 'Blue mug', 'meta_title' => 'Mug'], $this->writes());
    }

    public function testFallbackRetriesOnlyMissingOrInvalidFieldsAndKeepsContext(): void
    {
        $product = $this->configure(['title' => 'Title', 'care' => 'Care', 'size' => 'Size', 'more' => 'More'], false);
        $this->context->method('build')->willReturn('SKU: Blue');
        $this->client->expects(self::once())->method('generateBatch')
            ->willReturn(['title' => '0', 'care' => [], 'size' => ' ', 'unexpected' => 'ignored']);
        $this->client->expects(self::exactly(3))->method('generate')->willReturnMap([
            ['German', "Product information:\nSKU: Blue\n\nCare", 'Hand wash'],
            ['German', "Product information:\nSKU: Blue\n\nSize", '12 oz'],
            ['German', "Product information:\nSKU: Blue\n\nMore", null],
        ]);

        $this->enricher->execute($product);
        self::assertSame(['title' => '0', 'care' => 'Hand wash', 'size' => '12 oz'], $this->writes());
    }

    public function testEmptyBatchFallsBackToEachPromptAndHonorsOverwrite(): void
    {
        $product = $this->configure(['description' => 'Describe {{name}}', 'title' => 'Title'], false, [
            'description' => 'Old', 'mageos_catalogai_overwrite' => true,
        ]);
        $this->client->expects(self::once())->method('generateBatch')->willReturn([]);
        $this->client->expects(self::exactly(2))->method('generate')->willReturnMap([
            ['German', 'Describe Mug', 'Updated'], ['German', 'Title', 'Mug'],
        ]);

        $this->enricher->execute($product);
        self::assertSame(['description' => 'Updated', 'title' => 'Mug'], $this->writes());
    }

    public function testPartialHitUsesTheSamePreEditContextForBothHashesAndTheRequest(): void
    {
        $product = $this->configure(['description' => 'Describe', 'title' => 'Title']);
        $this->context->expects(self::once())->method('build')->with($product)->willReturnCallback(function () {
            self::assertSame([], $this->writes());
            return 'SKU: Blue';
        });
        $hashes = new HashGenerator();
        $first = $hashes->generate('Describe', 'German', 'description', 3, 'SKU: Blue');
        $second = $hashes->generate('Title', 'German', 'title', 3, 'SKU: Blue');
        $edited = $this->review(EnrichmentInterface::STATUS_APPLIED);
        $edited->method('getAppliedValue')->willReturn('Edited');
        $this->recorder->expects(self::exactly(2))->method('findReview')->willReturnMap([
            [42, $first, 'description', 3, $edited], [42, $second, 'title', 3, null],
        ]);
        $this->recorder->expects(self::once())->method('findByHash')->with($second, 'title', 3)->willReturn(null);
        $this->client->expects(self::once())->method('generateBatch')
            ->with('German', 'SKU: Blue', ['title' => 'Title'])->willReturn(['title' => 'Blue mug']);
        $this->recorder->expects(self::once())->method('record')
            ->with(42, 3, 'title', $second, 'Title', 'Blue mug')
            ->willReturn($this->review(EnrichmentInterface::STATUS_APPROVED, 'Blue mug'));

        $this->enricher->execute($product);
        self::assertSame(['description' => 'Edited', 'title' => 'Blue mug'], $this->writes());
    }

    public function testExistingDecisionsSkipGenerationAndOnlyApprovedTextIsApplied(): void
    {
        $product = $this->configure(['a' => 'A', 'b' => 'B', 'c' => 'C']);
        $this->recorder->expects(self::exactly(3))->method('findReview')->willReturnOnConsecutiveCalls(
            $this->review(EnrichmentInterface::STATUS_PENDING),
            $this->review(EnrichmentInterface::STATUS_DENIED),
            $this->review(EnrichmentInterface::STATUS_APPROVED, 'Approved')
        );
        $this->recorder->expects(self::never())->method('findByHash');
        $this->client->expects(self::never())->method('generateBatch');
        $this->client->expects(self::never())->method('generate');

        $this->enricher->execute($product);
        self::assertSame(['c' => 'Approved'], $this->writes());
    }

    public function testSharedBatchTextGetsItsOwnReviewAndIgnoresAnotherSkusEdit(): void
    {
        $product = $this->configure(['title' => 'Title']);
        $other = $this->review(EnrichmentInterface::STATUS_APPLIED, 'Raw title', 43);
        $other->expects(self::never())->method('getAppliedValue');
        $other->expects(self::never())->method('getStatus');
        $this->recorder->expects(self::once())->method('findByHash')->willReturn($other);
        $this->recorder->expects(self::once())->method('record')
            ->with(42, 3, 'title', self::matchesRegularExpression('/^[a-f0-9]{64}$/'), 'Title', 'Raw title')
            ->willReturn($this->review(EnrichmentInterface::STATUS_PENDING, 'Raw title'));
        $this->client->expects(self::never())->method('generateBatch');
        $this->client->expects(self::never())->method('generate');
        $this->enricher->execute($product);
        self::assertSame([], $this->writes());
    }

    public function testGeneratedValuesFollowThePersistedReviewDecision(): void
    {
        $product = $this->configure(['title' => 'Title']);
        $this->client->expects(self::once())->method('generateBatch')->willReturn(['title' => 'New text']);
        $this->recorder->expects(self::once())->method('record')
            ->willReturn($this->review(EnrichmentInterface::STATUS_PENDING));

        $this->enricher->execute($product);
        self::assertSame([], $this->writes());
    }

    public function testNewProductDefersReviewWhileApprovalIsRequired(): void
    {
        $product = $this->configure(['title' => 'Title'], id: 0);
        $this->config->method('isApprovalRequired')->willReturn(true);
        $this->client->expects(self::once())->method('generateBatch')->willReturn(['title' => 'Mug']);
        $this->recorder->expects(self::never())->method('record');

        $this->enricher->execute($product);
        $writes = $this->writes();
        self::assertSame(['mageos_catalogai_deferred_enrichments'], array_keys($writes));
        self::assertSame('Mug', $writes['mageos_catalogai_deferred_enrichments'][0]['generated_value']);
    }

    private function configure(array $templates, bool $cache = true, array $data = [], int $id = 42): Product
    {
        $this->config->method('isCacheEnabled')->willReturn($cache);
        $this->config->method('getConfiguredAttributes')->with(3)->willReturn(array_keys($templates));
        $this->config->method('getSystemPrompt')->with(3)->willReturn('German');
        $this->resolver->method('resolve')->willReturnCallback(static fn ($code) => $templates[$code]);
        return $this->createProductMock($data + ['name' => 'Mug'], id: $id, storeId: 3, trackSetData: true);
    }

    private function review(string $status, string $value = '', int $productId = 42): EnrichmentInterface&MockObject
    {
        $review = $this->createMock(EnrichmentInterface::class);
        $review->method('getProductId')->willReturn($productId);
        $review->method('getStatus')->willReturn($status);
        $review->method('getGeneratedValue')->willReturn($value);
        return $review;
    }

    private function writes(): array
    {
        return array_column($this->getProductSetDataCalls(), 'value', 'key');
    }
}
