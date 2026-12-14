<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Controller\Adminhtml\PromptRule;

use Magento\Backend\App\Action;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use MageOS\CatalogDataAI\Model\Product\Enricher;

class Preview extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'MageOS_CatalogDataAI::prompt_rules';

    /**
     * @param Action\Context $context
     * @param JsonFactory $jsonFactory
     * @param ProductRepositoryInterface $productRepository
     * @param Enricher $enricher
     */
    public function __construct(
        Action\Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly ProductRepositoryInterface $productRepository,
        private readonly Enricher $enricher
    ) {
        parent::__construct($context);
    }

    /**
     * Resolve the submitted template without generating content or saving the product.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $sku = $this->getRequest()->getParam('sku');
        $prompt = $this->getRequest()->getParam('prompt');

        if (!is_string($sku) || trim($sku) === '' || !is_string($prompt) || trim($prompt) === '') {
            return $result->setData([
                'success' => false,
                'message' => __('Enter a SKU and a prompt template to preview.'),
            ]);
        }

        try {
            $product = $this->productRepository->get(trim($sku));
            $resolvedPrompt = $this->enricher->parsePrompt($prompt, $product);

            return $result->setData([
                'success' => true,
                'resolved_prompt' => $resolvedPrompt,
                'product_name' => $product->getName(),
            ]);
        } catch (NoSuchEntityException) {
            return $result->setData([
                'success' => false,
                'message' => __('No product found for SKU "%1".', $sku),
            ]);
        } catch (\Exception) {
            return $result->setData([
                'success' => false,
                'message' => __('The prompt could not be previewed. Please try again.'),
            ]);
        }
    }
}
