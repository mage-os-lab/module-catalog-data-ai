<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Integration\Controller\Adminhtml\PromptRule;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Test\Fixture\Product;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\Http;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use MageOS\CatalogDataAI\Controller\Adminhtml\PromptRule\Preview;
use PHPUnit\Framework\TestCase;

#[AppArea('adminhtml')]
#[DbIsolation(true)]
class PreviewTest extends TestCase
{
    #[DataFixture(Product::class, ['name' => 'Blue Mug', 'sku' => 'preview-mug', 'meta_title' => 'Original'])]
    public function testPreviewUsesTheSubmittedTemplateWithoutApplyingIt(): void
    {
        $result = $this->preview('preview-mug', 'Describe {{name}} ({{sku}})');
        self::assertTrue($result['success']);
        self::assertSame('Describe Blue Mug (preview-mug)', $result['resolved_prompt']);

        $repository = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class);
        $product = $repository->get('preview-mug', false, null, true);
        self::assertSame('Original', $product->getMetaTitle());
    }

    public function testUnknownSkuReturnsFeedback(): void
    {
        $result = $this->preview('missing-mug', 'Describe {{name}}');
        self::assertFalse($result['success']);
        self::assertStringContainsString('missing-mug', $result['message']);
        self::assertArrayNotHasKey('resolved_prompt', $result);
    }

    public function testBlankTemplateReturnsFeedback(): void
    {
        $result = $this->preview('preview-mug', '   ');
        self::assertFalse($result['success']);
        self::assertStringContainsString('prompt template', $result['message']);
    }

    private function preview(string $sku, string $prompt): array
    {
        $om = Bootstrap::getObjectManager();
        $om->get(RequestInterface::class)->setParams(['sku' => $sku, 'prompt' => $prompt]);
        $response = $om->create(Http::class);
        $om->create(Preview::class)->execute()->renderResult($response);
        return json_decode($response->getBody(), true, 512, JSON_THROW_ON_ERROR);
    }
}
