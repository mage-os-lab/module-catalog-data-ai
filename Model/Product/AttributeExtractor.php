<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\Product;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Model\ExtractionRule;
use MageOS\CatalogDataAI\Model\OpenAiClient;
use MageOS\CatalogDataAI\Model\ResourceModel\ExtractionRule\CollectionFactory;
use Psr\Log\LoggerInterface;

class AttributeExtractor
{
    /**
     * @param OpenAiClient $aiClient
     * @param CollectionFactory $ruleCollectionFactory
     * @param EnrichmentRecorder $enrichmentRecorder
     * @param ProductAttributeRepositoryInterface $attributeRepository
     * @param Enricher $enricher
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OpenAiClient $aiClient,
        private readonly CollectionFactory $ruleCollectionFactory,
        private readonly EnrichmentRecorder $enrichmentRecorder,
        private readonly ProductAttributeRepositoryInterface $attributeRepository,
        private readonly Enricher $enricher,
        private readonly LoggerInterface $logger
    ) {
    }

    public function execute(Product $product): void
    {
        $storeId = (int)$product->getStoreId();

        $collection = $this->ruleCollectionFactory->create();
        $collection->addFieldToFilter('is_active', 1);
        $collection->setOrder('priority', 'DESC');

        $processedTargets = [];

        /** @var ExtractionRule $rule */
        foreach ($collection as $rule) {
            $target = $rule->getTargetAttribute();

            if (isset($processedTargets[$target])) {
                continue;
            }

            if (!$rule->matchesStore($storeId) || !$rule->matchesProduct($product)) {
                continue;
            }

            $this->extractAttribute($product, $rule);
            $processedTargets[$target] = true;
        }
    }

    private function extractAttribute(Product $product, ExtractionRule $rule): void
    {
        $sourceData = $this->buildSourceData($product, $rule->getSourceAttributes());
        if (!$sourceData) {
            return;
        }

        $prompt = $this->enricher->parsePrompt($rule->getExtractionPrompt(), $product)
            . "\n\nSource data:\n" . $sourceData;
        $productId = (int)$product->getId();
        $storeId = (int)$product->getStoreId();
        $targetAttribute = $rule->getTargetAttribute();
        $mapping = $rule->getValueMapping();

        // The review row belongs to one product and already contains the mapped value.
        $promptHash = hash('sha256', json_encode([$productId, $prompt, $mapping], JSON_THROW_ON_ERROR));
        if ($this->enrichmentRecorder->findByHash($promptHash, $targetAttribute, $storeId) !== null) {
            return;
        }

        $extractedValue = $this->aiClient->extract($prompt);
        if ($extractedValue === null) {
            return;
        }

        $finalValue = $this->mapAndValidate($extractedValue, $targetAttribute, $mapping);
        if ($finalValue === null) {
            $this->logger->warning(sprintf(
                'Extraction validation failed for product %d, attribute %s: AI returned "%s"',
                $product->getId(),
                $targetAttribute,
                $extractedValue
            ));
            return;
        }

        $this->enrichmentRecorder->recordWithStatus(
            $productId,
            $storeId,
            $targetAttribute,
            $promptHash,
            $prompt,
            $finalValue,
            EnrichmentInterface::STATUS_PENDING
        );
    }

    private function buildSourceData(Product $product, array $sourceAttributes): string
    {
        $parts = [];
        foreach ($sourceAttributes as $code) {
            $value = $product->getData($code);
            if ($value) {
                $parts[] = $code . ': ' . $value;
            }
        }
        return implode("\n", $parts);
    }

    private function mapAndValidate(string $value, string $targetAttributeCode, array $valueMapping): ?string
    {
        try {
            $attribute = $this->attributeRepository->get($targetAttributeCode);
        } catch (\Exception $e) {
            return null;
        }

        $frontendInput = $attribute->getFrontendInput();

        switch ($frontendInput) {
            case 'select':
            case 'multiselect':
                if (!empty($valueMapping)) {
                    return self::resolveMappedValue($value, $valueMapping);
                }
                foreach ($attribute->getOptions() ?? [] as $option) {
                    $optionId = (string)$option->getValue();
                    if ($optionId !== '' && strcasecmp((string)$option->getLabel(), $value) === 0) {
                        return $optionId;
                    }
                }
                return null;

            case 'boolean':
                $lower = strtolower(trim($value));
                if (in_array($lower, ['yes', 'true', '1'], true)) {
                    return '1';
                }
                if (in_array($lower, ['no', 'false', '0'], true)) {
                    return '0';
                }
                return null;

            case 'price':
            case 'weight':
                return is_numeric($value) ? $value : null;

            case 'text':
            case 'textarea':
                return $value;

            default:
                return $value;
        }
    }

    public static function resolveMappedValue(string $aiOutput, array $mapping): ?string
    {
        $aiOutput = trim($aiOutput);
        if ($aiOutput === '') {
            return null;
        }

        // Exact match (case-insensitive)
        foreach ($mapping as $label => $optionId) {
            if (strcasecmp((string)$label, $aiOutput) === 0) {
                return (string)$optionId;
            }
        }

        // Fuzzy: AI output is a substring of a mapping key (case-insensitive)
        foreach ($mapping as $label => $optionId) {
            if (stripos((string)$label, $aiOutput) !== false) {
                return (string)$optionId;
            }
        }

        return null;
    }
}
