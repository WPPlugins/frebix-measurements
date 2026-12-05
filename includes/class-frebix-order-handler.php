<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Order Handler - HPOS-compatible, per-line-item measurement display
 */
class Frebix_Measurements_Orders {
    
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
        // Hide meta keys starting with _ from being displayed as order item meta
        add_filter('woocommerce_order_item_get_formatted_meta_data', array($this, 'hide_internal_meta'), 10, 2);
        
        // Display under each product line: order details, thank-you page and emails (HTML + plain text).
        // This is the one place customers and emails see them, so there is no second block.
        add_action('woocommerce_order_item_meta_end', array($this, 'display_item_measurements'), 10, 4);
        
        // Display under each product line in the admin order screen (the hook above does not fire there).
        add_action('woocommerce_after_order_itemmeta', array($this, 'display_admin_item_measurements'), 10, 3);
        
        // Admin meta box
        add_action('add_meta_boxes', array($this, 'register_meta_box'));
        
        // Orders list column
        add_filter('manage_woocommerce_page_wc-orders_columns', array($this, 'add_column'), 20);
        add_filter('manage_edit-shop_order_columns', array($this, 'add_column'), 20);
        add_action('manage_woocommerce_page_wc-orders_custom_column', array($this, 'render_column'), 10, 2);
        add_action('manage_shop_order_posts_custom_column', array($this, 'render_column'), 10, 2);
    }
    
    /**
     * Hide our internal meta from default WooCommerce order item meta display
     */
    public function hide_internal_meta($formatted_meta, $item) {
        foreach ($formatted_meta as $key => $meta) {
            if (strpos($meta->key, '_frebix_') === 0) {
                unset($formatted_meta[$key]);
            }
        }
        return $formatted_meta;
    }
    
    /**
     * The rows to show for an order line: label => "value unit", in the order the values were saved.
     *
     * @return array{rows: array<int, array{0: string, 1: string}>, profile: string}
     */
    public static function item_rows($item) {
        $out = array('rows' => array(), 'profile' => '', 'extras' => array());
        if (!is_object($item) || !method_exists($item, 'get_meta')) {
            return $out;
        }
        $measurements = $item->get_meta('_frebix_measurements');
        if (empty($measurements) || !is_array($measurements)) {
            return $out;
        }
        $unit = $item->get_meta('_frebix_measurements_unit');
        $unit = 'inches' === ($unit ? $unit : Frebix_Measurements::store_unit()) ? 'inches' : 'cm';
        $unit_label = Frebix_Measurements::unit_label($unit);
        $labels = $item->get_meta('_frebix_measurement_labels');
        foreach ($measurements as $key => $value) {
            if ($value === '' || $value === null || is_array($value)) {
                continue;
            }
            $out['rows'][] = array(Frebix_Measurements::label_for($key, $labels), $value . ' ' . $unit_label);
        }
        // Orders before 2.2.1 kept the profile name as _frebix_profile_name.
        // org-precheck: off
        $out['profile'] = (string) ($item->get_meta('_frebix_measurements_profile') ?: $item->get_meta('_frebix_profile_name'));
        // org-precheck: on
        $out['extras'] = self::item_extras($item);
        return $out;
    }

    /**
     * Fit, fit preference and the note for the tailor on an order line: label => value pairs.
     *
     * @return array<int, array{0: string, 1: string}>
     */
    public static function item_extras($item) {
        $extras = array();
        if ('custom' === $item->get_meta('_frebix_measurements_fit')) {
            $extras[] = array(__('Fit', 'frebix-measurements'), $item->get_meta('_frebix_measurements_size_auto') ? __('Made to measure (size not used)', 'frebix-measurements') : __('Made to measure', 'frebix-measurements'));
        }
        return $extras;
    }

    /**
     * Display measurements under each product line item
     */
    public function display_item_measurements($item_id, $item, $order = null, $plain_text = false) {
        $data = self::item_rows($item);
        if (empty($data['rows'])) {
            return;
        }

        // Plain-text emails: text lines, no markup.
        if (!is_object($plain_text) && !empty($plain_text)) {
            echo "\n";
            if ($data['profile']) {
                echo esc_html(wp_strip_all_tags(__('Profile:', 'frebix-measurements')) . ' ' . wp_strip_all_tags($data['profile'])) . "\n";
            }
            echo esc_html(wp_strip_all_tags(__('Measurements:', 'frebix-measurements'))) . "\n";
            foreach (array_merge($data['rows'], $data['extras']) as $row) {
                echo '- ' . esc_html(wp_strip_all_tags($row[0]) . ': ' . wp_strip_all_tags($row[1])) . "\n";
            }
            return;
        }

        $is_admin = is_admin();
        ?>
        <div class="frebix-item-measurements <?php echo $is_admin ? 'frebix-admin-view' : 'frebix-customer-view'; ?>">
            <?php if ($data['profile']) : ?>
                <div class="frebix-profile-name">
                    <strong><?php esc_html_e('Profile:', 'frebix-measurements'); ?></strong>
                    <?php echo esc_html($data['profile']); ?>
                </div>
            <?php endif; ?>
            
            <div class="frebix-measurement-label"><?php esc_html_e('Measurements:', 'frebix-measurements'); ?></div>
            <ul class="frebix-measurement-list">
                <?php foreach (array_merge($data['rows'], $data['extras']) as $row) : ?>
                    <li>
                        <span class="frebix-label"><?php echo esc_html($row[0]); ?>:</span>
                        <span class="frebix-value"><?php echo esc_html($row[1]); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }
    
    /**
     * Admin order screen: measurements under the line, in WooCommerce's own item-meta table.
     */
    public function display_admin_item_measurements($item_id, $item, $product = null) {
        if (!is_object($item) || !method_exists($item, 'is_type') || !$item->is_type('line_item')) {
            return;
        }
        
        $data = self::item_rows($item);
        if (empty($data['rows'])) {
            return;
        }
        ?>
        <div class="view frebix-item-measurements frebix-admin-view">
            <table cellspacing="0" class="display_meta">
                <?php if ($data['profile']) : ?>
                    <tr>
                        <th><?php esc_html_e('Profile:', 'frebix-measurements'); ?></th>
                        <td><?php echo esc_html($data['profile']); ?></td>
                    </tr>
                <?php endif; ?>
                <?php foreach (array_merge($data['rows'], $data['extras']) as $row) : ?>
                    <tr>
                        <th><?php echo esc_html($row[0]); ?>:</th>
                        <td><?php echo esc_html($row[1]); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
        <?php
    }
    
    public function register_meta_box() {
        $screen = 'shop_order';
        
        if (class_exists('\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController')) {
            $controller = wc_get_container()->get(\Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController::class);
            if ($controller->custom_orders_table_usage_is_enabled()) {
                $screen = wc_get_page_screen_id('shop-order');
            }
        }
        
        add_meta_box(
            'frebix-order-measurements',
            __('Customer Measurements', 'frebix-measurements'),
            array($this, 'render_meta_box'),
            $screen,
            'side',
            'high'
        );
    }
    
    public function render_meta_box($post_or_order) {
        $order = $post_or_order instanceof WP_Post ? wc_get_order($post_or_order->ID) : $post_or_order;
        
        if (!$order) {
            return;
        }
        
        $items_with_measurements = array();
        
        foreach ($order->get_items() as $item) {
            $data = self::item_rows($item);
            if (!empty($data['rows'])) {
                $data['name'] = $item->get_name();
                $items_with_measurements[] = $data;
            }
        }
        
        if (empty($items_with_measurements)) {
            echo '<p>' . esc_html__('No measurements for this order.', 'frebix-measurements') . '</p>';
            return;
        }
        ?>
        <div class="frebix-meta-box" data-print-title="<?php
            /* translators: %s: order number. */
            echo esc_attr(sprintf(__('Measurements for order #%s', 'frebix-measurements'), $order->get_order_number()));
        ?>">
            <?php foreach ($items_with_measurements as $item_data) : ?>
                <div class="frebix-meta-item">
                    <h4><?php echo esc_html($item_data['name']); ?></h4>
                    
                    <?php if ($item_data['profile']) : ?>
                        <p class="frebix-meta-profile"><?php echo esc_html($item_data['profile']); ?></p>
                    <?php endif; ?>
                    
                    <table class="frebix-meta-table">
                        <?php foreach (array_merge($item_data['rows'], $item_data['extras']) as $row) : ?>
                            <tr>
                                <td class="frebix-meta-label"><?php echo esc_html($row[0]); ?></td>
                                <td class="frebix-meta-value"><?php echo esc_html($row[1]); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endforeach; ?>
            
            <button type="button" class="button button-small frebix-print-btn">
                <?php esc_html_e('Print', 'frebix-measurements'); ?>
            </button>
        </div>
        <?php
    }
    
    public function add_column($columns) {
        $new = array();
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'order_status') {
                $new['frebix_measurements'] = esc_html__('Measurements', 'frebix-measurements');
            }
        }
        return $new;
    }
    
    public function render_column($column, $order_or_id) {
        if ($column !== 'frebix_measurements') {
            return;
        }
        
        $order = is_numeric($order_or_id) ? wc_get_order($order_or_id) : $order_or_id;
        
        if (!$order) {
            echo '<span aria-hidden="true">&ndash;</span>';
            return;
        }
        
        foreach ($order->get_items() as $item) {
            if ($item->get_meta('_frebix_measurements')) {
                echo '<span class="dashicons dashicons-yes frebix-has-measurements" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html__('Has measurements', 'frebix-measurements') . '</span>';
                return;
            }
        }
        
        echo '<span aria-hidden="true">&ndash;</span><span class="screen-reader-text">' . esc_html__('No measurements', 'frebix-measurements') . '</span>';
    }
}

Frebix_Measurements_Orders::instance();
