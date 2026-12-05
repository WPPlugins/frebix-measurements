<?php
/**
 * Body measurements are personal data: WordPress's export and erase tools (Tools > Export / Erase
 * Personal Data), a suggested privacy policy text, and the clean-up used when the plugin is deleted.
 */
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements_Privacy {

    const ORDERS_PER_PAGE = 10;

    /** User meta the plugin writes. */
    const USER_META = array('_frebix_measurements', '_frebix_measurements_unit', '_frebix_measurements_updated', '_frebix_measurement_profiles');

    /** Order line meta the plugin writes. */
    // org-precheck: off (_frebix_profile_name: the profile name on orders before 2.2.1)
    const ITEM_META = array('_frebix_measurements', '_frebix_measurements_unit', '_frebix_measurements_profile', '_frebix_profile_name', '_frebix_measurement_labels', '_frebix_measurements_fit', '_frebix_measurements_size_auto', '_frebix_measurements_fit_pref', '_frebix_measurements_note');
    // org-precheck: on

    /** Options the plugin writes (deleted only when the shop owner asks for it on uninstall). */
    const OPTIONS = array(
        'frebix_measurements_fields', 'frebix_measurements_unit', 'frebix_measurements_display_mode', 'frebix_measurements_categories',
        'frebix_measurements_ui', 'frebix_measurements_unit_switch', 'frebix_measurements_profiles_on',
        'frebix_measurements_max_profiles', 'frebix_measurements_delete_data', 'frebix_measurements_names_moved', 'frebix_measurements_endpoint', 'frebix_measurements_look',
    );

    private static $instance = null;

    public static function instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_filter('wp_privacy_personal_data_exporters', array($this, 'register_exporter'));
        add_filter('wp_privacy_personal_data_erasers', array($this, 'register_eraser'));
        add_action('admin_init', array($this, 'policy_text'));
    }

    public function register_exporter($exporters) {
        $exporters['frebix-measurements'] = array(
            'exporter_friendly_name' => __('Body measurements', 'frebix-measurements'),
            'callback'               => array($this, 'export'),
        );
        return $exporters;
    }

    public function register_eraser($erasers) {
        $erasers['frebix-measurements'] = array(
            'eraser_friendly_name' => __('Body measurements', 'frebix-measurements'),
            'callback'             => array($this, 'erase'),
        );
        return $erasers;
    }

    /** "Bust: 92 cm" pairs for one set of values. */
    private function pairs($measurements, $unit, $labels = array()) {
        $out = array();
        $unit_label = Frebix_Measurements::unit_label('inches' === $unit ? 'inches' : 'cm');
        foreach ((array) $measurements as $key => $value) {
            if ('' === (string) $value || is_array($value)) {
                continue;
            }
            $out[] = array('name' => Frebix_Measurements::label_for($key, $labels), 'value' => $value . ' ' . $unit_label);
        }
        return $out;
    }

    /** The customer's orders, a page at a time. */
    private function orders($email, $page) {
        if (!function_exists('wc_get_orders')) {
            return array();
        }
        $customer = array($email);
        $user = get_user_by('email', $email);
        if ($user) {
            $customer[] = $user->ID;
        }
        return wc_get_orders(array(
            'customer' => $customer,
            'limit'    => self::ORDERS_PER_PAGE,
            'page'     => $page,
            'orderby'  => 'ID',
            'order'    => 'ASC',
            'type'     => 'shop_order',
        ));
    }

    /**
     * Exporter: the saved sets on the account (page 1), then measurements on each order line.
     */
    public function export($email, $page = 1) {
        $page = max(1, (int) $page);
        $data = array();

        if (1 === $page) {
            $user = get_user_by('email', $email);
            if ($user) {
                $main = get_user_meta($user->ID, '_frebix_measurements', true);
                if (is_array($main) && $main) {
                    $pairs = $this->pairs($main, get_user_meta($user->ID, '_frebix_measurements_unit', true) ?: Frebix_Measurements::store_unit());
                    $updated = get_user_meta($user->ID, '_frebix_measurements_updated', true);
                    if ($updated) {
                        $pairs[] = array('name' => __('Last updated', 'frebix-measurements'), 'value' => $updated);
                    }
                    $data[] = array(
                        'group_id'    => 'frebix-measurements',
                        'group_label' => __('Saved measurements', 'frebix-measurements'),
                        'item_id'     => 'frebix-measurements-' . $user->ID,
                        'data'        => $pairs,
                    );
                }
                $profiles = get_user_meta($user->ID, '_frebix_measurement_profiles', true);
                foreach (is_array($profiles) ? $profiles : array() as $profile) {
                    $pairs = array_merge(
                        array(array('name' => __('Profile', 'frebix-measurements'), 'value' => isset($profile['name']) ? $profile['name'] : '')),
                        $this->pairs(isset($profile['measurements']) ? $profile['measurements'] : array(), isset($profile['unit']) ? $profile['unit'] : '')
                    );
                    $data[] = array(
                        'group_id'    => 'frebix-measurement-profiles',
                        'group_label' => __('Measurement profiles', 'frebix-measurements'),
                        'item_id'     => 'frebix-profile-' . (isset($profile['id']) ? sanitize_key($profile['id']) : md5(wp_json_encode($profile))),
                        'data'        => $pairs,
                    );
                }
            }
        }

        $orders = $this->orders($email, $page);
        foreach ($orders as $order) {
            foreach ($order->get_items() as $item) {
                $m = $item->get_meta('_frebix_measurements');
                if (empty($m) || !is_array($m)) {
                    continue;
                }
                $pairs = array_merge(
                    array(
                        array('name' => __('Order', 'frebix-measurements'), 'value' => $order->get_order_number()),
                        array('name' => __('Product', 'frebix-measurements'), 'value' => $item->get_name()),
                    ),
                    Frebix_Measurements_Orders::item_rows($item)['profile'] !== '' ? array(array('name' => __('Profile', 'frebix-measurements'), 'value' => Frebix_Measurements_Orders::item_rows($item)['profile'])) : array(),
                    $this->pairs($m, $item->get_meta('_frebix_measurements_unit'), $item->get_meta('_frebix_measurement_labels')),
                    array_map(function ($row) {
                        return array('name' => $row[0], 'value' => $row[1]);
                    }, Frebix_Measurements_Orders::item_extras($item))
                );
                $data[] = array(
                    'group_id'    => 'frebix-order-measurements',
                    'group_label' => __('Measurements on orders', 'frebix-measurements'),
                    'item_id'     => 'frebix-order-item-' . $item->get_id(),
                    'data'        => $pairs,
                );
            }
        }

        return array('data' => $data, 'done' => count($orders) < self::ORDERS_PER_PAGE);
    }

    /**
     * Eraser: removes the saved sets from the account. Measurements on orders are removed only when
     * WooCommerce is set to remove personal data from orders on request (WooCommerce > Settings >
     * Accounts & Privacy); otherwise they are kept for the order and the shop owner is told so.
     */
    public function erase($email, $page = 1) {
        $page = max(1, (int) $page);
        $removed = false;
        $retained = false;
        $messages = array();

        if (1 === $page) {
            $user = get_user_by('email', $email);
            if ($user) {
                foreach (self::USER_META as $key) {
                    if (metadata_exists('user', $user->ID, $key)) {
                        delete_user_meta($user->ID, $key);
                        $removed = true;
                    }
                }
            }
        }

        $erase_orders = 'yes' === get_option('woocommerce_erasure_request_removes_order_data', 'no');
        $orders = $this->orders($email, $page);
        $kept = 0;
        foreach ($orders as $order) {
            $changed = false;
            foreach ($order->get_items() as $item) {
                if (!$item->get_meta('_frebix_measurements')) {
                    continue;
                }
                if (!$erase_orders) {
                    $kept++;
                    continue;
                }
                foreach (self::ITEM_META as $key) {
                    $item->delete_meta_data($key);
                }
                $item->save();
                $changed = true;
            }
            if ($changed) {
                $removed = true;
            }
        }
        if ($kept) {
            $retained = true;
            $messages[] = sprintf(
                /* translators: %d: number of order lines. */
                _n('Measurements on %d order line were kept, because WooCommerce is set to keep personal data in orders.', 'Measurements on %d order lines were kept, because WooCommerce is set to keep personal data in orders.', $kept, 'frebix-measurements'),
                $kept
            );
        }

        return array(
            'items_removed'  => $removed,
            'items_retained' => $retained,
            'messages'       => $messages,
            'done'           => count($orders) < self::ORDERS_PER_PAGE,
        );
    }

    /** Suggested text for the site's privacy policy (Settings > Privacy > Policy guide). */
    public function policy_text() {
        if (!function_exists('wp_add_privacy_policy_content')) {
            return;
        }
        $text = '<p class="privacy-policy-tutorial">' . esc_html__('Suggested text for stores that take body measurements with Frebix Measurements. Change it to match how your store uses them.', 'frebix-measurements') . '</p>'
            . '<strong class="privacy-policy-tutorial">' . esc_html__('Suggested text:', 'frebix-measurements') . '</strong> '
            . '<p>' . esc_html__('When you order made-to-measure items, we ask for your body measurements (for example bust, waist and hips). We use them only to make and fit your order.', 'frebix-measurements') . '</p>'
            . '<p>' . esc_html__('Measurements are stored with your order. If you have an account and choose to save them, they are also kept in your account so you do not have to enter them again, and you can see them under My account. While you shop, they are kept in your shopping session until you check out.', 'frebix-measurements') . '</p>'
            . '<p>' . esc_html__('We keep measurements on orders for as long as we keep the order. You can ask us for a copy of your measurements or to delete them at any time.', 'frebix-measurements') . '</p>';
        wp_add_privacy_policy_content(__('Frebix Measurements', 'frebix-measurements'), wp_kses_post($text));
    }

    /**
     * Delete the plugin's settings, the measurements saved on customer accounts and product settings.
     * Measurements on orders are kept: they are part of the order record.
     */
    public static function delete_plugin_data() {
        foreach (self::OPTIONS as $option) {
            delete_option($option);
        }
        foreach (self::USER_META as $key) {
            delete_metadata('user', 0, $key, '', true);
        }
        foreach (array('_frebix_measurement_override', '_frebix_measurements_required') as $key) {
            delete_metadata('post', 0, $key, '', true);
        }
        // Shopping sessions are left alone (they hold whole carts) and expire on their own within days.
    }
}

Frebix_Measurements_Privacy::instance();
