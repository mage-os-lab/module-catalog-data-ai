<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Setup\Patch\Data;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Serialize\Serializer\Json;
use MageOS\CatalogDataAI\Model\Config;
use MageOS\CatalogDataAI\Setup\Patch\Data\MigrateProductPrompts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MigrateProductPromptsTest extends TestCase
{
    /**
     * Attribute Prompts as config.xml defines it, keyed by attribute code.
     */
    private const DEFAULT_ROWS = [
        'short_description' => ['attribute_code' => 'short_description', 'prompt' => 'default short description'],
        'description' => ['attribute_code' => 'description', 'prompt' => 'default description'],
        'meta_title' => ['attribute_code' => 'meta_title', 'prompt' => 'default meta title'],
        'meta_keyword' => ['attribute_code' => 'meta_keyword', 'prompt' => 'default meta keyword'],
        'meta_description' => ['attribute_code' => 'meta_description', 'prompt' => 'default meta description'],
    ];

    private ScopeConfigInterface&MockObject $scopeConfig;
    private WriterInterface&MockObject $configWriter;
    private MigrateProductPrompts $patch;

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->configWriter = $this->createMock(WriterInterface::class);
        $this->patch = new MigrateProductPrompts($this->scopeConfig, $this->configWriter, new Json());
    }

    public function testAFreshInstallWritesNothing(): void
    {
        $this->givenConfig([]);
        $this->configWriter->expects($this->never())->method('save');

        $this->patch->apply();
    }

    public function testACustomisedPromptReplacesItsDefaultRowInPlace(): void
    {
        $this->givenConfig(['catalog_ai/product/description' => 'my description prompt for {{name}}']);

        $expected = self::DEFAULT_ROWS;
        $expected['description']['prompt'] = 'my description prompt for {{name}}';
        $this->expectSavedRows($expected);

        $this->patch->apply();
    }

    public function testEveryCustomisedPromptIsCarriedOver(): void
    {
        $this->givenConfig([
            'catalog_ai/product/short_description' => 'my short description',
            'catalog_ai/product/description' => 'my description',
            'catalog_ai/product/meta_title' => 'my meta title',
            'catalog_ai/product/meta_keywords' => 'my meta keywords',
            'catalog_ai/product/meta_description' => 'my meta description',
        ]);

        $this->expectSavedRows([
            'short_description' => ['attribute_code' => 'short_description', 'prompt' => 'my short description'],
            'description' => ['attribute_code' => 'description', 'prompt' => 'my description'],
            'meta_title' => ['attribute_code' => 'meta_title', 'prompt' => 'my meta title'],
            'meta_keyword' => ['attribute_code' => 'meta_keyword', 'prompt' => 'my meta keywords'],
            'meta_description' => ['attribute_code' => 'meta_description', 'prompt' => 'my meta description'],
        ]);

        $this->patch->apply();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function emptyPrompts(): array
    {
        return [
            'empty' => [''],
            'whitespace only' => [" \n"],
        ];
    }

    /**
     * 1.0 left an attribute alone when its prompt was empty, so it stays off.
     *
     * @dataProvider emptyPrompts
     */
    #[DataProvider('emptyPrompts')]
    public function testAPromptEmptiedIn10DropsItsRow(string $emptyPrompt): void
    {
        $this->givenConfig(['catalog_ai/product/short_description' => $emptyPrompt]);

        $expected = self::DEFAULT_ROWS;
        unset($expected['short_description']);
        $this->expectSavedRows($expected);

        $this->patch->apply();
    }

    /**
     * Saving the settings page with "Use system value" unticked stores the 1.0 default unchanged.
     */
    public function testASavedCopyOfA10DefaultKeepsThe20Default(): void
    {
        $this->givenConfig([
            'catalog_ai/product/short_description' => 'write a very short product description for {{name}} to highlight reasoning for purchase, under 100 words',
            'catalog_ai/product/description' => "write a detailed product description for {{name}} with features in bullet list, under 1000 words\n",
        ]);
        $this->configWriter->expects($this->never())->method('save');

        $this->patch->apply();
    }

    /**
     * 1.0 had no default meta prompts, so an empty one was not a customisation.
     */
    public function testAnEmptyMetaPromptKeepsThe20Default(): void
    {
        $this->givenConfig([
            'catalog_ai/product/meta_title' => '',
            'catalog_ai/product/meta_keywords' => '',
            'catalog_ai/product/meta_description' => '',
        ]);
        $this->configWriter->expects($this->never())->method('save');

        $this->patch->apply();
    }

    /**
     * 1.0 read catalog_ai/product/meta_keyword, which only config:set could write, so that one wins.
     */
    public function testMetaKeywordWinsOverTheMetaKeywordsField(): void
    {
        $this->givenConfig([
            'catalog_ai/product/meta_keyword' => 'set with config:set',
            'catalog_ai/product/meta_keywords' => 'saved in the admin',
        ]);

        $expected = self::DEFAULT_ROWS;
        $expected['meta_keyword']['prompt'] = 'set with config:set';
        $this->expectSavedRows($expected);

        $this->patch->apply();
    }

    public function testASavedAttributePromptsValueIsLeftAlone(): void
    {
        $this->givenConfig([
            'catalog_ai/product/description' => 'my description',
            Config::XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS => '{"_1":{"attribute_code":"name","prompt":"saved in 2.0"}}',
        ]);
        $this->configWriter->expects($this->never())->method('save');

        $this->patch->apply();
    }

    public function testAPromptWithoutADefaultRowIsAppended(): void
    {
        $defaults = self::DEFAULT_ROWS;
        unset($defaults['meta_title']);
        $this->givenConfig(
            ['catalog_ai/product/meta_title' => 'my meta title'],
            $defaults
        );

        $expected = $defaults;
        $expected['meta_title'] = ['attribute_code' => 'meta_title', 'prompt' => 'my meta title'];
        $this->expectSavedRows($expected);

        $this->patch->apply();
    }

    public function testSavedRowsAtTheOldPathTakePrecedenceOnUpgrade(): void
    {
        $this->givenConfig([
            'catalog_ai/product/description' => 'Legacy description',
            'catalog_ai/product/attribute_prompts' => '[]',
        ]);
        $this->configWriter->expects($this->never())->method('save');

        $this->patch->apply();
    }

    public function testWithoutDefaultRowsOnlyThe10PromptsAreWritten(): void
    {
        $this->givenConfig(
            [
                'catalog_ai/product/description' => 'my description',
                'catalog_ai/product/short_description' => '',
            ],
            null
        );

        $this->expectSavedRows([
            'description' => ['attribute_code' => 'description', 'prompt' => 'my description'],
        ]);

        $this->patch->apply();
    }

    public function testRowsWithoutAnAttributeCodeAreKept(): void
    {
        $defaults = ['_1' => ['prompt' => 'no attribute code'], '_2' => 'not a row'] + self::DEFAULT_ROWS;
        $this->givenConfig(['catalog_ai/product/meta_description' => 'my meta description'], $defaults);

        $expected = $defaults;
        $expected['meta_description']['prompt'] = 'my meta description';
        $this->expectSavedRows($expected);

        $this->patch->apply();
    }

    public function testHasNoDependenciesOrAliases(): void
    {
        $this->assertSame([], MigrateProductPrompts::getDependencies());
        $this->assertSame([], $this->patch->getAliases());
    }

    /**
     * Serves config values at the default scope, the only scope 1.0 read.
     *
     * @param array<string, mixed> $values
     * @param array<int|string, mixed>|null $defaultRows Attribute Prompts from config.xml
     */
    private function givenConfig(array $values, ?array $defaultRows = self::DEFAULT_ROWS): void
    {
        $values += [Config::XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS => $defaultRows];
        $this->scopeConfig->method('getValue')->willReturnCallback(
            function (string $path, string $scope = ScopeConfigInterface::SCOPE_TYPE_DEFAULT) use ($values) {
                $this->assertSame(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scope, $path);

                return $values[$path] ?? null;
            }
        );
    }

    /**
     * @param array<int|string, mixed> $rows
     */
    private function expectSavedRows(array $rows): void
    {
        $this->configWriter->expects($this->once())
            ->method('save')
            ->willReturnCallback(
                function (string $path, string $value, string $scope = 'default', int $scopeId = 0) use ($rows): void {
                    $this->assertSame(Config::XML_PATH_PRODUCT_ATTRIBUTE_PROMPTS, $path);
                    $this->assertSame(ScopeConfigInterface::SCOPE_TYPE_DEFAULT, $scope);
                    $this->assertSame(0, $scopeId);
                    $this->assertSame($rows, json_decode($value, true));
                }
            );
    }
}
