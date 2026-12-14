<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model;

use Magento\CatalogRule\Model\Rule\Condition\CombineFactory;
use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Data\FormFactory;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Rule\Model\AbstractModel;
use Magento\Rule\Model\Action\CollectionFactory as ActionCollectionFactory;
use MageOS\CatalogDataAI\Api\Data\ExtractionRuleInterface;
use MageOS\CatalogDataAI\Model\ResourceModel\ExtractionRule as ExtractionRuleResource;

class ExtractionRule extends AbstractModel implements ExtractionRuleInterface
{
    protected $_eventPrefix = 'mageos_catalogai_extraction_rule';

    /**
     * @param Context $context
     * @param Registry $registry
     * @param FormFactory $formFactory
     * @param TimezoneInterface $localeDate
     * @param CombineFactory $conditionFactory
     * @param ActionCollectionFactory $actionFactory
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param array $data
     * @param ExtensionAttributesFactory|null $extensionFactory
     * @param AttributeValueFactory|null $customAttributeFactory
     * @param Json|null $serializer
     */
    public function __construct(
        Context $context,
        Registry $registry,
        FormFactory $formFactory,
        TimezoneInterface $localeDate,
        private readonly CombineFactory $conditionFactory,
        private readonly ActionCollectionFactory $actionFactory,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = [],
        ?ExtensionAttributesFactory $extensionFactory = null,
        ?AttributeValueFactory $customAttributeFactory = null,
        ?Json $serializer = null
    ) {
        parent::__construct(
            $context,
            $registry,
            $formFactory,
            $localeDate,
            $resource,
            $resourceCollection,
            $data,
            $extensionFactory,
            $customAttributeFactory,
            $serializer
        );
    }

    protected function _construct(): void
    {
        $this->_init(ExtractionRuleResource::class);
    }

    public function getConditionsInstance(): \Magento\Rule\Model\Condition\Combine
    {
        return $this->conditionFactory->create();
    }

    public function getActionsInstance(): \Magento\Rule\Model\Action\Collection
    {
        return $this->actionFactory->create();
    }

    public function getSourceAttributes(): array
    {
        $value = (string)$this->getData(self::SOURCE_ATTRIBUTES);
        return $value ? array_map('trim', explode(',', $value)) : [];
    }

    public function getTargetAttribute(): string
    {
        return (string)$this->getData(self::TARGET_ATTRIBUTE);
    }

    public function getExtractionPrompt(): string
    {
        return (string)$this->getData(self::EXTRACTION_PROMPT);
    }

    public function getValueMapping(): array
    {
        $json = $this->getData(self::VALUE_MAPPING);
        if (!$json) {
            return [];
        }
        $decoded = json_decode($json, true);
        return is_array($decoded) ? $decoded : [];
    }

    public function matchesProduct(\Magento\Catalog\Model\Product $product): bool
    {
        return $this->getConditions()->validate($product);
    }

    public function matchesStore(int $storeId): bool
    {
        $storeIds = (string)$this->getData(self::STORE_IDS);
        if ($storeIds === '' || $storeIds === '0') {
            return true;
        }
        $ids = array_map('intval', explode(',', $storeIds));
        return in_array(0, $ids, true) || in_array($storeId, $ids, true);
    }
}
