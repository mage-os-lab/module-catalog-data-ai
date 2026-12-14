<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Setup\Patch\Data;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use MageOS\CatalogDataAI\Model\Config;

/**
 * Copies the product prompts customised in 1.0 into Attribute Prompts.
 *
 * 1.0 had one setting per attribute (catalog_ai/product/<attribute>) and read it at the default scope only.
 * The dynamic rows may already be saved at the 2.0 path, before the move to AI Integration.
 */
class MigrateProductPrompts implements DataPatchInterface
{
    /**
     * The 1.0 settings of each attribute. The first one that holds a value wins.
     */
    private const LEGACY_PATHS = [
        'short_description' => ['catalog_ai/product/short_description'],
        'description' => ['catalog_ai/product/description'],
        'meta_title' => ['catalog_ai/product/meta_title'],
        // 1.0 read meta_keyword, but its admin field saved meta_keywords.
        'meta_keyword' => ['catalog_ai/product/meta_keyword', 'catalog_ai/product/meta_keywords'],
        'meta_description' => ['catalog_ai/product/meta_description'],
    ];

    /**
     * The 1.0 default prompts; the other attributes had none. A saved copy of a 1.0 default is not a
     * customisation, so its attribute keeps the 2.0 default.
     */
    private const LEGACY_DEFAULTS = [
        'short_description' => 'write a very short product description for {{name}} to highlight reasoning for purchase, under 100 words',
        'description' => 'write a detailed product description for {{name}} with features in bullet list, under 1000 words',
    ];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly WriterInterface $configWriter,
        private readonly Json $json
    ) {
    }

    public function apply(): self
    {
        $legacyPrompts = $this->getCustomisedPrompts();
        if ($legacyPrompts === []) {
            return $this;
        }

        // A saved 2.0 value must win over the 1.0 fields even before the path migration runs.
        if (is_string($this->scopeConfig->getValue('catalog_ai/product/attribute_prompts'))) {
            return $this;
        }

        // A string is a saved value. Otherwise these are the default rows from config.xml.
        $rows = $this->scopeConfig->getValue(
            Config::XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS,
            ScopeConfigInterface::SCOPE_TYPE_DEFAULT
        );
        if (is_string($rows)) {
            return $this;
        }

        $this->configWriter->save(
            Config::XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS,
            $this->json->serialize($this->merge(is_array($rows) ? $rows : [], $legacyPrompts))
        );

        return $this;
    }

    /**
     * @return array<string, string> Prompt per attribute code; an empty one means 1.0 had the attribute switched off.
     */
    private function getCustomisedPrompts(): array
    {
        $prompts = [];
        foreach (self::LEGACY_PATHS as $attributeCode => $paths) {
            $value = $this->getFirstValue($paths);
            if ($value === null || trim($value) === (self::LEGACY_DEFAULTS[$attributeCode] ?? '')) {
                continue;
            }
            $prompts[$attributeCode] = trim($value) === '' ? '' : $value;
        }

        return $prompts;
    }

    /**
     * @param string[] $paths
     */
    private function getFirstValue(array $paths): ?string
    {
        foreach ($paths as $path) {
            $value = $this->scopeConfig->getValue($path, ScopeConfigInterface::SCOPE_TYPE_DEFAULT);
            if ($value !== null) {
                return (string)$value;
            }
        }

        return null;
    }

    /**
     * Gives each attribute's row its 1.0 prompt, or drops the row if 1.0 had the attribute switched off.
     *
     * @param array<int|string, mixed> $rows
     * @param array<string, string> $legacyPrompts
     * @return array<int|string, mixed>
     */
    private function merge(array $rows, array $legacyPrompts): array
    {
        $merged = [];
        foreach ($rows as $key => $row) {
            $attributeCode = is_array($row) ? ($row['attribute_code'] ?? null) : null;
            if (!is_string($attributeCode) || !array_key_exists($attributeCode, $legacyPrompts)) {
                $merged[$key] = $row;
                continue;
            }
            if ($legacyPrompts[$attributeCode] !== '') {
                $merged[$key] = ['attribute_code' => $attributeCode, 'prompt' => $legacyPrompts[$attributeCode]];
            }
            unset($legacyPrompts[$attributeCode]);
        }

        foreach ($legacyPrompts as $attributeCode => $prompt) {
            if ($prompt !== '') {
                $merged[$attributeCode] = ['attribute_code' => $attributeCode, 'prompt' => $prompt];
            }
        }

        return $merged;
    }

    public static function getDependencies(): array
    {
        return [];
    }

    public function getAliases(): array
    {
        return [];
    }
}
