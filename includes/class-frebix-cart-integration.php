<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Cart Integration - Per-item measurements (variation-aware)
 */
class Frebix_Measurements_Cart {

    private static $instance = null;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->init_hooks();
    }

    private function init_hooks() {
        add_filter('woocommerce_add_cart_item_data', array($this, 'add_measurements_to_cart_item'), 10, 3);
        add_filter('woocommerce_get_item_data', array($this, 'display_measurements_in_cart'), 10, 2);
        add_filter('woocommerce_add_to_cart_validation', array($this, 'validate_measurements'), 10, 5);
        add_action('woocommerce_checkout_create_order_line_item', array($this, 'save_measurements_to_order_item'), 10, 4);
        add_action('wp_ajax_frebix_store_measurements', array($this, 'ajax_store_measurements'));
        add_action('wp_ajax_nopriv_frebix_store_measurements', array($this, 'ajax_store_measurements'));
        // A fresh nonce for pages served from a full-page cache (the printed one may have expired).
        add_action('wp_ajax_frebix_measurements_nonce', array($this, 'ajax_fresh_nonce'));
        add_action('wp_ajax_nopriv_frebix_measurements_nonce', array($this, 'ajax_fresh_nonce'));
    }

    /**
     * Whether the product (or its parent) shows measurements at all.
     */
    private function product_takes_measurements($product_id) {
        if (!class_exists('Frebix_Measurements')) {
            return false;
        }
        $parent_id = wp_get_post_parent_id($product_id);
        return Frebix_Measurements::instance()->should_display_measurements($parent_id ? $parent_id : $product_id);
    }

    /**
     * The "Standard size / Custom measurements" choice the store theme adds to the cart form ('' when absent).
     */
    private function posted_fit() {
        // phpcs:ignore WordPress.Security.NonceVerification -- part of WooCommerce's add-to-cart request.
        return isset($_POST['frebix_fit']) ? sanitize_key(wp_unslash($_POST['frebix_fit'])) : '';
    }


    /**
     * The configured fields, keyed by their stable id (the key values are saved under).
     */
    private function configured_fields() {
        return class_exists('Frebix_Measurements') ? Frebix_Measurements::instance()->fields_by_id() : array();
    }

    /** The field names for a list of ids, for messages. */
    private function labels($ids) {
        return implode(', ', array_map(array('Frebix_Measurements', 'label_for'), $ids));
    }

    /** Field limits ("min" / "max", set in the store unit) in the unit the customer typed in. */
    private function limit_in_unit($limit, $unit) {
        $limit = (float) $limit;
        $store = Frebix_Measurements::store_unit();
        if ($unit === $store) {
            return $limit;
        }
        return 'inches' === $unit ? $limit / 2.54 : $limit * 2.54;
    }

    /**
     * Clean submitted measurements: known fields only, numbers as numbers (decimals and "32,5" allowed),
     * each number inside the field's min and max.
     *
     * @param mixed  $raw  Unslashed submitted values.
     * @param string $unit The unit the values were typed in.
     * @return array{clean: array, bad: string[], range: string[]}
     */
    private function clean_measurements($raw, $unit = '') {
        $clean = array();
        $bad = array();
        $range = array();
        if (!is_array($raw)) {
            return array('clean' => $clean, 'bad' => $bad, 'range' => $range);
        }
        $unit = $unit ? $unit : Frebix_Measurements::store_unit();
        $fields = $this->configured_fields();
        foreach ($raw as $key => $value) {
            $key = (string) $key;
            if (!isset($fields[$key]) || is_array($value) || is_object($value)) {
                continue;
            }
            $value = trim(sanitize_text_field((string) $value));
            if ('' === $value) {
                continue;
            }
            $type = isset($fields[$key]['type']) ? $fields[$key]['type'] : 'number';
            if ('number' === $type) {
                $number = str_replace(',', '.', $value);
                if (!is_numeric($number) || (float) $number < 0) {
                    $bad[] = $key;
                    continue;
                }
                // Converted limits get a little room for rounding (values are shown to 0.1).
                $room = $unit === Frebix_Measurements::store_unit() ? 0 : 0.05;
                $min = isset($fields[$key]['min']) && is_numeric($fields[$key]['min']) ? $this->limit_in_unit($fields[$key]['min'], $unit) : null;
                $max = isset($fields[$key]['max']) && is_numeric($fields[$key]['max']) ? $this->limit_in_unit($fields[$key]['max'], $unit) : null;
                if ((null !== $min && (float) $number < $min - $room) || (null !== $max && (float) $number > $max + $room)) {
                    $range[] = $key;
                    continue;
                }
                $value = $number;
            }
            $clean[$key] = $value;
        }
        return array('clean' => $clean, 'bad' => $bad, 'range' => $range);
    }

    /** One message for values that are not numbers or are out of range ('' when all are fine). */
    private function problem_message($result, $unit) {
        $parts = array();
        if (!empty($result['bad'])) {
            /* translators: %s: list of measurement names. */
            $parts[] = sprintf(__('Please enter numbers for: %s', 'frebix-measurements'), $this->labels($result['bad']));
        }
        if (!empty($result['range'])) {
            $fields = $this->configured_fields();
            $items = array();
            foreach ($result['range'] as $id) {
                $f = $fields[$id];
                $min = is_numeric($f['min'] ?? '') ? round($this->limit_in_unit($f['min'], $unit), 1) : null;
                $max = is_numeric($f['max'] ?? '') ? round($this->limit_in_unit($f['max'], $unit), 1) : null;
                $label = Frebix_Measurements::unit_label($unit);
                if (null !== $min && null !== $max) {
                    /* translators: 1: measurement name, 2: lowest value, 3: highest value, 4: unit. */
                    $items[] = sprintf(__('%1$s (%2$s to %3$s %4$s)', 'frebix-measurements'), Frebix_Measurements::label_for($id), $min, $max, $label);
                } elseif (null !== $min) {
                    /* translators: 1: measurement name, 2: lowest value, 3: unit. */
                    $items[] = sprintf(__('%1$s (at least %2$s %3$s)', 'frebix-measurements'), Frebix_Measurements::label_for($id), $min, $label);
                } else {
                    /* translators: 1: measurement name, 2: highest value, 3: unit. */
                    $items[] = sprintf(__('%1$s (at most %2$s %3$s)', 'frebix-measurements'), Frebix_Measurements::label_for($id), $max, $label);
                }
            }
            /* translators: %s: list of measurements with their allowed range. */
            $parts[] = sprintf(__('Please check these measurements: %s', 'frebix-measurements'), implode(', ', $items));
        }
        return implode(' ', $parts);
    }

    /**
     * Ids of required fields missing from a set of measurements.
     */
    private function missing_required($measurements) {
        $missing = array();
        foreach ($this->configured_fields() as $id => $field) {
            if (!empty($field['required']) && (!isset($measurements[$id]) || '' === $measurements[$id])) {
                $missing[] = $id;
            }
        }
        return $missing;
    }

    /** The unit a customer submitted, when they may choose one; else the store unit. */
    private function submitted_unit($value) {
        if (!Frebix_Measurements::unit_switch_on()) {
            return Frebix_Measurements::store_unit();
        }
        return Frebix_Measurements::sanitize_unit(is_string($value) ? $value : '');
    }

    /**
     * Measurements sent with the add-to-cart form itself (hidden inputs the panel writes), or false.
     * These do not depend on the WooCommerce session, so they survive a guest's very first visit.
     * A 'problem' key holds the message when some values were not usable.
     */
    private function posted_measurements() {
        // phpcs:ignore WordPress.Security.NonceVerification -- part of WooCommerce's add-to-cart request.
        if (empty($_POST['frebix_measurements_post']) || !is_array($_POST['frebix_measurements_post'])) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below.
        $unit = $this->submitted_unit(isset($_POST['frebix_measurements_post_unit']) ? sanitize_key(wp_unslash($_POST['frebix_measurements_post_unit'])) : '');
        // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below.
        $result = $this->clean_measurements(map_deep(wp_unslash($_POST['frebix_measurements_post']), 'sanitize_text_field'), $unit);
        $problem = $this->problem_message($result, $unit);
        if (empty($result['clean']) && '' === $problem) {
            return false;
        }
        // phpcs:ignore WordPress.Security.NonceVerification -- part of WooCommerce's add-to-cart request.
        $profile = isset($_POST['frebix_measurements_post_profile']) ? sanitize_text_field(wp_unslash($_POST['frebix_measurements_post_profile'])) : '';
        $out = array(
            'measurements' => $result['clean'],
            'unit'         => $unit,
            'problem'      => $problem,
        );
        if ('' !== $profile) {
            $out['profile_name'] = mb_substr($profile, 0, 60);
        }
        return $out;
    }

    /**
     * The measurements that would go on this cart line (variation first, then parent), or false.
     */
    private function measurements_for_line($product_id, $variation_id = 0) {
        $measurements = $this->posted_measurements();
        // "Made to measure" chosen: only what the shopper entered on this visit counts, never a saved
        // profile they did not confirm for this item.
        $this_visit_only = 'custom' === $this->posted_fit();

        if (empty($measurements) && $variation_id) {
            $measurements = $this->get_measurements_for_product($variation_id, $this_visit_only);
        }

        if (empty($measurements)) {
            $measurements = $this->get_measurements_for_product($product_id, $this_visit_only);
        }

        return empty($measurements) ? false : $measurements;
    }

    public function validate_measurements($passed, $product_id, $quantity, $variation_id = 0, $variations = array()) {
        if (!$passed || !$this->product_takes_measurements($product_id)) {
            return $passed;
        }

        $product_required = get_post_meta($product_id, '_frebix_measurements_required', true) === 'yes';
        $fit = $this->posted_fit();

        // The shopper chose "Standard size": nothing to check unless this product always needs measurements.
        if ('standard' === $fit && !$product_required) {
            return $passed;
        }

        $measurements = $this->measurements_for_line($product_id, $variation_id);

        if (empty($measurements)) {
            // Only block when measurements are a must: the product says so, or the shopper picked "Custom".
            if ($product_required || 'custom' === $fit) {
                wc_add_notice(
                    __('Please provide your measurements before adding this product to cart.', 'frebix-measurements'),
                    'error'
                );
                return false;
            }
            return $passed;
        }

        if (!empty($measurements['problem'])) {
            wc_add_notice(esc_html($measurements['problem']), 'error');
            return false;
        }

        $missing = $this->missing_required($measurements['measurements']);
        if (!empty($missing)) {
            wc_add_notice(
                sprintf(
                    /* translators: %s: list of measurement names. */
                    __('Please add these measurements before adding this product to cart: %s', 'frebix-measurements'),
                    esc_html($this->labels($missing))
                ),
                'error'
            );
            return false;
        }

        return $passed;
    }

    /**
     * Add measurements to cart item — checks parent AND variation IDs
     */
    public function add_measurements_to_cart_item($cart_item_data, $product_id, $variation_id) {
        // Only products that take measurements get them (a saved profile must not land on a belt or gift card).
        if (!$this->product_takes_measurements($product_id)) {
            return $cart_item_data;
        }

        // The shopper chose "Standard size" on the product page: no measurements on this item.
        if ('standard' === $this->posted_fit() && get_post_meta($product_id, '_frebix_measurements_required', true) !== 'yes') {
            return $cart_item_data;
        }

        $measurements = $this->measurements_for_line($product_id, $variation_id);

        if (!empty($measurements)) {
            $cart_item_data['frebix_measurements'] = $measurements['measurements'];
            $cart_item_data['frebix_measurements_unit'] = $measurements['unit'];

            if (!empty($measurements['profile_name'])) {
                $cart_item_data['frebix_measurements_profile'] = $measurements['profile_name'];
            }
            if ('custom' === $this->posted_fit()) {
                $cart_item_data['frebix_measurements_fit'] = 'custom';
                // phpcs:ignore WordPress.Security.NonceVerification -- part of WooCommerce's add-to-cart request.
                if (!empty($_POST['frebix_size_auto'])) {
                    $cart_item_data['frebix_measurements_size_auto'] = 1;
                }
            }

            // Each add with measurements is its own cart line, even for the same product: two dresses
            // for two people must not merge into one line with one set of measurements.
            $cart_item_data['unique_key'] = md5(serialize($measurements) . microtime());
        }

        return $cart_item_data;
    }

    /**
     * Display measurements in cart
     */
    public function display_measurements_in_cart($item_data, $cart_item) {
        if (empty($cart_item['frebix_measurements'])) {
            return $item_data;
        }

        $unit = isset($cart_item['frebix_measurements_unit']) ? $cart_item['frebix_measurements_unit'] : 'cm';
        $unit_label = Frebix_Measurements::unit_label($unit === 'inches' ? 'inches' : 'cm');

        if (!empty($cart_item['frebix_measurements_profile'])) {
            $item_data[] = array(
                'key'   => __('Profile', 'frebix-measurements'),
                'value' => $cart_item['frebix_measurements_profile'],
            );
        }

        if (!empty($cart_item['frebix_measurements_fit'])) {
            $item_data[] = array(
                'key'   => __('Fit', 'frebix-measurements'),
                'value' => !empty($cart_item['frebix_measurements_size_auto']) ? __('Made to measure (size not used)', 'frebix-measurements') : __('Made to measure', 'frebix-measurements'),
            );
        }

        foreach ($cart_item['frebix_measurements'] as $key => $value) {
            if ($value === '') continue;

            $item_data[] = array(
                'key'   => Frebix_Measurements::label_for($key),
                'value' => esc_html($value) . ' ' . esc_html($unit_label),
            );
        }


        return $item_data;
    }

    /**
     * Save measurements to order line item — HIDDEN meta
     */
    public function save_measurements_to_order_item($item, $cart_item_key, $values, $order) {
        if (!empty($values['frebix_measurements'])) {
            // Third param = TRUE = hidden from customer order view
            $item->add_meta_data('_frebix_measurements', $values['frebix_measurements'], true);

            // The field names at the time of the order, so a field removed later still has a label here.
            $labels = array();
            $fields = $this->configured_fields();
            foreach (array_keys((array) $values['frebix_measurements']) as $id) {
                if (isset($fields[$id]['name'])) {
                    $labels[$id] = (string) $fields[$id]['name'];
                }
            }
            if ($labels) {
                $item->add_meta_data('_frebix_measurement_labels', $labels, true);
            }
        }

        if (!empty($values['frebix_measurements_unit'])) {
            $item->add_meta_data('_frebix_measurements_unit', $values['frebix_measurements_unit'], true);
        }

        if (!empty($values['frebix_measurements_profile'])) {
            $item->add_meta_data('_frebix_measurements_profile', $values['frebix_measurements_profile'], true);
        }

        $keep = array('frebix_measurements_fit' => '_frebix_measurements_fit', 'frebix_measurements_size_auto' => '_frebix_measurements_size_auto');
        foreach ($keep as $from => $to) {
            if (!empty($values[$from])) {
                $item->add_meta_data($to, $values[$from], true);
            }
        }
    }

    /**
     * Get measurements for a product (checks session, then user profile)
     */
    public function get_measurements_for_product($product_id, $this_visit_only = false) {
        // Priority 1: Session
        if (function_exists('WC') && WC()->session) {
            $session_data = WC()->session->get('frebix_measurements_' . $product_id);
            if (!empty($session_data) && !empty($session_data['measurements'])) {
                return $session_data;
            }
        }

        if ($this_visit_only) {
            return false;
        }

        // Priority 2: Default profile
        if (is_user_logged_in()) {
            $default_profile = Frebix_Measurements::profiles_on() && class_exists('Frebix_Measurements_Profiles')
                ? Frebix_Measurements_Profiles::instance()->get_default_profile()
                : null;

            if ($default_profile && !empty($default_profile['measurements'])) {
                return array(
                    'measurements' => $default_profile['measurements'],
                    'unit' => Frebix_Measurements::sanitize_unit(isset($default_profile['unit']) ? $default_profile['unit'] : ''),
                    'profile_name' => $default_profile['name'],
                    'profile_id' => $default_profile['id'],
                );
            }

            $measurements = get_user_meta(get_current_user_id(), '_frebix_measurements', true);
            if (!empty($measurements) && is_array($measurements)) {
                return array(
                    'measurements' => $measurements,
                    'unit' => Frebix_Measurements::sanitize_unit(get_user_meta(get_current_user_id(), '_frebix_measurements_unit', true)),
                );
            }
        }

        return false;
    }

    /**
     * AJAX: a fresh nonce for the save call. Pages can be served from a full-page cache long after
     * the nonce printed in them expired; this response is never cached (admin-ajax, POST).
     */
    public function ajax_fresh_nonce() {
        nocache_headers();
        wp_send_json_success(array('nonce' => wp_create_nonce('frebix_measurements_nonce')));
    }

    /**
     * AJAX: Store measurements in session (and, for signed-in customers, in their account).
     */
    public function ajax_store_measurements() {
        check_ajax_referer('frebix_measurements_nonce', 'nonce');

        $product_id = isset($_POST['product_id']) ? absint($_POST['product_id']) : 0;
        $measurements = isset($_POST['measurements']) ? map_deep(wp_unslash($_POST['measurements']), 'sanitize_text_field') : array();
        $unit = $this->submitted_unit(isset($_POST['unit']) ? sanitize_key(wp_unslash($_POST['unit'])) : '');
        $profile_name = isset($_POST['profile_name']) ? mb_substr(sanitize_text_field(wp_unslash($_POST['profile_name'])), 0, 60) : '';
        $profile_id = isset($_POST['profile_id']) ? sanitize_text_field(wp_unslash($_POST['profile_id'])) : '';
        $save_to_account = isset($_POST['save_to_account']) && 'yes' === sanitize_key(wp_unslash($_POST['save_to_account']));
        $fit_pref = '';
        $tailor_note = '';

        if (!$product_id || !get_post($product_id)) {
            wp_send_json_error(array('message' => __('Product not found. Please refresh the page.', 'frebix-measurements')));
        }

        $result = $this->clean_measurements($measurements, $unit);

        $problem = $this->problem_message($result, $unit);
        if ('' !== $problem) {
            wp_send_json_error(array('message' => $problem, 'fields' => array_merge($result['bad'], $result['range'])));
        }

        $clean = $result['clean'];

        if (empty($clean)) {
            wp_send_json_error(array('message' => __('Please enter at least one measurement.', 'frebix-measurements')));
        }

        // Required fields are checked when the item is added to the cart (validate_measurements()), so a
        // customer can save part of their measurements and finish later.

        $notice = '';
        $profile = null;

        // Save to the customer's account as a named profile (profile ids are only ever their own).
        $profiles_on = is_user_logged_in() && Frebix_Measurements::profiles_on() && class_exists('Frebix_Measurements_Profiles');
        if ($profiles_on && $save_to_account) {
            $manager = Frebix_Measurements_Profiles::instance();
            if ('' !== $profile_id && $manager->get_profile_by_id($profile_id)) {
                $manager->update_profile($profile_id, $clean, $unit, null, $profile_name);
                $profile = $manager->get_profile_by_id($profile_id);
            } else {
                $saved = $manager->save_profile('' !== $profile_name ? $profile_name : __('My measurements', 'frebix-measurements'), $clean, $unit);
                if ($saved) {
                    $profile = $saved;
                } else {
                    $max    = Frebix_Measurements::max_profiles();
                    $notice = sprintf(
                        /* translators: %d: the most sets of measurements a customer can keep. */
                        _n('Your account already holds %d set of measurements, so this one was used for this item only.', 'Your account already holds %d sets of measurements, so this one was used for this item only.', $max, 'frebix-measurements'),
                        $max
                    );
                }
            }
        } elseif (!$profiles_on || !$save_to_account) {
            $profile_id = '';
        }
        if ($profile) {
            $profile_id = (string) $profile['id'];
            $profile_name = (string) $profile['name'];
        }

        $session_data = array(
            'measurements' => $clean,
            'unit' => $unit,
            'profile_name' => $profile_name,
            'profile_id' => $profile_id,
            'fit_pref' => $fit_pref,
            'tailor_note' => $tailor_note,
        );

        // Save to session for this product
        if (function_exists('WC') && WC()->session) {
            // A first-time guest has no session cookie yet, and WooCommerce throws away session data
            // without one. Start the session now so the measurements are still there at add-to-cart.
            if (!WC()->session->has_session()) {
                WC()->session->set_customer_session_cookie(true);
            }

            WC()->session->set('frebix_measurements_' . $product_id, $session_data);

            // ALSO save to parent product if this is a variation
            $parent_id = wp_get_post_parent_id($product_id);
            if ($parent_id) {
                WC()->session->set('frebix_measurements_' . $parent_id, $session_data);
            }

            // Write now rather than at shutdown, so a quick add-to-cart cannot race the save.
            WC()->session->save_data();
        }

        // With profiles off, a signed-in customer's last measurements are kept on their account as one set.
        if (is_user_logged_in() && !$profiles_on) {
            update_user_meta(get_current_user_id(), '_frebix_measurements', $clean);
            update_user_meta(get_current_user_id(), '_frebix_measurements_unit', $unit);
            update_user_meta(get_current_user_id(), '_frebix_measurements_updated', current_time('mysql'));
        }

        wp_send_json_success(array(
            'message' => '' !== $notice ? $notice : __('Measurements saved', 'frebix-measurements'),
            'measurements' => $clean,
            'unit' => $unit,
            'profile_id' => $profile_id,
            'profile_name' => $profile_name,
            'profile' => $profile ? array(
                'id' => (string) $profile['id'],
                'name' => (string) $profile['name'],
                'unit' => Frebix_Measurements::sanitize_unit(isset($profile['unit']) ? $profile['unit'] : ''),
                'measurements' => (array) $profile['measurements'],
                'is_default' => !empty($profile['is_default']),
            ) : null,
        ));
    }
}

Frebix_Measurements_Cart::instance();
