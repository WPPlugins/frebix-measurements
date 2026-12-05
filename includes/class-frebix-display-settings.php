<?php
/**
 * Product edit box: per-product on/off ("Per product" mode) and "measurements required".
 */
if (!defined('ABSPATH')) {
    exit;
}

class Frebix_Measurements_Product_Box {

    public function __construct() {
        add_action('add_meta_boxes', array($this, 'add_product_meta_box'));
        add_action('save_post_product', array($this, 'save_product_meta_box'));
    }

    public function add_product_meta_box() {
        add_meta_box(
            'frebix_measurement_settings',
            __('Measurements', 'frebix-measurements'),
            array($this, 'render_product_meta_box'),
            'product',
            'side',
            'default'
        );
    }

    public function render_product_meta_box($post) {
        $override = get_post_meta($post->ID, '_frebix_measurement_override', true);
        wp_nonce_field('frebix_measurement_meta_box', 'frebix_measurement_meta_box_nonce');
        ?>
        <p>
            <label for="frebix_measurement_override"><?php esc_html_e('Measurements on this product', 'frebix-measurements'); ?></label>
            <select name="frebix_measurement_override" id="frebix_measurement_override" style="width: 100%; margin-top: 5px;">
                <option value=""><?php esc_html_e('Use the store setting', 'frebix-measurements'); ?></option>
                <option value="enable" <?php selected($override, 'enable'); ?>><?php esc_html_e('Enable measurements', 'frebix-measurements'); ?></option>
                <option value="disable" <?php selected($override, 'disable'); ?>><?php esc_html_e('Disable measurements', 'frebix-measurements'); ?></option>
            </select>
        </p>
        <p class="description"><?php esc_html_e('Overrides the store-wide and category settings for this product. With "Per product" chosen in the settings, only products set to Enable show measurements.', 'frebix-measurements'); ?></p>
        <p>
            <label>
                <input type="checkbox" name="frebix_measurements_required" value="yes" <?php checked(get_post_meta($post->ID, '_frebix_measurements_required', true), 'yes'); ?>>
                <?php esc_html_e('Measurements required to buy', 'frebix-measurements'); ?>
            </label>
        </p>
        <p class="description"><?php esc_html_e('Customers must enter their measurements before adding this product to the cart.', 'frebix-measurements'); ?></p>
        <input type="hidden" name="frebix_measurements_required_present" value="1">
        <?php
    }

    public function save_product_meta_box($post_id) {
        if (!isset($_POST['frebix_measurement_meta_box_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['frebix_measurement_meta_box_nonce'])), 'frebix_measurement_meta_box')) {
            return;
        }

        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        if (isset($_POST['frebix_measurement_override'])) {
            $override = sanitize_key(wp_unslash($_POST['frebix_measurement_override']));
            update_post_meta($post_id, '_frebix_measurement_override', in_array($override, array('enable', 'disable'), true) ? $override : '');
        }

        // Only when the box was on the form, so other saves never clear the tick.
        if (isset($_POST['frebix_measurements_required_present'])) {
            if (isset($_POST['frebix_measurements_required']) && 'yes' === $_POST['frebix_measurements_required']) {
                update_post_meta($post_id, '_frebix_measurements_required', 'yes');
            } else {
                delete_post_meta($post_id, '_frebix_measurements_required');
            }
        }
    }
}
