<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use Magento\Catalog\Model\Product;
use MageOS\CatalogDataAI\Api\AiClientInterface;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Model\Config;
use OpenAI\Exceptions\ErrorException;

class Enricher
{
    /**
     * @param AiClientInterface $aiClient
     * @param Config $config
     * @param HashGenerator $hashGenerator
     * @param EnrichmentRecorder $enrichmentRecorder
     * @param PromptResolver $promptResolver
     */
    public function __construct(
        private readonly AiClientInterface $aiClient,
        private readonly Config $config,
        private readonly HashGenerator $hashGenerator,
        private readonly EnrichmentRecorder $enrichmentRecorder,
        private readonly PromptResolver $promptResolver
    ) {
    }

    public function getAttributes(?int $storeId = null): array
    {
        return $this->config->getConfiguredAttributes($storeId);
    }

    /**
     * @todo move to parser class/pool
     */
    public function parsePrompt(string $prompt, Product $product): string
    {
        return preg_replace_callback('/\{\{(.+?)\}\}/', function ($matches) use ($product) {
            return (string) ($product->getData($matches[1]) ?? '');
        }, $prompt);
    }

    public function enrichAttribute(Product $product, string $attributeCode): void
    {
        $currentValue = $product->getData($attributeCode);
        if (!$product->getData('mageos_catalogai_overwrite') && $currentValue !== null && $currentValue !== '') {
            return;
        }

        $prompt = $this->promptResolver->resolve($attributeCode, $product);
        if (!$prompt) {
            return;
        }

        $parsedPrompt = $this->parsePrompt($prompt, $product);
        $storeId = (int) $product->getStoreId();

        $systemPrompt = $this->config->getSystemPrompt($storeId);
        if (!$this->config->isCacheEnabled()) {
            $generatedValue = $this->aiClient->generate($systemPrompt, $parsedPrompt);
            if ($generatedValue !== null) {
                $product->setData($attributeCode, $generatedValue);
            }
            return;
        }

        $hash = $this->hashGenerator->generate($parsedPrompt, $systemPrompt, $attributeCode, $storeId);
        $productId = (int)$product->getId();
        if ($productId > 0) {
            $review = $this->enrichmentRecorder->findReview($productId, $hash, $attributeCode, $storeId);
            if ($review !== null) {
                $this->applyReview($product, $attributeCode, $review);
                return;
            }
        }

        // Identical inputs can share the raw response. Each product needs its own decision.
        $generatedValue = $this->enrichmentRecorder->findByHash($hash, $attributeCode, $storeId)?->getGeneratedValue()
            ?? $this->aiClient->generate($systemPrompt, $parsedPrompt);
        if ($generatedValue === null) {
            return;
        }

        if ($productId > 0) {
            $review = $this->enrichmentRecorder->record(
                $productId,
                $storeId,
                $attributeCode,
                $hash,
                $parsedPrompt,
                $generatedValue
            );
            $this->applyReview($product, $attributeCode, $review);
            return;
        }

        $deferred = $product->getData('mageos_catalogai_deferred_enrichments') ?? [];
        $deferred[] = [
            'attribute_code' => $attributeCode,
            'prompt_hash' => $hash,
            'parsed_prompt' => $parsedPrompt,
            'generated_value' => $generatedValue,
            'store_id' => $storeId,
        ];
        $product->setData('mageos_catalogai_deferred_enrichments', $deferred);
        if (!$this->config->isApprovalRequired()) {
            $product->setData($attributeCode, $generatedValue);
        }
    }

    /**
     * Respect the persisted decision, including one made by a concurrent worker.
     *
     * @param Product $product
     * @param string $attributeCode
     * @param EnrichmentInterface $review
     * @return void
     */
    private function applyReview(Product $product, string $attributeCode, EnrichmentInterface $review): void
    {
        if ($review->getProductId() !== (int)$product->getId()) {
            return;
        }
        $status = $review->getStatus();
        if ($status === EnrichmentInterface::STATUS_APPROVED || $status === EnrichmentInterface::STATUS_APPLIED) {
            $product->setData($attributeCode, $review->getAppliedValue() ?? $review->getGeneratedValue());
        }
    }

    public function execute(Product $product): void
    {
        foreach ($this->getAttributes((int) $product->getStoreId()) as $attributeCode) {
            try {
                $this->enrichAttribute($product, $attributeCode);
            } catch (ErrorException $e) {
                // try it one more time just in case we failed to catch the limit in backoff
                sleep(60);
                $this->enrichAttribute($product, $attributeCode);
            }
        }
        //@TODO: throw exception?
    }
}
