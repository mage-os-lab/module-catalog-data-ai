<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Integration\Setup\Patch\Data;

use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\TypePool;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Setup\Patch\Data\MigrateAiIntegrationConfig;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class MigrateAiIntegrationConfigTest extends TestCase
{
    public function testTheSharedSectionDeclaresTheSensitiveFieldsAtTheirRuntimePaths(): void
    {
        $om = Bootstrap::getObjectManager();
        $structure = $om->get(Structure::class);
        $types = $om->get(TypePool::class);
        $section = $structure->getElement('ai_integration')->getData();
        self::assertSame('service', $section['tab']);
        self::assertSame('Magento_Backend::ai_integration', $section['resource']);
        foreach ([
            Config::XML_PATH_OPENAI_API_KEY,
            Config::XML_PATH_OPENAI_ORGANIZATION_ID,
            Config::XML_PATH_OPENAI_PROJECT_ID,
        ] as $path) {
            self::assertSame($path, $structure->getElement($path)->getPath());
            self::assertTrue($types->isPresent($path, TypePool::TYPE_SENSITIVE), $path);
        }
    }

    public function testMovePreservesOverridesAndDoesNotMaterializeInheritedSettings(): void
    {
        $om = Bootstrap::getObjectManager();
        $writer = $om->get(WriterInterface::class);
        $encrypted = $om->get(EncryptorInterface::class)->encrypt('sample');
        $prompts = '[{"attribute_code":"meta_title","prompt":"Write about {{name}}"}]';
        $writer->save('catalog_ai/settings/openai_key', $encrypted);
        $writer->save('catalog_ai/settings/enrichment_cache', '0');
        $writer->save('catalog_ai/settings/approval_workflow', '1');
        $writer->save('catalog_ai/advanced/context_value_max_length', '80');
        $writer->save('catalog_ai/advanced/system_prompt', 'Website prompt', 'websites', 1);
        $writer->save('catalog_ai/advanced/system_prompt', '', 'stores', 1);
        $writer->save('catalog_ai/product/attribute_prompts', $prompts, 'stores', 1);
        $writer->save('ai_integration/catalog_ai/advanced/system_prompt', 'New prompt', 'websites', 1);
        $writer->save('catalog_ai/other/extension', 'unchanged');

        $patch = $om->create(MigrateAiIntegrationConfig::class);
        $patch->apply();
        $patch->apply();

        self::assertSame(['other/extension' => 'unchanged'], $this->stored('catalog_ai/'));
        self::assertSame([
            'advanced/context_value_max_length' => '80',
            'settings/approval_workflow' => '1',
            'settings/enrichment_cache' => '0',
            'settings/openai_key' => $encrypted,
        ], $this->stored('ai_integration/catalog_ai/'));
        self::assertSame([
            'advanced/system_prompt' => 'New prompt',
        ], $this->stored('ai_integration/catalog_ai/', 'websites', 1));
        self::assertSame([
            'advanced/system_prompt' => '',
            'product/attribute_prompts' => $prompts,
        ], $this->stored('ai_integration/catalog_ai/', 'stores', 1));
        self::assertSame([], $this->stored('catalog_ai/', 'websites', 1));
        self::assertSame([], $this->stored('catalog_ai/', 'stores', 1));
    }

    public function testDirectUpgradeFromVersionOneEncryptsTheKeyAndConvertsThePrompts(): void
    {
        $om = Bootstrap::getObjectManager();
        $writer = $om->get(WriterInterface::class);
        $writer->save('catalog_ai/settings/openai_key', 'sample');
        $writer->save('catalog_ai/product/short_description', 'Custom prompt');
        $writer->save('catalog_ai/product/description', '');
        $scopeConfig = $om->get(ReinitableConfigInterface::class);
        $scopeConfig->reinit();

        foreach (MigrateAiIntegrationConfig::getDependencies() as $dependency) {
            $om->create($dependency)->apply();
        }
        $om->create(MigrateAiIntegrationConfig::class)->apply();
        $scopeConfig->reinit();

        $config = $om->create(Config::class);
        self::assertSame('sample', $config->getApiKey());
        self::assertSame('Custom prompt', $config->getProductPrompt('short_description'));
        self::assertNull($config->getProductPrompt('description'));
        self::assertNotEmpty($config->getProductPrompt('meta_title'));
        self::assertArrayNotHasKey('settings/openai_key', $this->stored('catalog_ai/'));
    }

    /**
     * Read persisted rows without scope fallback, config defaults or decryption.
     *
     * @return array<string, string>
     */
    private function stored(string $prefix, string $scope = 'default', int $scopeId = 0): array
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $rows = $connection->fetchPairs(
            $connection->select()
                ->from($resource->getTableName('core_config_data'), ['path', 'value'])
                ->where('path LIKE ?', addcslashes($prefix, '_%') . '%')
                ->where('scope = ?', $scope)
                ->where('scope_id = ?', $scopeId)
                ->order('path')
        );
        $values = [];
        foreach ($rows as $path => $value) {
            $values[substr($path, strlen($prefix))] = $value;
        }
        return $values;
    }
}
