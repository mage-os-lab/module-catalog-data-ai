<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Model\Product;

use Magento\Catalog\Api\Data\ProductAttributeInterface;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterfaceFactory;
use MageOS\CatalogDataAI\Api\EnrichmentRepositoryInterface;
use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Model\ExtractionRule;
use MageOS\CatalogDataAI\Model\OpenAiClient;
use MageOS\CatalogDataAI\Model\Product\AttributeExtractor;
use MageOS\CatalogDataAI\Model\Product\Enricher;
use MageOS\CatalogDataAI\Model\Product\EnrichmentRecorder;
use MageOS\CatalogDataAI\Model\ResourceModel\Enrichment\CollectionFactory as ReviewCollectionFactory;
use MageOS\CatalogDataAI\Model\ResourceModel\ExtractionRule\Collection;
use MageOS\CatalogDataAI\Model\ResourceModel\ExtractionRule\CollectionFactory;
use MageOS\CatalogDataAI\Test\Unit\Trait\ProductMockTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

class AttributeExtractorTest extends TestCase
{
    use ProductMockTrait;

    public function testRepeatedExtractionHoldsOneMappedValueForReviewEvenWithAutoApproval(): void
    {
        $product = $this->createProductMock(['description' => 'Blue mug'], 42, 1);
        $product->expects(self::never())->method('setData');
        $rule = $this->createStub(ExtractionRule::class);
        $rule->method('matchesStore')->willReturn(true);
        $rule->method('matchesProduct')->willReturn(true);
        $rule->method('getSourceAttributes')->willReturn(['description']);
        $rule->method('getTargetAttribute')->willReturn('color');
        $rule->method('getValueMapping')->willReturn(['Blue' => '43']);
        $collection = $this->createStub(Collection::class);
        $collection->method('getIterator')->willReturn(new \ArrayIterator([$rule]));
        $collections = $this->createStub(CollectionFactory::class);
        $collections->method('create')->willReturn($collection);

        $prompt = "Extract color\n\nSource data:\ndescription: Blue mug";
        $enricher = $this->createStub(Enricher::class);
        $enricher->method('parsePrompt')->willReturn('Extract color');
        $client = $this->createMock(OpenAiClient::class);
        $client->expects(self::once())->method('extract')->with($prompt)->willReturn('Blue');
        $attribute = $this->createStub(ProductAttributeInterface::class);
        $attribute->method('getFrontendInput')->willReturn('select');
        $attributes = $this->createMock(ProductAttributeRepositoryInterface::class);
        $attributes->expects(self::once())->method('get')->with('color')->willReturn($attribute);

        $config = $this->createStub(Config::class);
        $config->method('isApprovalRequired')->willReturn(false);
        $record = $this->createMock(EnrichmentInterface::class);
        $record->expects(self::once())->method('setProductId')->with(42);
        $record->expects(self::once())->method('setParsedPrompt')->with($prompt);
        $record->expects(self::once())->method('setGeneratedValue')->with('43');
        $record->expects(self::once())->method('setStatus')->with(EnrichmentInterface::STATUS_PENDING);
        $records = $this->createStub(EnrichmentInterfaceFactory::class);
        $records->method('create')->willReturn($record);
        $repository = $this->createMock(EnrichmentRepositoryInterface::class);
        $repository->expects(self::exactly(2))->method('getByHash')
            ->with(self::matchesRegularExpression('/^[a-f0-9]{64}$/'), 'color', 1)
            ->willReturnOnConsecutiveCalls(null, $record);
        $repository->expects(self::once())->method('save')->with($record)->willReturn($record);

        $extractor = new AttributeExtractor(
            $client,
            $collections,
            new EnrichmentRecorder($repository, $records, $config, $this->createStub(ReviewCollectionFactory::class)),
            $attributes,
            $enricher,
            new NullLogger()
        );
        $extractor->execute($product);
        $extractor->execute($product);
    }

    public function test_resolve_mapped_value_exact_match(): void
    {
        $mapping = ['Red' => '42', 'Blue' => '43', 'Green' => '44'];
        $result = AttributeExtractor::resolveMappedValue('Red', $mapping);
        $this->assertEquals('42', $result);
    }

    public function test_resolve_mapped_value_case_insensitive(): void
    {
        $mapping = ['Crimson Red' => '41', 'Red' => '42', 'Blue' => '43'];
        $result = AttributeExtractor::resolveMappedValue('red', $mapping);
        $this->assertEquals('42', $result);
    }

    public function testBlankResponsesDoNotSelectAnOption(): void
    {
        $mapping = ['Red' => '42', 'Blue' => '43'];
        self::assertNull(AttributeExtractor::resolveMappedValue('', $mapping));
        self::assertNull(AttributeExtractor::resolveMappedValue(" \t\n", $mapping));
    }

    public function testNumericLabelsSupportExactAndPartialMatches(): void
    {
        $mapping = ['320' => '41', '32' => '42', '0' => '43'];
        self::assertSame('42', AttributeExtractor::resolveMappedValue('32', $mapping));
        self::assertSame('43', AttributeExtractor::resolveMappedValue(' 0 ', $mapping));
        self::assertSame('41', AttributeExtractor::resolveMappedValue('20', $mapping));
    }

    public function test_resolve_mapped_value_fuzzy_match(): void
    {
        $mapping = ['Crimson Red' => '42', 'Ocean Blue' => '43'];
        $result = AttributeExtractor::resolveMappedValue('crimson', $mapping);
        $this->assertEquals('42', $result);
    }

    public function test_resolve_mapped_value_returns_null_on_no_match(): void
    {
        $mapping = ['Red' => '42', 'Blue' => '43'];
        $result = AttributeExtractor::resolveMappedValue('Yellow', $mapping);
        $this->assertNull($result);
    }
}
