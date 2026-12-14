<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Block\Adminhtml\Rule;

use Magento\Backend\Block\Template\Context;
use Magento\Backend\Block\Widget\Form;
use Magento\Backend\Block\Widget\Form\Renderer\Fieldset;
use Magento\Framework\Data\FormFactory;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Rule\Block\Conditions as ConditionsRenderer;
use Magento\Rule\Model\Condition\AbstractCondition;
use MageOS\CatalogDataAI\Model\AbstractRule;

class Conditions extends Form
{
    /**
     * @param Context $context
     * @param FormFactory $formFactory
     * @param ConditionsRenderer $conditionsRenderer
     * @param AbstractRule $rule
     * @param AbstractDb $resource
     * @param string $formName
     * @param array $data
     */
    public function __construct(
        Context $context,
        private readonly FormFactory $formFactory,
        private readonly ConditionsRenderer $conditionsRenderer,
        private readonly AbstractRule $rule,
        private readonly AbstractDb $resource,
        private readonly string $formName,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    /**
     * Render Magento's catalog condition tree as part of the surrounding UI form.
     *
     * @return $this
     */
    protected function _prepareForm()
    {
        $id = (int)$this->getRequest()->getParam('rule_id');
        if ($id) {
            $this->resource->load($this->rule, $id);
        }

        $fieldsetId = $this->formName . '_conditions';
        $this->bindCondition($this->rule->getConditions(), $fieldsetId);
        $renderer = $this->getLayout()->createBlock(Fieldset::class);
        $renderer->setTemplate('Magento_CatalogRule::promo/fieldset.phtml');
        $renderer->setData('field_set_id', $fieldsetId);
        $renderer->setData('new_child_url', $this->getUrl('*/*/newConditionHtml', [
            'form' => $fieldsetId,
            'form_namespace' => $this->formName,
        ]));

        $form = $this->formFactory->create();
        $fieldset = $form->addFieldset($fieldsetId, [
            'legend' => __('Leave the conditions empty to match all products.'),
        ]);
        $fieldset->setRenderer($renderer);
        $field = $fieldset->addField('conditions', 'text', ['name' => 'conditions']);
        $field->setData('rule', $this->rule);
        $field->setRenderer($this->conditionsRenderer);
        $this->setForm($form);

        return parent::_prepareForm();
    }

    /**
     * Include existing children, including nested groups, when the UI form is saved.
     *
     * @param AbstractCondition $condition
     * @param string $fieldsetId
     * @return void
     */
    private function bindCondition(AbstractCondition $condition, string $fieldsetId): void
    {
        $condition->setData('form_name', $this->formName);
        $condition->setData('js_form_object', $fieldsetId);
        foreach ($condition->getData('conditions') ?? [] as $child) {
            $this->bindCondition($child, $fieldsetId);
        }
    }
}
