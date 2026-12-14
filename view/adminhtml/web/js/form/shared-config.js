define(['jquery'], function ($) {
    'use strict';

    return function (config, element) {
        var form = $(element.form),
            translation = form.find('#ai_integration_automatic_translation'),
            enabled = translation.find('#ai_integration_automatic_translation_general_enable'),
            engine = translation.find('#ai_integration_automatic_translation_translations_engine_engine');

        // Automatic Translation requires a language, attributes and an engine even on a fresh install.
        if (enabled.val() !== '0' || engine.val() !== '') {
            return;
        }

        // Leave an unused group out of both validation and submission until the merchant edits it.
        translation.addClass('ignore-validate');
        form.on('afterValidate.catalogAi', function () {
            translation.prop('disabled', true);
        });
        translation.one('input change', ':input', function () {
            translation.removeClass('ignore-validate');
            form.off('afterValidate.catalogAi');
        });
    };
});
