<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Controller\Adminhtml\ExtractionRule;

use Magento\CatalogRule\Controller\Adminhtml\Promo\Catalog\NewConditionHtml as CatalogCondition;

class NewConditionHtml extends CatalogCondition
{
    public const ADMIN_RESOURCE = Edit::ADMIN_RESOURCE;
}
