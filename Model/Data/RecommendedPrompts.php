<?php

declare(strict_types=1);

namespace MageOS\CatalogDataAI\Model\Data;

class RecommendedPrompts
{
    /**
     * The picker substitutes the selected field label for %1 in generic prompts.
     *
     * @return array
     */
    public function getPrompts(): array
    {
        return [
            'short_description' => [
                [
                    'label' => (string)__('Product card'),
                    'prompt' => 'Describe {{name}} in one sentence of up to 20 words for a product card. '
                        . 'Pick one concrete detail from "{{description}}" if available. Use plain text.',
                ],
                [
                    'label' => (string)__('Benefit first'),
                    'prompt' => 'Write two sentences about {{name}}. Lead with a practical benefit, then name '
                        . 'the feature that makes it possible. Use only facts from the name and "{{description}}".',
                ],
                [
                    'label' => (string)__('Quick comparison'),
                    'prompt' => 'Help shoppers compare {{name}} with similar items. Summarize the distinguishing '
                        . 'details in "{{description}}" in up to three short bullets. Omit unknown details.',
                ],
            ],
            'description' => [
                [
                    'label' => (string)__('Everyday use'),
                    'prompt' => 'Introduce {{name}} with a realistic use case. In a second paragraph, explain '
                        . 'how its features help in that situation. Use only facts from the name and '
                        . '"{{short_description}}". Keep it under 150 words.',
                ],
                [
                    'label' => (string)__('HTML feature list'),
                    'prompt' => 'Write an introductory sentence about {{name}} in a p tag, then a ul with one li '
                        . 'per feature in "{{short_description}}". Return only HTML. Omit unsupported claims.',
                ],
                [
                    'label' => (string)__('Shopper questions'),
                    'prompt' => 'Write up to three questions a shopper might ask about {{name}}. Follow each '
                        . 'with a short answer on a new line. Include only questions you can answer from '
                        . 'the name and "{{short_description}}".',
                ],
            ],
            'meta_title' => [
                [
                    'label' => (string)__('Name and feature'),
                    'prompt' => 'Start with {{name}} and add one distinctive feature from "{{short_description}}" '
                        . 'if available. Return just the title, under 60 characters.',
                ],
                [
                    'label' => (string)__('Compact title'),
                    'prompt' => 'Shorten {{name}} to a search title under 45 characters. Preserve the brand '
                        . 'and model if present. Remove repetition and return only the title.',
                ],
                [
                    'label' => (string)__('Include SKU'),
                    'prompt' => 'Write a search title with {{name}} followed by the exact SKU {{sku}} in '
                        . 'parentheses. Shorten the name if needed to fit 60 characters. Return only the title.',
                ],
            ],
            'meta_keyword' => [
                [
                    'label' => (string)__('Core terms'),
                    'prompt' => 'Extract up to five distinct search terms from {{name}}. Return a lowercase, '
                        . 'comma-separated list with no extra text.',
                ],
                [
                    'label' => (string)__('Long-tail phrases'),
                    'prompt' => 'Write four search phrases of three to five words each based on {{name}} and '
                        . '"{{short_description}}". Return a single comma-separated line without duplicates.',
                ],
                [
                    'label' => (string)__('Product variants'),
                    'prompt' => 'Combine the product type in {{name}} with individual colors, sizes or materials '
                        . 'stated in the name or "{{description}}". Omit unknown details. Return only unique '
                        . 'comma-separated search phrases.',
                ],
            ],
            'meta_description' => [
                [
                    'label' => (string)__('Compact snippet'),
                    'prompt' => 'Summarize {{name}} in one sentence of up to 120 characters. Include one fact '
                        . 'from "{{short_description}}" if available. Return only the sentence.',
                ],
                [
                    'label' => (string)__('Question and answer'),
                    'prompt' => 'Open with a short shopper question, then answer it using {{name}} and '
                        . '"{{short_description}}". Keep the whole snippet under 155 characters. No quotes.',
                ],
                [
                    'label' => (string)__('Call to action'),
                    'prompt' => 'Invite shoppers to explore {{name}}. Mention one benefit supported by '
                        . '"{{description}}". Return only the snippet in 140 to 155 characters. Skip sales claims.',
                ],
            ],
            'default' => [
                'text' => [
                    [
                        'label' => (string)__('Short label'),
                        'prompt' => 'Write a label of up to five words for the field "%1" on {{name}}. '
                            . 'Use "{{short_description}}" for context. Return only the label.',
                    ],
                    [
                        'label' => (string)__('Extract a value'),
                        'prompt' => 'Extract the value for "%1" from {{name}} and "{{description}}". '
                            . 'Preserve units. Return only the value on one line. Leave it empty if unknown.',
                    ],
                    [
                        'label' => (string)__('One sentence'),
                        'prompt' => 'Write one sentence under 100 characters for "%1" on {{name}}. '
                            . 'Use only facts in "{{short_description}}". Return plain text.',
                    ],
                ],
                'textarea' => [
                    [
                        'label' => (string)__('Short paragraph'),
                        'prompt' => 'Write one short paragraph for the field "%1" on {{name}}. '
                            . 'Use only relevant details from "{{description}}". Omit headings.',
                    ],
                    [
                        'label' => (string)__('Bullet list'),
                        'prompt' => 'List the facts relevant to "%1" for {{name}} from "{{description}}". '
                            . 'Use one plain-text bullet per fact. Skip repetition and unsupported details.',
                    ],
                    [
                        'label' => (string)__('Customer guide'),
                        'prompt' => 'Explain "%1" for {{name}} in two short paragraphs for a first-time buyer. '
                            . 'Use "{{short_description}}" and "{{description}}" as the only sources.',
                    ],
                ],
            ],
        ];
    }
}
