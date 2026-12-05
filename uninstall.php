<?php
/**
 * Runs when Frebix Measurements is deleted from the Plugins screen.
 *
 * Nothing is removed unless the shop owner switched on "Delete settings and saved customer
 * measurements when the plugin is deleted" (Measurements > Settings > Advanced). Measurements on
 * orders are always kept.
 */
if (!defined('ABSPATH') || !defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

if ('yes' !== get_option('frebix_measurements_delete_data', 'no')) {
    return;
}

// The Frebix Panel Measurements module uses the same settings and customer data: leave them for it.
if ('yes' === get_option('frebix_module_measurements', 'no')) {
    return;
}

require_once __DIR__ . '/includes/class-frebix-privacy.php';
Frebix_Measurements_Privacy::delete_plugin_data();
