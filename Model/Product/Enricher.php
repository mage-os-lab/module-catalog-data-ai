<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

use Magento\Catalog\Model\Product;
use MageOS\CatalogDataAI\Api\AiClientInterface;
use MageOS\CatalogDataAI\Api\BatchAiClientInterface;
use MageOS\CatalogDataAI\Api\Data\EnrichmentInterface;
use MageOS\CatalogDataAI\Api\ProductContextBuilderInterface;
use MageOS\CatalogDataAI\Model\Config;

class Enricher
{
    private const PLACEHOLDER = '/\{\{(.+?)\}\}/';

    /**
     * @param AiClientInterface $aiClient
     * @param Config $config
     * @param HashGenerator $hashGenerator
     * @param EnrichmentRecorder $enrichmentRecorder
     * @param PromptResolver $promptResolver
     * @param ProductContextBuilderInterface $contextBuilder
     */
    public function __construct(
        private readonly AiClientInterface $aiClient,
        private readonly Config $config,
        private readonly HashGenerator $hashGenerator,
        private readonly EnrichmentRecorder $enrichmentRecorder,
        private readonly PromptResolver $promptResolver,
        private readonly ProductContextBuilderInterface $contextBuilder
    ) {
    }

    /**
     * Get the configured enrichment targets in processing order.
     *
     * @param int|null $storeId
     * @return string[]
     */
    public function getAttributes(?int $storeId = null): array
    {
        return $this->config->getConfiguredAttributes($storeId);
    }

    /**
     * Substitute current product values in a prompt, including unsaved edits.
     *
     * @param string $prompt
     * @param Product $product
     * @return string
     */
    public function parsePrompt(string $prompt, Product $product): string
    {
        return preg_replace_callback(self::PLACEHOLDER, function ($matches) use ($product) {
            return (string) ($product->getData($matches[1]) ?? '');
        }, $prompt);
    }

    /**
     * Batch when the configured client supports it.
     *
     * @param Product $product
     * @return void
     */
    public function execute(Product $product): void
    {
        $codes = $this->getAttributes((int)$product->getStoreId());
        if ($this->aiClient instanceof BatchAiClientInterface) {
            $this->enrich($product, $codes, $this->aiClient);
            return;
        }

        foreach ($codes as $code) {
            $this->enrichAttribute($product, $code);
        }
    }

    /**
     * Keep single-field requests and their existing cache keys available to callers.
     *
     * @param Product $product
     * @param string $attributeCode
     * @return void
     */
    public function enrichAttribute(Product $product, string $attributeCode): void
    {
        $this->enrich($product, [$attributeCode], null);
    }

    /**
     * Resolve prompts before mutating the product, then send only cache misses.
     *
     * @param Product $product
     * @param string[] $codes
     * @param BatchAiClientInterface|null $batch
     * @return void
     */
    private function enrich(Product $product, array $codes, ?BatchAiClientInterface $batch): void
    {
        $templates = $this->collectPrompts($product, $codes);
        if (!$templates) {
            return;
        }

        // A cache hit can write to the product. Freeze the shared context before the first lookup.
        $context = $batch ? $this->contextBuilder->build($product) : null;
        $systemPrompt = $this->config->getSystemPrompt((int)$product->getStoreId());
        $pending = $this->collectPending($product, $templates, $systemPrompt, $context);
        if (!$pending) {
            return;
        }

        $prompts = array_map(static fn (array $item): string => $item['prompt'], $pending);
        $results = $batch?->generateBatch($systemPrompt, $context ?? '', $prompts) ?? [];
        foreach ($pending as $code => $item) {
            $prompt = $item['prompt'];
            $value = $results[$code] ?? null;
            if (!is_string($value) || trim($value) === '') {
                // Earlier results may now be available as real values in a single-field request.
                $prompt = $this->parsePrompt($templates[$code], $product);
                $input = $context ? "Product information:\n" . $context . "\n\n" . $prompt : $prompt;
                $value = $this->aiClient->generate($systemPrompt, $input);
            }
            if ($value !== null && trim($value) !== '') {
                $this->record($product, $code, $item['hash'], $prompt, $value);
            }
        }
    }

    /**
     * Reuse existing reviews and collect instructions for the remaining fields.
     *
     * @param Product $product
     * @param array $templates
     * @param string $systemPrompt
     * @param string|null $context
     * @return array<string, array{prompt: string, hash: string|null}>
     */
    private function collectPending(
        Product $product,
        array $templates,
        string $systemPrompt,
        ?string $context
    ): array {
        $cache = $this->config->isCacheEnabled();
        $hashes = [];
        $references = [];
        $pending = [];
        foreach ($templates as $code => $template) {
            $prompt = $this->parsePrompt($template, $product);
            if ($cache) {
                // Include referenced inputs even when a pending review left the product value empty.
                preg_match_all(self::PLACEHOLDER, $template, $matches);
                $hashes[$code] = $this->hashGenerator->generate(
                    $prompt,
                    $systemPrompt,
                    $code,
                    (int)$product->getStoreId(),
                    $context,
                    array_intersect_key($hashes, array_flip($matches[1]))
                );
                if ($this->reuse($product, $code, $hashes[$code], $prompt)) {
                    continue;
                }
            }

            // Metadata can refer to a short description requested in this same response.
            $instruction = strtr($template, $references);
            $pending[$code] = [
                'prompt' => $instruction === $template ? $prompt : $this->parsePrompt($instruction, $product),
                'hash' => $hashes[$code] ?? null,
            ];
            $references['{{' . $code . '}}'] = 'the ' . $code . ' value generated in this response';
        }
        return $pending;
    }

    /**
     * Collect configured fields that are empty or explicitly marked for overwrite.
     *
     * @param Product $product
     * @param string[] $codes
     * @return array<string, string>
     */
    private function collectPrompts(Product $product, array $codes): array
    {
        $prompts = [];
        foreach ($codes as $code) {
            $currentValue = $product->getData($code);
            if (!$product->getData('mageos_catalogai_overwrite') && $currentValue !== null && $currentValue !== '') {
                continue;
            }

            $prompt = $this->promptResolver->resolve($code, $product);
            if ($prompt) {
                $prompts[$code] = $prompt;
            }
        }
        return $prompts;
    }

    /**
     * Apply this product's decision, or record a fresh decision for shared raw text.
     *
     * @param Product $product
     * @param string $code
     * @param string $hash
     * @param string $prompt
     * @return bool
     */
    private function reuse(Product $product, string $code, string $hash, string $prompt): bool
    {
        $productId = (int)$product->getId();
        $storeId = (int)$product->getStoreId();
        if ($productId > 0) {
            $review = $this->enrichmentRecorder->findReview($productId, $hash, $code, $storeId);
            if ($review !== null) {
                $this->applyReview($product, $code, $review);
                return true;
            }
        }

        $value = $this->enrichmentRecorder->findByHash($hash, $code, $storeId)?->getGeneratedValue();
        if ($value === null) {
            return false;
        }
        $this->record($product, $code, $hash, $prompt, $value);
        return true;
    }

    /**
     * Persist a review when caching is active. Without a review row, apply the value directly.
     *
     * @param Product $product
     * @param string $attributeCode
     * @param string|null $hash
     * @param string $parsedPrompt
     * @param string $generatedValue
     * @return void
     */
    private function record(
        Product $product,
        string $attributeCode,
        ?string $hash,
        string $parsedPrompt,
        string $generatedValue
    ): void {
        if ($hash === null) {
            $product->setData($attributeCode, $generatedValue);
            return;
        }

        $productId = (int)$product->getId();
        $storeId = (int)$product->getStoreId();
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
}
