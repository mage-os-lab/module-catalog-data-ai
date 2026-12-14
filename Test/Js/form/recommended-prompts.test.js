define([
    'jquery',
    'MageOS_CatalogDataAI/js/form/recommended-prompts'
], function ($, init) {
    'use strict';

    describe('Recommended prompt picker', function () {
        var table,
            row = '<tr><td><select name="row[attribute_code]">' +
                '<option value="meta_title" data-input-type="text">Title</option>' +
                '<option value="badge" data-input-type="text">Badge</option>' +
                '<option value="care" data-input-type="textarea">Care</option>' +
                '<option value="guide" data-input-type="texteditor">Guide</option>' +
                '</select></td><td><textarea name="row[prompt]">Saved</textarea></td></tr>',
            prompts = {
                meta_title: [{label: 'Compact', prompt: 'Shorten {{name}}'}],
                default: {
                    text: [{label: 'Label', prompt: 'One line for %1'}],
                    textarea: [{label: 'Paragraph', prompt: 'Several lines for %1'}]
                }
            };

        beforeEach(function () {
            table = $('<table><tbody></tbody></table>').appendTo('body');
            table.find('tbody').append(row);
        });

        afterEach(function () {
            table.remove();
        });

        it('keeps edits on attribute changes and uses the selected input type', function () {
            var attribute = table.find('select'),
                textarea = table.find('textarea'),
                picker;

            init(prompts, table[0]);
            picker = table.find('select:not([name])');
            expect(textarea.val()).toBe('Saved');
            picker.val('Shorten {{name}}').trigger('change');
            expect(textarea.val()).toBe('Shorten {{name}}');
            expect(picker.val()).toBe('');

            textarea.val('Edited');
            attribute.val('badge').trigger('change');
            expect(picker.find('option:last').val()).toBe('One line for Badge');
            attribute.val('care').trigger('change');
            expect(picker.find('option:last').val()).toBe('Several lines for Care');
            attribute.val('guide').trigger('change');
            expect(picker.find('option:last').val()).toBe('Several lines for Guide');
            expect(picker.find('option').length).toBe(2);
            expect(textarea.val()).toBe('Edited');
        });

        it('disables the picker for inherited prompts', function () {
            table.find('select, textarea').prop('disabled', true);
            init(prompts, table[0]);
            expect(table.find('select:not([name])').prop('disabled')).toBe(true);
        });

        it('inserts into a row added after initialization without changing the saved row', function (done) {
            init(prompts, table[0]);
            table.find('tbody').append(row);

            window.requestAnimationFrame(function () {
                table.find('tr:last select:not([name])').val('Shorten {{name}}').trigger('change');
                expect(table.find('textarea').first().val()).toBe('Saved');
                expect(table.find('textarea').last().val()).toBe('Shorten {{name}}');
                done();
            });
        });
    });
});
