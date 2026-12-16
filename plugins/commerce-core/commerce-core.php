<?php
/**
 * Plugin Name: Commerce Core
 * Description: First-party cross-theme commerce plugin for the Commerce Platform ecosystem. Provides modular, independently toggleable Wishlist, Product Comparison, Shipping Policy (Prefer Free Shipping), and Demo Importer capabilities across Commerce Base and all industry child themes.
 * Version: 1.4.0
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Author: Commerce Platform
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: commerce-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_CORE_VERSION', '1.4.0' );
define( 'CP_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CP_CORE_URL', plugin_dir_url( __FILE__ ) );

require_once CP_CORE_DIR . 'includes/settings.php';
require_once CP_CORE_DIR . 'includes/shared.php';

register_activation_hook( __FILE__, 'cp_core_on_activate' );

/**
 * Load plugin translations.
 */
function cp_core_load_textdomain(): void {
	load_plugin_textdomain( 'commerce-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'cp_core_load_textdomain', 5 );

/**
 * Bootstrap Commerce Core modules cleanly based on persisted settings.
 *
 * Runs on `plugins_loaded` so in-place file upgrades, fresh installs, and
 * reactivations all execute idempotent migration before loading enabled modules.
 * Disabled modules do NOT load their PHP, Hooks, REST routes, or frontend assets.
 */
function cp_core_bootstrap_modules(): void {
	cp_core_maybe_migrate( false );

	if ( cp_core_is_module_enabled( 'wishlist' ) ) {
		require_once CP_CORE_DIR . 'includes/wishlist.php';
	}

	if ( cp_core_is_module_enabled( 'compare' ) ) {
		require_once CP_CORE_DIR . 'includes/compare.php';
	}

	if ( cp_core_is_module_enabled( 'shipping' ) ) {
		require_once CP_CORE_DIR . 'includes/shipping.php';
	}

	require_once CP_CORE_DIR . 'includes/demo-importer.php';

	cp_core_register_disabled_shortcode_fallbacks();
}
add_action( 'plugins_loaded', 'cp_core_bootstrap_modules', 5 );
