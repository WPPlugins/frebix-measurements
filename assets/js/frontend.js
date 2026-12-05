/*
 * Frebix Measurements: the product-page choice ("Standard size" / "Made to measure"), the summary
 * under it, and the measuring drawer in its three styles (dressform, steps, tape).
 * Saving works the same in every style: values go to the session (AJAX) and into the add-to-cart
 * form as hidden inputs. After a save, document gets a "frebix:measurements-saved" event.
 */
jQuery(function ($) {
    'use strict';

    var cfg = window.frebix_measurements || {};
    var i18n = cfg.i18n || {};
    var look = cfg.look || {};
    var storeUnit = cfg.unit === 'inches' ? 'inches' : 'cm';
    var currentUnit = storeUnit;
    var lastFocus = null;
    var filled = false;
    var saved = false; // saved in this page view (or this visit, from the session)
    var scrollY = 0;

    var $panel = $('#frebix-measurements-offcanvas');
    var $overlay = $('.frebix-offcanvas-overlay');
    var style = $panel.data('style') || 'dressform';
    var $choice = $('[data-fxm-choice]').first();

    function t(key, fallback) {
        return i18n[key] || fallback;
    }

    function fmt(text) {
        var args = Array.prototype.slice.call(arguments, 1);
        var n = 0;
        return String(text).replace(/%(\d+\$)?[sd]/g, function (m, pos) {
            var i = pos ? parseInt(pos, 10) - 1 : n++;
            return args[i] !== undefined ? args[i] : '';
        });
    }

    function $inputs() { return $panel.find('.frebix-input[data-field]'); }
    function $fields() { return $panel.find('.fxm-field'); }
    function isOpen() { return $panel.hasClass('active'); }

    function unitLabel(unit) {
        return unit === 'inches' ? t('in', 'in') : t('cm', 'cm');
    }

    function getProductId() {
        var id = $('.frebix-measurement-trigger').data('product-id');
        if (id && id > 0) return id;
        if (cfg.product_id > 0) return cfg.product_id;
        id = $('input[name="product_id"]').val();
        if (id && id > 0) return id;
        id = $('.single_add_to_cart_button').val();
        if (id && id > 0) return id;
        var match = ($('body').attr('class') || '').match(/postid-(\d+)/);
        return match ? match[1] : 0;
    }

    function $cartForm() {
        var $c = $choice.closest('form.cart');
        if (!$c.length) $c = $('.frebix-measurement-trigger').first().closest('form.cart');
        if (!$c.length) $c = $('form.cart').first();
        return $c;
    }

    /* ---------- Units ---------- */

    function toNumber(value) {
        var n = parseFloat(String(value).replace(',', '.'));
        return isNaN(n) ? null : n;
    }

    function convert(value, from, to) {
        if (from === to) return value;
        return to === 'inches' ? value / 2.54 : value * 2.54;
    }

    function round1(value) {
        return Math.round(value * 10) / 10;
    }

    function setUnit(unit, convertValues) {
        unit = unit === 'inches' ? 'inches' : 'cm';
        var from = currentUnit;

        $inputs().each(function () {
            var $input = $(this);
            if (convertValues && from !== unit) {
                var value = toNumber($input.val());
                if (value !== null && value > 0) {
                    $input.val(round1(convert(value, from, unit)));
                }
            }
            var min = toNumber($input.attr('data-min'));
            var max = toNumber($input.attr('data-max'));
            if (min !== null) $input.attr('min', Math.floor(convert(min, storeUnit, unit) * 10) / 10);
            if (max !== null) $input.attr('max', Math.ceil(convert(max, storeUnit, unit) * 10) / 10);
        });

        currentUnit = unit;
        $panel.find('.frebix-unit').text(unitLabel(unit));
        $panel.find('input[name="unit"]').val(unit);
        $panel.find('.frebix-unit-btn').each(function () {
            var on = $(this).data('unit') === unit;
            $(this).toggleClass('active', on).attr('aria-pressed', on ? 'true' : 'false');
        });
        if (typeof checkUnusual === 'function') $fields().each(function () { checkUnusual($(this)); });
        if (style === 'tape') buildTapes();
        if (style === 'steps') { updateConversion(); renderSteps(); }
    }

    $(document).on('click', '.frebix-unit-btn', function () {
        setUnit($(this).data('unit'), true);
    });

    $(document).on('change blur', '#frebix-measurements-offcanvas .frebix-input', function () {
        markDone();
    });


    /* ---------- Dress form: the line and how-to for the field in focus ---------- */

    function showFigure($field) {
        if (!$field || !$field.length) return;
        var figure = $field.attr('data-figure') || '';
        $panel.find('.fxm-line').each(function () {
            this.classList.toggle('is-on', this.getAttribute('data-line') === figure && figure !== '');
        });
        $panel.find('.fxm-how b').text($field.attr('data-name') || '');
        $panel.find('.fxm-how span').text($field.attr('data-help') || '');
    }

    function markDone() {
        $fields().each(function () {
            var figure = $(this).attr('data-figure');
            if (!figure) return;
            var has = toNumber($(this).find('.frebix-input').val()) !== null;
            $panel.find('.fxm-line[data-line="' + figure + '"]').each(function () {
                this.classList.toggle('is-done', has);
            });
        });
        if (style === 'steps' && typeof renderSteps === 'function') renderSteps();
    }

    $(document).on('focusin', '#frebix-measurements-offcanvas .fxm-field', function () {
        if (style !== 'steps') showFigure($(this));
    });


    /* ---------- Filling the form ---------- */

    function fill(values, unit) {
        values = values || {};
        $inputs().each(function () {
            var key = $(this).attr('data-field');
            $(this).val(Object.prototype.hasOwnProperty.call(values, key) ? values[key] : '');
        });
        var shown = cfg.unit_switch === 'yes' && unit ? unit : storeUnit;
        currentUnit = shown;
        setUnit(shown, false);
        markDone();
    }

    function profileById(id) {
        var list = cfg.profiles || [];
        for (var i = 0; i < list.length; i++) {
            if (String(list[i].id) === String(id)) return list[i];
        }
        return null;
    }

    function fillFirstTime() {
        if (filled) return;
        filled = true;
        var s = cfg.saved || {};
        var $select = $('#frebix-profile-select');
        if ($select.length) {
            var profile = profileById(s.profile_id) || null;
            if (!profile) {
                for (var i = 0; i < (cfg.profiles || []).length; i++) {
                    if (cfg.profiles[i].is_default) { profile = cfg.profiles[i]; break; }
                }
            }
            $select.val(profile ? profile.id : '');
            $('#frebix-profile-name').val(profile ? profile.name : '');
        }
        fill(s.measurements, s.unit);
        if (s.fit_pref) $panel.find('input[name="fit_pref"][value="' + s.fit_pref + '"]').prop('checked', true);
        if (s.tailor_note) $panel.find('textarea[name="tailor_note"]').val(s.tailor_note);
    }

    $(document).on('change', '#frebix-profile-select', function () {
        var profile = profileById($(this).val());
        $('#frebix-profile-name').val(profile ? profile.name : '');
        if (profile) {
            fill(profile.measurements, profile.unit);
        } else {
            fill({}, currentUnit);
        }
        if (style === 'steps') goStep(0, false);
    });

    /* ---------- Open / close ---------- */

    function focusables() {
        return $panel.find('a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])').filter(':visible');
    }

    function lockScroll(on) {
        var body = document.body;
        if (on) {
            scrollY = window.pageYOffset || document.documentElement.scrollTop;
            body.style.position = 'fixed';
            body.style.top = (-scrollY) + 'px';
            body.style.left = '0';
            body.style.right = '0';
            body.style.overflow = 'hidden';
        } else {
            body.style.position = '';
            body.style.top = '';
            body.style.left = '';
            body.style.right = '';
            body.style.overflow = '';
            window.scrollTo(0, scrollY);
        }
    }

    function open() {
        if (!$panel.length) return;
        fillFirstTime();
        lastFocus = document.activeElement;
        $panel.addClass('active').attr('aria-hidden', 'false');
        $overlay.addClass('active');
        $('.frebix-measurement-trigger').attr('aria-expanded', 'true');
        lockScroll(true);
        if (style === 'tape') buildTapes();
        if (style === 'steps') {
            var firstEmpty = 0;
            $fields().each(function (i) {
                if (toNumber($(this).find('.frebix-input').val()) === null) { firstEmpty = i; return false; }
                firstEmpty = i;
            });
            goStep(saved ? 0 : firstEmpty, false);
        } else {
            showFigure($fields().first());
        }
        setTimeout(function () {
            var $first = style === 'steps' ? $fields().eq(step).find('.frebix-input') : $inputs().first();
            if (!$first.length) $first = focusables().first();
            ($first.length ? $first : $panel).trigger('focus');
            if (style === 'tape') $fields().each(function () { placeTape($(this)); });
        }, 60);
    }

    function close() {
        if (!isOpen()) return;
        $panel.removeClass('active').attr('aria-hidden', 'true');
        $overlay.removeClass('active');
        $('.frebix-measurement-trigger').attr('aria-expanded', 'false');
        lockScroll(false);
        // Closed without saving after choosing "Made to measure": back to "Standard size".
        if (!saved && $choice.length && !cfg.required_product) {
            setFit('standard');
        }
        var back = lastFocus && document.body.contains(lastFocus) && $(lastFocus).is(':visible') ? lastFocus : null;
        if (!back) {
            var $trigger = $('.frebix-measurement-trigger').filter(':visible').first();
            back = $trigger.length ? $trigger[0] : null;
        }
        if (back && back.focus) back.focus();
        lastFocus = null;
    }

    $(document).on('click', '.frebix-measurement-trigger, .fxm-edit', function (e) {
        e.preventDefault();
        if ($(this).is('[data-fit]')) setFit('custom');
        open();
    });

    $(document).on('click', '.frebix-close, .frebix-offcanvas-overlay', function () {
        close();
    });

    $(document).on('keydown', function (e) {
        if (!isOpen()) return;
        if (e.key === 'Escape' || e.key === 'Esc') {
            e.preventDefault();
            close();
            return;
        }
        if (e.key === 'Tab') {
            var $f = focusables();
            if (!$f.length) { e.preventDefault(); return; }
            var first = $f[0];
            var last = $f[$f.length - 1];
            var inside = $.contains($panel[0], document.activeElement);
            if (e.shiftKey && (document.activeElement === first || !inside)) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && (document.activeElement === last || !inside)) {
                e.preventDefault();
                first.focus();
            }
        }
    });

    /* ---------- Product-page choice ---------- */

    function sizeRow() {
        var $form = $cartForm();
        var $row = $();
        $form.find('table.variations tr, .variations > *').each(function () {
            var $sel = $(this).find('select[name^="attribute_"]');
            if (!$sel.length) return;
            var name = String($sel.attr('name') || '') + ' ' + $(this).find('label, th').text();
            if (/size|taille|gr(ö|o)(ß|ss)e|talla|tamanho/i.test(name)) { $row = $(this); return false; }
        });
        return $row;
    }

    var autoPicked = false;

    function setFit(fit) {
        if (!$choice.length) return;
        var custom = fit === 'custom';
        $choice.find('.fxm-opt').each(function () {
            $(this).attr('aria-checked', String($(this).data('fit') === fit));
        });
        var $form = $cartForm();
        var $input = $choice.find('.fxm-fit-input');
        if ($form.length && $input.length && !$.contains($form[0], $input[0])) {
            $input.appendTo($form); // the choice sits outside the cart form: keep the value inside it
        }
        $input.val(custom ? 'custom' : 'standard');
        $choice.find('.fxm-summary').prop('hidden', !(custom && saved));

        var mode = $choice.attr('data-size-mode') || 'closest';
        var $row = sizeRow();
        $form.find('input[name="frebix_size_auto"]').remove();
        $row.removeClass('fxm-size-hidden').find('.fxm-size-note').remove();
        var $sel = $row.find('select[name^="attribute_"]');
        if (!custom || !$row.length) {
            // Back to a standard size: undo a size we picked behind the scenes.
            if (autoPicked && $sel.length) {
                $sel.val('').trigger('change');
            }
            autoPicked = false;
            return;
        }
        if (mode === 'skip') {
            if (!$sel.val() || autoPicked) {
                var first = $sel.find('option').filter(function () { return this.value !== ''; }).first().val();
                if (first && $sel.val() !== first) $sel.val(first).trigger('change');
                autoPicked = !!first;
            }
            if (autoPicked) $('<input type="hidden" name="frebix_size_auto" value="1">').appendTo($form);
            $row.addClass('fxm-size-hidden');
        } else {
            var $label = $row.find('label').first();
            if (!$label.length) $label = $row.find('th, .label').first();
            $('<span class="fxm-size-note">').text(t('closest', 'Closest standard size (helps our tailor)')).appendTo($label);
        }
    }

    $(document).on('click', '.fxm-opt[data-fit="standard"]', function () {
        setFit('standard');
    });

    $(document).on('keydown', '.fxm-choice-opts', function (e) {
        if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown'].indexOf(e.key) === -1) return;
        var $opts = $(this).find('.fxm-opt');
        if ($opts.length < 2) return;
        e.preventDefault();
        var $other = $opts.filter('[aria-checked="false"]').first();
        $other.trigger('focus').trigger('click');
    });

    // Stop "Add to cart" with "Made to measure" chosen and nothing saved: open the drawer instead.
    $(document).on('submit', 'form.cart', function (e) {
        if (!$choice.length || saved) return;
        if ($choice.find('.fxm-fit-input').val() !== 'custom' && !cfg.required_product) return;
        e.preventDefault();
        e.stopImmediatePropagation();
        open();
        $panel.find('.frebix-form-message').removeClass('success').addClass('error').text(t('needSome', 'Please add your measurements first.'));
    });

    function summaryText(values) {
        var names = [];
        $fields().each(function () {
            var key = $(this).find('.frebix-input').attr('data-field');
            if (values[key] !== undefined && values[key] !== '') names.push(($(this).attr('data-name') || key) + ' ' + values[key]);
        });
        var shown = names.slice(0, 3);
        var rest = names.length - shown.length;
        var text = shown.join(' · ');
        if (rest > 0) text += ' · ' + fmt(t('more', '%d more'), rest);
        return text + ', ' + (currentUnit === 'inches' ? t('inInches', 'in inches') : t('inCm', 'in cm'));
    }

    function showSaved(values) {
        saved = true;
        $choice.find('.fxm-summary-vals').text(summaryText(values));
        if ($choice.find('.fxm-opt').length) {
            setFit('custom');
        } else {
            $choice.find('.fxm-summary').prop('hidden', false);
        }
    }

    /* ---------- Save ---------- */

    function missingRequired() {
        var miss = [];
        $inputs().each(function () {
            if ($(this).prop('required') && $.trim(String($(this).val())) === '') {
                miss.push($(this).closest('.fxm-field').attr('data-name') || '');
            }
        });
        return miss;
    }

    $(document).on('submit', '#frebix-measurements-form', function (e) {
        e.preventDefault();

        var $form = $(this);
        var messageDiv = $form.find('.frebix-form-message');
        var saveBtn = $form.find('.frebix-save-btn');
        var productId = getProductId();

        var measurements = {};
        $inputs().each(function () {
            var key = $(this).attr('data-field');
            var val = $.trim(String($(this).val()));
            $(this).closest('.fxm-box').removeClass('is-invalid');
            $(this).removeAttr('aria-invalid');
            if (key && val) measurements[key] = val;
        });

        if (Object.keys(measurements).length === 0) {
            messageDiv.removeClass('success').addClass('error').text(t('enterOne', 'Please enter at least one measurement.'));
            return;
        }

        var miss = missingRequired();
        if (miss.length) {
            $inputs().each(function () {
                if ($(this).prop('required') && $.trim(String($(this).val())) === '') {
                    $(this).attr('aria-invalid', 'true').closest('.fxm-box').addClass('is-invalid');
                }
            });
            messageDiv.removeClass('success').addClass('error').text(fmt(t('missing', 'Please fill in: %s'), miss.join(', ')));
            var $firstBad = $inputs().filter('[aria-invalid="true"]').first();
            if (style === 'steps') goStep($fields().index($firstBad.closest('.fxm-field')), true);
            else $firstBad.trigger('focus');
            return;
        }

        if (!productId) {
            messageDiv.removeClass('success').addClass('error').text(t('noProduct', 'Product not found. Please refresh the page.'));
            return;
        }

        var profileId = $form.find('[name="profile_id"]').val() || '';
        var profileName = $.trim($form.find('[name="profile_name"]').val() || '');
        var saveToAccount = $form.find('[name="save_to_account"]').is(':checked') ? 'yes' : 'no';
        var fitPref = '';
        var note = '';
        var unit = currentUnit;

        var saveLabel = saveBtn.text();
        saveBtn.prop('disabled', true).text(t('saving', 'Saving…'));

        function fail(text, fields) {
            messageDiv.removeClass('success').addClass('error').text(text);
            (fields || []).forEach(function (key) {
                $inputs().filter('[data-field="' + key + '"]').attr('aria-invalid', 'true').closest('.fxm-box').addClass('is-invalid');
            });
            saveBtn.prop('disabled', false).text(saveLabel);
        }

        // Copy the values into the add-to-cart form too, so they reach the cart line even when the
        // visitor's WooCommerce session is brand new.
        function copyToCartForm(values, savedUnit, name) {
            var $cart = $cartForm();
            if (!$cart.length) return;
            $cart.find('input.frebix-measurements-post').remove();
            function add(n, v) {
                $('<input>', { type: 'hidden', 'class': 'frebix-measurements-post', name: n, value: v }).appendTo($cart);
            }
            Object.keys(values).forEach(function (key) { add('frebix_measurements_post[' + key + ']', values[key]); });
            add('frebix_measurements_post_unit', savedUnit);
            if (name) add('frebix_measurements_post_profile', name);
            if (fitPref) add('frebix_measurements_post_pref', fitPref);
            if (note) add('frebix_measurements_post_note', note);
        }

        function save(nonce) {
            $.ajax({
                url: cfg.ajax_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    action: 'frebix_store_measurements',
                    nonce: nonce,
                    product_id: productId,
                    measurements: measurements,
                    unit: unit,
                    profile_id: profileId,
                    profile_name: profileName,
                    save_to_account: saveToAccount,
                    fit_pref: fitPref,
                    tailor_note: note
                },
                success: function (response) {
                    if (!(response && response.success)) {
                        var d = response && response.data ? response.data : {};
                        fail(d.message || t('error', 'Something went wrong. Please try again.'), d.fields);
                        return;
                    }
                    var data = response.data || {};
                    var values = data.measurements || measurements;
                    var savedUnit = data.unit || unit;
                    copyToCartForm(values, savedUnit, data.profile_name || profileName);
                    cfg.saved = { measurements: values, unit: savedUnit, profile_id: data.profile_id || profileId, fit_pref: fitPref, tailor_note: note };
                    if (data.profile && data.profile.id) {
                        var existing = profileById(data.profile.id);
                        if (existing) {
                            $.extend(existing, data.profile);
                            $('#frebix-profile-select option').filter(function () { return this.value === String(data.profile.id); }).text(data.profile.name);
                        } else {
                            cfg.profiles = (cfg.profiles || []).concat([data.profile]);
                            var $select = $('#frebix-profile-select');
                            if ($select.length) {
                                $('<option>', { value: data.profile.id, text: data.profile.name }).insertBefore($select.find('option[value=""]'));
                                $select.val(data.profile.id);
                            } else {
                                $form.find('input[name="profile_id"]').val(data.profile.id);
                            }
                        }
                    }
                    saveBtn.prop('disabled', false).text(saveLabel);
                    showSaved(values);
                    // Without the choice (button mode) the trigger keeps its old relabel.
                    $('.frebix-measurement-trigger').not('.fxm-opt').text(t('update', 'Update measurements'));
                    var message = data.message || t('saved', 'Measurements saved');
                    messageDiv.removeClass('error').addClass('success').text(message);
                    close();
                    // Say it once more on the page, where focus now is.
                    var $live = $('#fxm-live');
                    if (!$live.length) $live = $('<div id="fxm-live" class="fxm-sr" role="status" aria-live="polite">').appendTo('body');
                    $live.text('');
                    setTimeout(function () { $live.text(message); }, 50);
                    document.dispatchEvent(new CustomEvent('frebix:measurements-saved', { detail: { measurements: values, unit: savedUnit, productId: productId, fitPref: fitPref, note: note } }));
                },
                error: function () {
                    fail(t('networkError', 'Could not save. Check your connection and try again.'));
                }
            });
        }

        // The page may come from a full-page cache with an expired nonce: ask for a fresh one first.
        $.ajax({
            url: cfg.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: { action: 'frebix_measurements_nonce' },
            success: function (response) {
                save(response && response.success && response.data && response.data.nonce ? response.data.nonce : cfg.nonce);
            },
            error: function () {
                save(cfg.nonce);
            }
        });
    });

    /* ---------- Start ---------- */

    if ($panel.find('.fxm-figbox').length) $panel.addClass('has-figure');
    if (cfg.required_product && $choice.length) setFit('custom');
    // Measurements already saved on this visit (the session): show them under the choice.
    if (cfg.saved && cfg.saved.session && cfg.saved.measurements && Object.keys(cfg.saved.measurements).length) {
        filled = false;
        fillFirstTime();
        showSaved(cfg.saved.measurements);
        copyToCartFormStart(cfg.saved);
    }

    function copyToCartFormStart(s) {
        var $cart = $cartForm();
        if (!$cart.length) return;
        $cart.find('input.frebix-measurements-post').remove();
        Object.keys(s.measurements).forEach(function (key) {
            $('<input>', { type: 'hidden', 'class': 'frebix-measurements-post', name: 'frebix_measurements_post[' + key + ']', value: s.measurements[key] }).appendTo($cart);
        });
        $('<input>', { type: 'hidden', 'class': 'frebix-measurements-post', name: 'frebix_measurements_post_unit', value: s.unit || storeUnit }).appendTo($cart);
    }
});
