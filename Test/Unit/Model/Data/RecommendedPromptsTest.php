<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Test\Unit\Model\Data;

use MageOS\CatalogDataAI\Model\Data\RecommendedPrompts;
use PHPUnit\Framework\TestCase;

class RecommendedPromptsTest extends TestCase
{
    public function testEachStandardAttributeHasDistinctChoices(): void
    {
        $prompts = (new RecommendedPrompts())->getPrompts();

        foreach (['short_description', 'description', 'meta_title', 'meta_keyword', 'meta_description'] as $code) {
            $this->assertChoices($prompts[$code]);
            foreach ($prompts[$code] as $choice) {
                self::assertStringNotContainsString('{{' . $code . '}}', $choice['prompt']);
            }
        }
    }

    public function testCustomFieldsHaveSeparateSingleLineAndLongFormChoices(): void
    {
        $defaults = (new RecommendedPrompts())->getPrompts()['default'];

        self::assertNotSame($defaults['text'], $defaults['textarea']);
        foreach (['text', 'textarea'] as $type) {
            $this->assertChoices($defaults[$type]);
            foreach ($defaults[$type] as $choice) {
                self::assertStringContainsString('%1', $choice['prompt']);
            }
        }
    }

    private function assertChoices(array $choices): void
    {
        self::assertGreaterThanOrEqual(3, count($choices));
        self::assertLessThanOrEqual(6, count($choices));
        foreach (['label', 'prompt'] as $key) {
            $values = array_map('trim', array_column($choices, $key));
            self::assertNotContains('', $values);
            self::assertCount(count($choices), array_unique($values));
        }
    }
}
