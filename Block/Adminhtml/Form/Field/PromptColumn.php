<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Block\Adminhtml\Form\Field;

use Magento\Framework\View\Element\AbstractBlock;

class PromptColumn extends AbstractBlock
{
    private const ROW_ID = '<%- _id %>';

    public function setInputName(string $value): self
    {
        return $this->setData('name', $value);
    }

    public function setInputId(string $value): self
    {
        return $this->setData('id', $value);
    }

    public function setColumnName(string $value): self
    {
        return $this->setData('column_name', $value);
    }

    protected function _toHtml(): string
    {
        return sprintf(
            '<textarea id="%s" name="%s" class="%s" style="width:100%%; min-height:80px;">%s</textarea>',
            $this->escapeTemplateAttribute((string)$this->getData('id')),
            $this->escapeTemplateAttribute((string)$this->getData('name')),
            'required-entry',
            $this->_escaper->escapeHtml($this->getData('value') ?? '')
        );
    }

    /**
     * Keep the field array's row placeholder intact for the JavaScript template.
     *
     * @param string $value
     * @return string
     */
    private function escapeTemplateAttribute(string $value): string
    {
        return implode(self::ROW_ID, array_map(
            fn (string $part): string => $this->_escaper->escapeHtmlAttr($part),
            explode(self::ROW_ID, $value)
        ));
    }
}
