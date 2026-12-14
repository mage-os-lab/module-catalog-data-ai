<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Block\Adminhtml\Form\Field;

use Magento\Framework\Escaper;
use MageOS\CatalogDataAI\Block\Adminhtml\Form\Field\PromptColumn;
use PHPUnit\Framework\TestCase;

class PromptColumnTest extends TestCase
{
    public function testOnlyTheRowIdInTheInputAttributesSurvivesEscaping(): void
    {
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtmlAttr')->willReturnCallback(static fn ($text) => htmlspecialchars($text));
        $escaper->method('escapeHtml')->willReturnCallback(static fn ($text) => htmlspecialchars($text));
        $column = new class ($escaper) extends PromptColumn {
            public function __construct(Escaper $escaper)
            {
                $this->_escaper = $escaper;
            }

            public function render(): string
            {
                return $this->_toHtml();
            }
        };
        $column->setInputId('<%- _id %>_prompt');
        $column->setInputName('fields["value"][<%- _id %>][prompt]');
        $column->setData('value', '</textarea> & <%- _id %>');

        $html = $column->render();
        self::assertStringContainsString('id="<%- _id %>_prompt"', $html);
        self::assertStringContainsString('name="fields[&quot;value&quot;][<%- _id %>][prompt]"', $html);
        self::assertStringContainsString('>&lt;/textarea&gt; &amp; &lt;%- _id %&gt;</textarea>', $html);
    }
}
