<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Setup\Patch\Data;

use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Move only this module's stored settings. Reading effective config would copy inherited values into every scope.
 */
class MigrateAiIntegrationConfig implements DataPatchInterface
{
    private const LEGACY_PATHS = [
        'catalog_ai/settings/active',
        'catalog_ai/settings/async',
        'catalog_ai/settings/enrichment_cache',
        'catalog_ai/settings/approval_workflow',
        'catalog_ai/settings/openai_organization_id',
        'catalog_ai/settings/openai_key',
        'catalog_ai/settings/openai_project_id',
        'catalog_ai/settings/openai_model',
        'catalog_ai/settings/openai_max_tokens',
        'catalog_ai/product/attribute_prompts',
        'catalog_ai/advanced/system_prompt',
        'catalog_ai/advanced/temperature',
        'catalog_ai/advanced/frequency_penalty',
        'catalog_ai/advanced/presence_penalty',
        'catalog_ai/advanced/context_value_max_length',
    ];

    /**
     * @param ModuleDataSetupInterface $moduleDataSetup
     */
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup
    ) {
    }

    /**
     * Rename rows in place so ciphertext, serialized prompts, empty strings and zeroes stay intact.
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');
        $targets = [];
        foreach (self::LEGACY_PATHS as $path) {
            $targets[$path] = 'ai_integration/' . $path;
        }

        $rows = $connection->fetchAll(
            $connection->select()
                ->from($table, ['config_id', 'scope', 'scope_id', 'path'])
                ->where('path IN (?)', array_merge(self::LEGACY_PATHS, array_values($targets)))
        );
        $scopes = [];
        foreach ($rows as $row) {
            $scopes[$row['scope'] . '/' . $row['scope_id']][$row['path']] = (int)$row['config_id'];
        }

        foreach ($scopes as $paths) {
            foreach (array_intersect_key($paths, $targets) as $path => $id) {
                $target = $targets[$path];
                $where = ['config_id = ?' => $id];
                if (isset($paths[$target])) {
                    // A value already saved in AI Integration wins at this exact scope.
                    $connection->delete($table, $where);
                } else {
                    $connection->update($table, ['path' => $target], $where);
                }
            }
        }

        return $this;
    }

    /**
     * Run the 1.0 conversions while the original settings are still available.
     *
     * @return string[]
     */
    public static function getDependencies(): array
    {
        return [EncryptOpenAiApiKey::class, MigrateProductPrompts::class];
    }

    /**
     * @inheritdoc
     */
    public function getAliases(): array
    {
        return [];
    }
}
