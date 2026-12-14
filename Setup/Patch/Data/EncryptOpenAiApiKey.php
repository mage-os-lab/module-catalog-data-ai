<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Setup\Patch\Data;

use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;

/**
 * Encrypts an OpenAI API key that 1.0 saved in plain text.
 *
 * 2.0 decrypts the key whenever it reads it, so a plain-text key no longer reaches OpenAI intact.
 */
class EncryptOpenAiApiKey implements DataPatchInterface
{
    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $table = $this->moduleDataSetup->getTable('core_config_data');
        // The 1.0 key still lives at the original path until MigrateAiIntegrationConfig runs.
        $keys = $connection->fetchPairs(
            $connection->select()
                ->from($table, ['config_id', 'value'])
                ->where('path = ?', 'catalog_ai/settings/openai_key')
        );

        foreach ($keys as $configId => $key) {
            $key = (string)$key;
            // An encrypted value starts with "<key version>:<cipher version>:", which an OpenAI key never does.
            if ($key === '' || preg_match('/\A\d+:\d+:/', $key) === 1) {
                continue;
            }
            $connection->update(
                $table,
                ['value' => $this->encryptor->encrypt($key)],
                ['config_id = ?' => (int)$configId]
            );
        }

        return $this;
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
