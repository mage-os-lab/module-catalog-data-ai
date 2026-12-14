<?php

/**
 * Copyright © 2025 MageOS. All rights reserved.
 */

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Product;

class HashGenerator
{
    /**
     * Hash the inputs that influence this field's output.
     *
     * @param string $parsedPrompt
     * @param string $systemPrompt
     * @param string $attributeCode
     * @param int $storeId
     * @param string|null $productContext Null keeps existing single-attribute cache keys valid.
     * @param array $dependencies Cache keys of earlier fields referenced by this prompt.
     * @return string
     */
    public function generate(
        string $parsedPrompt,
        string $systemPrompt,
        string $attributeCode,
        int $storeId,
        ?string $productContext = null,
        array $dependencies = []
    ): string {
        $inputs = [$parsedPrompt, $systemPrompt, $attributeCode, $storeId];
        if ($productContext === null) {
            return hash('sha256', implode('|', $inputs));
        }

        $inputs[] = $productContext;
        $inputs[] = $dependencies;
        return hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR));
    }
}
