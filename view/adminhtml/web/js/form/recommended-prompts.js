define([
    'Magento_Ui/js/lib/view/utils/async',
    'mage/translate'
], function ($, $t) {
    'use strict';

    return function (prompts, element) {
        $.async('select[name$="[attribute_code]"]', element, function (attribute) {
            var textarea = $(attribute).closest('tr').find('textarea[name$="[prompt]"]'),
                label = $t('Insert recommended prompt'),
                picker = $('<select>', {
                    'class': 'catalogai-recommended-prompts',
                    'aria-controls': textarea.attr('id'),
                    'aria-label': label
                }).insertBefore(textarea);

            function refresh() {
                var selected = attribute.options[attribute.selectedIndex],
                    choices = prompts[attribute.value],
                    type;

                picker.empty().append(new Option(label, '')).prop('disabled', attribute.disabled || !attribute.value);

                if (!attribute.value) {
                    return;
                }

                if (!Array.isArray(choices)) {
                    type = selected.dataset.inputType === 'text' ? 'text' : 'textarea';
                    choices = prompts.default[type];
                }

                choices.forEach(function (choice) {
                    var prompt = choice.prompt.replace('%1', function () {
                        return selected.text;
                    });

                    picker.append(new Option(choice.label, prompt));
                });
            }

            picker.on('change', function () {
                if (this.value && !textarea.prop('disabled')) {
                    textarea.val(this.value).trigger('input').trigger('change').trigger('focus');
                    this.selectedIndex = 0;
                }
            });

            $(attribute).on('change', refresh);
            refresh();
        });
    };
});
