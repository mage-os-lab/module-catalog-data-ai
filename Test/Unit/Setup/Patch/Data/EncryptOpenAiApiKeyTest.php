<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Setup\Patch\Data;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Encryption\KeyValidator;
use Magento\Framework\Math\Random;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Setup\Patch\Data\EncryptOpenAiApiKey;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class EncryptOpenAiApiKeyTest extends TestCase
{
    private ModuleDataSetupInterface&MockObject $moduleDataSetup;
    private AdapterInterface&MockObject $connection;
    private Select&MockObject $select;

    protected function setUp(): void
    {
        $this->select = $this->createMock(Select::class);
        $this->select->method('from')->willReturnSelf();
        $this->select->method('where')->willReturnSelf();

        $this->connection = $this->createMock(AdapterInterface::class);
        $this->connection->method('select')->willReturn($this->select);

        $this->moduleDataSetup = $this->createMock(ModuleDataSetupInterface::class);
        $this->moduleDataSetup->method('getConnection')->willReturn($this->connection);
        $this->moduleDataSetup->method('getTable')->with('core_config_data')->willReturn('prefix_core_config_data');
    }

    public function testItReadsTheApiKeyAtEveryScope(): void
    {
        $this->select->expects($this->once())
            ->method('from')
            ->with('prefix_core_config_data', ['config_id', 'value'])
            ->willReturnSelf();
        $this->select->expects($this->once())
            ->method('where')
            ->with('path = ?', Config::XML_PATH_OPENAI_API_KEY)
            ->willReturnSelf();
        $this->connection->expects($this->once())
            ->method('fetchPairs')
            ->with($this->select)
            ->willReturn([]);

        $this->patch($this->createMock(EncryptorInterface::class))->apply();
    }

    public function testAPlainTextKeyIsEncrypted(): void
    {
        $this->connection->method('fetchPairs')->willReturn(['7' => 'sk-proj-abc123', '9' => 'sk-website-key']);

        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->method('encrypt')->willReturnMap([
            ['sk-proj-abc123', '0:3:encrypted-default'],
            ['sk-website-key', '0:3:encrypted-website'],
        ]);

        $updates = [];
        $this->connection->expects($this->exactly(2))
            ->method('update')
            ->willReturnCallback(function (string $table, array $bind, array $where) use (&$updates): int {
                $updates[] = [$table, $bind, $where];

                return 1;
            });

        $this->patch($encryptor)->apply();

        $this->assertSame(
            [
                ['prefix_core_config_data', ['value' => '0:3:encrypted-default'], ['config_id = ?' => 7]],
                ['prefix_core_config_data', ['value' => '0:3:encrypted-website'], ['config_id = ?' => 9]],
            ],
            $updates
        );
    }

    public function testAnEncryptedOrEmptyKeyIsLeftAlone(): void
    {
        $this->connection->method('fetchPairs')->willReturn([
            '1' => '0:3:already-encrypted',
            '2' => '1:3:encrypted-with-a-rotated-key',
            '3' => '',
            '4' => null,
        ]);

        $encryptor = $this->createMock(EncryptorInterface::class);
        $encryptor->expects($this->never())->method('encrypt');
        $this->connection->expects($this->never())->method('update');

        $this->patch($encryptor)->apply();
    }

    /**
     * The Encrypted backend model decrypts the stored value, so that must give back the key.
     */
    public function testTheStoredValueDecryptsToTheKey(): void
    {
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->method('get')->with('crypt/key')->willReturn('0123456789abcdef0123456789abcdef');
        $encryptor = new Encryptor(new Random(), $deploymentConfig, new KeyValidator());

        $this->connection->method('fetchPairs')->willReturn(['7' => 'sk-proj-abc123']);
        $stored = null;
        $this->connection->expects($this->once())
            ->method('update')
            ->willReturnCallback(function (string $table, array $bind) use (&$stored): int {
                $stored = $bind['value'];

                return 1;
            });

        $this->patch($encryptor)->apply();

        $this->assertIsString($stored);
        $this->assertNotSame('sk-proj-abc123', $stored);
        $this->assertSame('sk-proj-abc123', $encryptor->decrypt($stored));
    }

    public function testHasNoDependenciesOrAliases(): void
    {
        $this->assertSame([], EncryptOpenAiApiKey::getDependencies());
        $this->assertSame([], $this->patch($this->createMock(EncryptorInterface::class))->getAliases());
    }

    private function patch(EncryptorInterface $encryptor): EncryptOpenAiApiKey
    {
        return new EncryptOpenAiApiKey($this->moduleDataSetup, $encryptor);
    }
}
