<?php
/**
 * Frebix UI loader. Plugins require this file; it only registers this copy of the kit.
 *
 * Several Frebix plugins ship their own copy of the kit, maybe at different versions. Every copy registers
 * here, and on plugins_loaded the NEWEST one is loaded (frebix-ui-core.php beside it), so the class, its CSS
 * and its JS always come from the same, newest copy. Plugins use the class only from admin_menu onwards.
 * Source of truth: ~/Frebix/lib/frebix-ui/ (tools/sync-ui.php copies it into each plugin; never edit copies).
 */

defined( 'ABSPATH' ) || exit;

$GLOBALS['fxui_kits']['Frebix_UI_V1'][ __DIR__ ] = '1.4.2'; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose. Keep in step with VER in frebix-ui-core.php.
$GLOBALS['fxui_kits_trimmed']['Frebix_UI_V1'][ __DIR__ ] = true; // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose

if ( ! function_exists( 'frebix_ui_v1_load' ) ) {
	function frebix_ui_v1_load() { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose (one menu, one kit)
		if ( class_exists( 'Frebix_UI_V1', false ) ) {
			return;
		}
		$copies = $GLOBALS['fxui_kits']['Frebix_UI_V1'] ?? array();
		// WordPress.org copies leave out the Pro parts; when a full copy is here too, the full one is used.
		$full = array_diff_key( $copies, $GLOBALS['fxui_kits_trimmed']['Frebix_UI_V1'] ?? array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- shared by every Frebix plugin on purpose
		if ( $full ) {
			$copies = $full;
		}
		uasort( $copies, 'version_compare' );
		$dir = array_key_last( $copies );
		if ( $dir ) {
			require_once $dir . '/frebix-ui-core.php';
		}
	}
	if ( did_action( 'plugins_loaded' ) ) {
		add_action( 'init', 'frebix_ui_v1_load', -1000 );
	} else {
		add_action( 'plugins_loaded', 'frebix_ui_v1_load', -1000 );
	}
}
