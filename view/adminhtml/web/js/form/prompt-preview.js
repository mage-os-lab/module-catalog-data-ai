define([
    'uiElement',
    'jquery',
    'mage/translate'
], function (Element, $, $t) {
    'use strict';

    return Element.extend({
        defaults: {
            template: 'MageOS_CatalogDataAI/form/prompt-preview',
            sku: '',
            prompt: '',
            loading: false,
            error: '',
            result: null,
            imports: {
                prompt: '${ $.provider }:data.prompt'
            },
            listens: {
                'sku prompt': 'clearPreview'
            }
        },

        initObservable: function () {
            return this._super().observe(['sku', 'prompt', 'loading', 'error', 'result']);
        },

        clearPreview: function () {
            this.error('');
            this.result(null);
        },

        preview: function () {
            var sku = this.sku().trim(),
                prompt = this.prompt() || '';

            this.clearPreview();

            if (!sku || !prompt.trim()) {
                this.error($t('Enter a SKU and a prompt template to preview.'));

                return;
            }

            this.loading(true);
            $.ajax({
                url: this.previewUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    form_key: window.FORM_KEY,
                    sku: sku,
                    prompt: prompt
                }
            }).done(function (response) {
                if (sku !== this.sku().trim() || prompt !== this.prompt()) {
                    return;
                }

                if (response.success) {
                    this.result(response.resolved_prompt);
                } else {
                    this.error(response.message || $t('The prompt could not be previewed.'));
                }
            }.bind(this)).fail(function () {
                this.error($t('The prompt could not be previewed. Please try again.'));
            }.bind(this)).always(function () {
                this.loading(false);
            }.bind(this));
        }
    });
});
