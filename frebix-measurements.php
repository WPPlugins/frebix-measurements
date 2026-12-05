<?php
/**
 * Plugin Name: Frebix Measurements
 * Plugin URI: https://frebix.com
 * Description: Customers enter their body measurements on made-to-measure products; they are saved per cart line and shown on the order, in emails and in admin.
 * Version: 2.2.6
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * Author: Frebix by Qloudtel
 * Author URI: https://qloud.tel
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: frebix-measurements
 * Domain Path: /languages
 * WC requires at least: 7.0
 * WC tested up to: 11.2
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}


// frebix-ui:start — the shared Frebix admin look (lib/frebix-ui, synced by tools/sync-ui.php)
require_once __DIR__ . '/includes/frebix-ui/class-frebix-ui.php';
// frebix-ui:end





// The Frebix Panel module was already loaded in this request (it happens once,
// while this plugin is being activated): leave it to the module.
if (defined('FREBIX_MEASUREMENTS_PATH')) {
    register_activation_hook(__FILE__, 'frebix_measurements_activate');
    return;
}

// Define plugin constants
define('FREBIX_MEASUREMENTS_VERSION', '2.2.6');
define('FREBIX_MEASUREMENTS_PATH', plugin_dir_path(__FILE__));
define('FREBIX_MEASUREMENTS_URL', plugin_dir_url(__FILE__));
define('FREBIX_MEASUREMENTS_FILE', __FILE__);
// The standalone plugin (not the Frebix Panel module): has an uninstall routine, so shows its setting.
define('FREBIX_MEASUREMENTS_STANDALONE', true);


// Declare WooCommerce HPOS compatibility
add_action('before_woocommerce_init', function() {
    if (class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
        \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
            'custom_order_tables',
            __FILE__,
            true
        );
    }
});

// Include required files
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-measurements.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-look.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-display-settings.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-customer-data.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-admin-interface.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-order-handler.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-cart-integration.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-profile-manager.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-privacy.php';
require_once FREBIX_MEASUREMENTS_PATH . 'includes/class-frebix-account.php';

add_action('init', function() {
    load_plugin_textdomain('frebix-measurements', false, dirname(plugin_basename(__FILE__)) . '/languages'); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound -- also sold outside WordPress.org (CodeCanyon), where the plugin must load languages/ itself.
}, 1);

// Initialize plugin on plugins_loaded
add_action('plugins_loaded', function() {
    // Initialize main plugin class
    $GLOBALS['frebix_measurements'] = Frebix_Measurements::instance();
});

// Register AJAX handlers - Always register these
add_action('init', function() {
    if (class_exists('Frebix_Measurements_Admin')) {
        $admin_interface = new Frebix_Measurements_Admin();
        $GLOBALS['frebix_admin_interface'] = $admin_interface;
    }
});

// Activation hook
register_activation_hook(__FILE__, 'frebix_measurements_activate');
function frebix_measurements_activate() {
    // A shop moving over from the older copy (Frebix Panel's module) keeps its settings: move them to the new names
    // first, so the defaults below only fill what's really missing.
    if (class_exists('Frebix_Measurements') && method_exists('Frebix_Measurements', 'move_old_names')) {
        Frebix_Measurements::move_old_names();
    }
    // Set default options
    if (!get_option('frebix_measurements_fields')) {
        update_option('frebix_measurements_fields', Frebix_Measurements::default_fields());
    }
    
    if (!get_option('frebix_measurements_unit')) {
        update_option('frebix_measurements_unit', 'cm');
    }
    
    if (!get_option('frebix_measurements_display_mode')) {
        update_option('frebix_measurements_display_mode', 'global');
    }
}

// Order screens only: the measurements box, the orders-list column and the Print button.
add_action('admin_enqueue_scripts', function() {
    if (!frebix_measurements_is_order_screen()) {
        return;
    }
    wp_enqueue_style('frebix-measurements-admin-style', FREBIX_MEASUREMENTS_URL . 'assets/css/admin.css', array(), FREBIX_MEASUREMENTS_VERSION);
    wp_enqueue_script('frebix-measurements-order', FREBIX_MEASUREMENTS_URL . 'assets/js/admin.js', array('jquery'), FREBIX_MEASUREMENTS_VERSION, true);
    wp_localize_script('frebix-measurements-order', 'frebix_measurements_admin', Frebix_Measurements_Admin::script_data());
});

/** Whether the current admin screen is a WooCommerce orders list or order edit screen (HPOS or not). */
function frebix_measurements_is_order_screen() {
    $screen = function_exists('get_current_screen') ? get_current_screen() : null;
    if (!$screen) {
        return false;
    }
    $ids = array('shop_order', 'edit-shop_order', 'woocommerce_page_wc-orders');
    if (function_exists('wc_get_page_screen_id')) {
        $ids[] = wc_get_page_screen_id('shop-order');
    }
    return in_array($screen->id, $ids, true);
}
