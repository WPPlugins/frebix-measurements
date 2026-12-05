jQuery(function ($) {
    'use strict';

    var cfg = window.frebix_measurements_admin || {};
    var i18n = cfg.i18n || {};
    function t(key, fallback) { return i18n[key] || fallback; }
    function esc(text) { return $('<div>').text(text).html(); }

    /* ORDER SCREEN: print the measurements box (print styles in admin.css show only the box) */
    $(document).on('click', '.frebix-print-btn', function () {
        var $box = $(this).closest('.frebix-meta-box');
        $('.frebix-meta-box').removeClass('frebix-printing');
        $box.addClass('frebix-printing');
        $('body').addClass('frebix-print-measurements');
        window.print();
    });
    window.addEventListener('afterprint', function () {
        $('body').removeClass('frebix-print-measurements');
        $('.frebix-meta-box').removeClass('frebix-printing');
    });

    /* TABS */
    $('.frebix-tab').on('click', function (e) {
        e.preventDefault();
        var tab = $(this).data('tab');
        $('.frebix-tab').removeClass('active');
        $(this).addClass('active');
        $('.frebix-tab-panel').removeClass('active');
        $('#' + tab).addClass('active');
        if (history.replaceState) history.replaceState(null, '', '#' + tab);
        toggleCategoryPanel();
    });

    if (window.location.hash) {
        var hash = window.location.hash.substring(1);
        var $tab = $('.frebix-tab[data-tab="' + hash + '"]');
        if ($tab.length) $tab.trigger('click');
    }

    function toggleCategoryPanel() {
        var mode = $('input[name="frebix_measurements_display_mode"]:checked').val();
        if (mode === 'category') {
            $('#frebix-categories-panel').show();
        } else {
            $('#frebix-categories-panel').hide();
        }
    }

    $(document).on('change', 'input[name="frebix_measurements_display_mode"]', function () {
        $('.frebix-radio').removeClass('is-active');
        $(this).closest('.frebix-radio').addClass('is-active');
        toggleCategoryPanel();
    });

    // Unit radio — bind on both click and change for reliability
    $(document).on('change', 'input[name="frebix_measurements_unit"]', function () {
        $('input[name="frebix_measurements_unit"]').each(function () {
            $(this).closest('.frebix-radio').toggleClass('is-active', this.checked);
        });
    });

    // Also handle clicks directly on labels (some themes block the default)
    $(document).on('click', '.frebix-radio', function (e) {
        var $radio = $(this).find('input[type="radio"]');
        if ($radio.length && !$radio.prop('checked')) {
            $radio.prop('checked', true)[0].dispatchEvent(new Event('change', { bubbles: true })); // native, so the save bar notices
        }
        // Prevent label from also firing the change twice
        if (e.target.tagName !== 'INPUT') {
            e.preventDefault();
        }
    });

    // Same for display mode
    $(document).on('click', '.frebix-radio', function (e) {
        var $radio = $(this).find('input[type="radio"]');
        if ($radio.length && $radio.attr('name') === 'frebix_measurements_display_mode' && !$radio.prop('checked')) {
            $radio.prop('checked', true)[0].dispatchEvent(new Event('change', { bubbles: true })); // native, so the save bar notices
        }
    });

    toggleCategoryPanel();

    var $settingsForm = $('#frebix-settings-form');
    if ($.fn.wpColorPicker) {
        // A picked colour counts as a change, so the save bar shows.
        $('.frebix-color-picker').wpColorPicker({ change: function () { $settingsForm.addClass('is-dirty'); } });
    }

    // Discard on the save bar puts the form back: redraw what depends on it.
    $settingsForm.on('fxui:reset', function () {
        $('input[name="frebix_measurements_unit"], input[name="frebix_measurements_display_mode"]').each(function () {
            $(this).closest('.frebix-radio').toggleClass('is-active', this.checked);
        });
        toggleCategoryPanel();
        if ($.fn.wpColorPicker) {
            $('.frebix-color-picker').each(function () { $(this).wpColorPicker('color', this.value); });
            $settingsForm.removeClass('is-dirty');
        }
    });

    // Result of a save: the kit's toast (top right, hides itself).
    function toast(text, bad) {
        $('.fxui-toast').remove();
        var $t = $('<div class="fxui-toast" role="' + (bad ? 'alert' : 'status') + '"></div>').toggleClass('is-bad', !!bad).text(text).appendTo(document.body);
        setTimeout(function () { $t.addClass('is-gone'); }, 3800);
    }

    /* SAVE SETTINGS */
    $('#frebix-settings-form').on('submit', function (e) {
        e.preventDefault();
        e.stopPropagation();

        var $form = $(this);
        var $btn = $form.find('button[type="submit"]');

        var data = $form.serializeArray();
        data.push({ name: 'action', value: 'frebix_measurements_save_settings' });
        data.push({ name: 'nonce', value: cfg.nonce });

        $btn.prop('disabled', true);

        $.ajax({
            url: cfg.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: data,
            success: function (response) {
                if (response && response.success) {
                    toast((response.data && response.data.message) || t('settingsSaved', 'Settings saved'));
                    // What was saved is the new starting point for Discard.
                    $form.find('input, select, textarea').each(function () {
                        if (this.type === 'checkbox' || this.type === 'radio') { this.defaultChecked = this.checked; }
                        else if (this.tagName === 'SELECT') { $(this).find('option').each(function () { this.defaultSelected = this.selected; }); }
                        else { this.defaultValue = this.value; }
                    });
                } else {
                    $form.addClass('is-dirty');
                    toast((response && response.data && response.data.message) || t('unknownError', 'Something went wrong. Please try again.'), true);
                }
            },
            error: function (xhr) {
                var msg = t('networkError', 'Could not reach the site. Check your connection and try again.');
                if (xhr && xhr.responseText) {
                    try {
                        var parsed = JSON.parse(xhr.responseText);
                        if (parsed.data && parsed.data.message) msg = parsed.data.message;
                    } catch (er) {
                        msg = t('serverError', 'The site answered with an error (%s).').replace('%s', xhr.status);
                    }
                }
                $form.addClass('is-dirty');
                toast(msg, true);
            },
            complete: function () {
                $btn.prop('disabled', false);
            }
        });
    });

    /* FIELDS PAGE */
    if ($('#frebix-fields-list').length && $.fn.sortable) {
        $('#frebix-fields-list').sortable({
            handle: '.frebix-drag-handle',
            axis: 'y',
            tolerance: 'pointer',
            update: function () {
                $('#frebix-fields-list .frebix-field-row').each(function (idx) {
                    $(this).attr('data-index', idx);
                    $(this).find('input, textarea, select').each(function () {
                        var name = $(this).attr('name');
                        if (name) $(this).attr('name', name.replace(/fields\[\d+\]/, 'fields[' + idx + ']'));
                    });
                });
            }
        });
    }

    $('#frebix-add-field').on('click', function () {
        var idx = $('#frebix-fields-list .frebix-field-row').length;
        $('#frebix-fields-list').append(buildFieldRow(idx));
    });

    // "Add a ready set": appends the set's fields (skipping names already in the list); save to keep them.
    $('#frebix-add-preset').on('change', function () {
        var key = $(this).val();
        var set = (cfg.presets || {})[key];
        $(this).val('');
        if (!set) return;
        var have = {};
        $('#frebix-fields-list input[name*="[name]"]').each(function () { have[String($(this).val()).toLowerCase()] = true; });
        $('#frebix-fields-list .frebix-empty').remove();
        set.forEach(function (f) {
            if (have[String(f.name).toLowerCase()]) return;
            var idx = $('#frebix-fields-list .frebix-field-row').length;
            var $row = $(buildFieldRow(idx));
            $row.find('input[name*="[name]"]').val(f.name);
            $row.find('input[name*="[group]"]').val(f.group || '');
            $row.find('input[name*="[min]"]').val(f.min);
            $row.find('input[name*="[max]"]').val(f.max);
            $row.find('input[name*="[help_text]"]').val(f.help_text || '');
            $row.find('select[name*="[figure]"]').val(f.figure || 'none');
            $row.find('input[name*="[required]"]').prop('checked', !!f.required);
            $('#frebix-fields-list').append($row);
        });
        $('#frebix-save-fields').closest('.frebix-actions').find('.frebix-save-status').removeClass('success error').text('');
    });

    // Drawer style cards: keep the chosen card marked.
    $(document).on('change', 'input[name="frebix_look[style]"]', function () {
        $('input[name="frebix_look[style]"]').each(function () {
            $(this).closest('.frebix-radio').toggleClass('is-active', this.checked);
        });
    });

    // Two-click confirm from the shared Frebix kit: it cancels the first click, so only the second removes.
    $(document).on('click', '.frebix-remove-field', function (e) {
        if (e.isDefaultPrevented()) return;
        $(this).closest('.frebix-field-row').remove();
    });

    $('#frebix-save-fields').on('click', function () {
        var $btn = $(this);
        var $status = $btn.siblings('.frebix-save-status');
        var fields = [];

        $('#frebix-fields-list .frebix-field-row').each(function () {
            var $row = $(this);
            var field = {
                id: $row.find('input[name*="[id]"]').val() || '',
                name: $row.find('input[name*="[name]"]').val(),
                group: $row.find('input[name*="[group]"]').val(),
                placeholder: $row.find('input[name*="[placeholder]"]').val(),
                min: $row.find('input[name*="[min]"]').val(),
                max: $row.find('input[name*="[max]"]').val(),
                help_text: $row.find('input[name*="[help_text]"]').val(),
                figure: $row.find('select[name*="[figure]"]').val() || '',
                required: $row.find('input[name*="[required]"]').is(':checked') ? 1 : 0
            };
            if (field.name) fields.push(field);
        });

        if (fields.length === 0) {
            $status.addClass('error').text(t('addOneField', 'Add at least one field.'));
            return;
        }

        $btn.prop('disabled', true);
        $status.removeClass('success error').text(t('saving', 'Saving…'));

        $.ajax({
            url: cfg.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: { action: 'frebix_measurements_save_fields', nonce: cfg.nonce, fields: fields },
            success: function (response) {
                if (response && response.success) {
                    $status.addClass('success').text((response.data && response.data.message) || t('fieldsSaved', 'Fields saved'));
                    setTimeout(function () { location.reload(); }, 800);
                } else if (response && response.data && response.data.message) {
                    $status.addClass('error').text(response.data.message);
                } else {
                    $status.addClass('error').text(t('unknownError', 'Something went wrong. Please try again.'));
                }
            },
            error: function () {
                $status.addClass('error').text(t('networkError', 'Could not reach the site. Check your connection and try again.'));
            },
            complete: function () {
                $btn.prop('disabled', false);
            }
        });
    });

    function buildFieldRow(idx) {
        var n = 'fields[' + idx + ']';
        return '<div class="frebix-field-row" data-index="' + idx + '">' +
            '<span class="frebix-drag-handle"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="6" r="1"/><circle cx="15" cy="6" r="1"/><circle cx="9" cy="12" r="1"/><circle cx="15" cy="12" r="1"/><circle cx="9" cy="18" r="1"/><circle cx="15" cy="18" r="1"/></svg></span>' +
            '<div class="frebix-field-inputs">' +
                '<div class="frebix-grid-3">' +
                    '<label><span>' + esc(t('fieldName', 'Field name')) + '</span><input type="text" name="' + n + '[name]" placeholder="' + esc(t('egName', 'e.g. Bust')) + '"><input type="hidden" name="' + n + '[id]" value=""></label>' +
                    '<label><span>' + esc(t('group', 'Group')) + '</span><input type="text" name="' + n + '[group]" placeholder="' + esc(t('egGroup', 'e.g. Upper body')) + '"></label>' +
                    '<label><span>' + esc(t('placeholder', 'Placeholder')) + '</span><input type="text" name="' + n + '[placeholder]"></label>' +
                '</div>' +
                '<div class="frebix-grid-3">' +
                    '<label><span>' + esc(t('min', 'Min')) + '</span><input type="number" step="any" name="' + n + '[min]"></label>' +
                    '<label><span>' + esc(t('max', 'Max')) + '</span><input type="number" step="any" name="' + n + '[max]"></label>' +
                    '<label><span>' + esc(t('picture', 'Picture')) + '</span><select name="' + n + '[figure]">' + (cfg.figures || []).map(function (o) { return '<option value="' + esc(o[0]) + '">' + esc(o[1]) + '</option>'; }).join('') + '</select></label>' +
                    '<label class="frebix-checkbox-inline"><input type="checkbox" name="' + n + '[required]" value="1"><span>' + esc(t('required', 'Required')) + '</span></label>' +
                '</div>' +
                '<label class="frebix-full"><span>' + esc(t('helpText', 'Help text')) + '</span><input type="text" name="' + n + '[help_text]"></label>' +
            '</div>' +
            '<button type="button" class="frebix-remove-field" title="' + esc(t('remove', 'Remove')) + '" aria-label="' + esc(t('remove', 'Remove')) + '" data-fxui-confirm="' + esc(t('removeField', 'Click again to remove')) + '"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2m3 0v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/></svg></button>' +
        '</div>';
    }
});
