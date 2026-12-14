<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Api;

/**
 * Optional capability for clients that can generate multiple fields at once.
 */
interface BatchAiClientInterface extends AiClientInterface
{
    /**
     * Return valid fields only. Missing fields can be generated individually.
     * Unsupported response formats return an empty array. Provider outages and
     * exhausted rate limits propagate to avoid multiplying failed requests.
     *
     * @param string $systemPrompt
     * @param string $productContext
     * @param array $attributePrompts Parsed instructions keyed by attribute code.
     * @return array<string, string>
     */
    public function generateBatch(
        string $systemPrompt,
        string $productContext,
        array $attributePrompts
    ): array;
}
