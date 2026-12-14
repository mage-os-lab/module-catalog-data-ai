<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model;

use Magento\Catalog\Model\Product;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\ScopeInterface;

class Config
{
    private const CONFIG_PATH = 'ai_integration/catalog_ai/';

    public const XML_PATH_ENRICH_ENABLED = self::CONFIG_PATH . 'settings/active';
    public const XML_PATH_USE_ASYNC = self::CONFIG_PATH . 'settings/async';
    public const XML_PATH_ENRICHMENT_CACHE = self::CONFIG_PATH . 'settings/enrichment_cache';
    public const XML_PATH_APPROVAL_WORKFLOW = self::CONFIG_PATH . 'settings/approval_workflow';
    public const XML_PATH_OPENAI_ORGANIZATION_ID = self::CONFIG_PATH . 'settings/openai_organization_id';
    public const XML_PATH_OPENAI_API_KEY = self::CONFIG_PATH . 'settings/openai_key';
    public const XML_PATH_OPENAI_PROJECT_ID = self::CONFIG_PATH . 'settings/openai_project_id';
    public const XML_PATH_OPENAI_API_MODEL = self::CONFIG_PATH . 'settings/openai_model';
    public const XML_PATH_OPENAI_API_MAX_TOKENS = self::CONFIG_PATH . 'settings/openai_max_tokens';
    public const XML_PATH_OPENAI_API_ADVANCED_SYSTEM_PROMPT = self::CONFIG_PATH . 'advanced/system_prompt';
    public const XML_PATH_OPENAI_API_ADVANCED_TEMPERATURE = self::CONFIG_PATH . 'advanced/temperature';
    public const XML_PATH_OPENAI_API_ADVANCED_FREQUENCY_PENALTY = self::CONFIG_PATH . 'advanced/frequency_penalty';
    public const XML_PATH_OPENAI_API_ADVANCED_PRESENCE_PENALTY = self::CONFIG_PATH . 'advanced/presence_penalty';
    public const XML_PATH_CONTEXT_VALUE_MAX_LENGTH = self::CONFIG_PATH . 'advanced/context_value_max_length';
    public const XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS = self::CONFIG_PATH . 'product/attribute_prompts';

    private array $attributePromptsMap = [];

    private const LOCALE_LANGUAGE_MAP = [
        'af' => 'Afrikaans', 'ar' => 'Arabic', 'bg' => 'Bulgarian', 'bn' => 'Bengali',
        'ca' => 'Catalan', 'cs' => 'Czech', 'cy' => 'Welsh', 'da' => 'Danish',
        'de' => 'German', 'el' => 'Greek', 'en' => 'English', 'es' => 'Spanish',
        'et' => 'Estonian', 'fa' => 'Persian', 'fi' => 'Finnish', 'fr' => 'French',
        'gl' => 'Galician', 'he' => 'Hebrew', 'hi' => 'Hindi', 'hr' => 'Croatian',
        'hu' => 'Hungarian', 'id' => 'Indonesian', 'it' => 'Italian', 'ja' => 'Japanese',
        'ka' => 'Georgian', 'ko' => 'Korean', 'lt' => 'Lithuanian', 'lv' => 'Latvian',
        'mk' => 'Macedonian', 'ms' => 'Malay', 'nb' => 'Norwegian', 'nl' => 'Dutch',
        'pl' => 'Polish', 'pt' => 'Portuguese', 'ro' => 'Romanian', 'ru' => 'Russian',
        'sk' => 'Slovak', 'sl' => 'Slovenian', 'sq' => 'Albanian', 'sr' => 'Serbian',
        'sv' => 'Swedish', 'th' => 'Thai', 'tr' => 'Turkish', 'uk' => 'Ukrainian',
        'vi' => 'Vietnamese', 'zh' => 'Chinese',
    ];

    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Json $json
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_ENRICH_ENABLED
        );
    }
    public function IsAsync(): bool
    {
        return $this->scopeConfig->isSetFlag(
            self::XML_PATH_USE_ASYNC
        );
    }

    public function isCacheEnabled(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_ENRICHMENT_CACHE);
    }

    public function isApprovalRequired(): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_APPROVAL_WORKFLOW);
    }

    public function getApiKey(): string
    {
        return (string)$this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_API_KEY
        );
    }

    public function getOrganizationID(): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_ORGANIZATION_ID
        );
    }

    public function getProjectId(): ?string
    {
        return $this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_PROJECT_ID
        );
    }

    public function getApiModel(): string
    {
        return (string)$this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_API_MODEL
        );
    }
    public function getApiMaxTokens(): int
    {
        return (int)$this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_API_MAX_TOKENS
        );
    }

    public function getProductPrompt(string $attributeCode, ?int $storeId = null): ?string
    {
        return $this->getAttributePromptsMap($storeId)[$attributeCode] ?? null;
    }

    /**
     * @return string[] Attribute codes that have non-empty prompts configured.
     */
    public function getConfiguredAttributes(?int $storeId = null): array
    {
        return array_keys($this->getAttributePromptsMap($storeId));
    }

    public function canEnrich(Product $product): bool
    {
        return $this->isEnabled() && $this->getApiKey() && $product->isObjectNew();
    }

    /**
     * @param int|null $storeId Store to read the prompt and locale from; null uses the current store.
     */
    public function getSystemPrompt(?int $storeId = null): string
    {
        $basePrompt = (string)$this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_API_ADVANCED_SYSTEM_PROMPT,
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $storeId
        );

        $locale = $this->scopeConfig->getValue(
            'general/locale/code',
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE,
            $storeId
        );

        if ($locale) {
            $langCode = substr($locale, 0, 2);
            $language = self::LOCALE_LANGUAGE_MAP[$langCode] ?? null;
            if ($language && $langCode !== 'en') {
                $basePrompt = 'Respond in ' . $language . '. ' . $basePrompt;
            }
        }

        return $basePrompt;
    }

    public function getTemperature(): float
    {
        return (float)$this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_API_ADVANCED_TEMPERATURE
        );
    }

    public function getFrequencyPenalty(): float
    {
        return (float)$this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_API_ADVANCED_FREQUENCY_PENALTY
        );
    }

    public function getPresencePenalty(): float
    {
        return (float)$this->scopeConfig->getValue(
            self::XML_PATH_OPENAI_API_ADVANCED_PRESENCE_PENALTY
        );
    }

    /**
     * Maximum characters per product context value. Zero disables truncation.
     *
     * @return int
     */
    public function getContextValueMaxLength(): int
    {
        return (int) $this->scopeConfig->getValue(self::XML_PATH_CONTEXT_VALUE_MAX_LENGTH);
    }

    /**
     * Parse the serialized attribute_prompts config into [attribute_code => prompt].
     *
     * Handles both the array format from config.xml defaults and the JSON string
     * stored in the database by the ArraySerialized backend model.
     *
     * @return array<string, string>
     */
    private function getAttributePromptsMap(?int $storeId = null): array
    {
        $cacheKey = $storeId ?? 'default';

        if (isset($this->attributePromptsMap[$cacheKey])) {
            return $this->attributePromptsMap[$cacheKey];
        }

        $this->attributePromptsMap[$cacheKey] = [];

        $value = $storeId !== null
            ? $this->scopeConfig->getValue(self::XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS, ScopeInterface::SCOPE_STORES, $storeId)
            : $this->scopeConfig->getValue(self::XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS);

        if (is_string($value)) {
            try {
                $value = $this->json->unserialize($value);
            } catch (\InvalidArgumentException $e) {
                return $this->attributePromptsMap[$cacheKey];
            }
        }

        if (!is_array($value)) {
            return $this->attributePromptsMap[$cacheKey];
        }

        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = $row['attribute_code'] ?? '';
            $prompt = $row['prompt'] ?? '';
            if ($code !== '' && $prompt !== '') {
                $this->attributePromptsMap[$cacheKey][$code] = $prompt;
            }
        }

        return $this->attributePromptsMap[$cacheKey];
    }
}
