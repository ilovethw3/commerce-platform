<?php
/**
 * Commerce Base — Helper Functions
 *
 * Pure utility functions with zero hard dependencies on optional plugins.
 *
 * @package CommerceBase
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Determine whether WooCommerce is active and available.
 *
 * @return bool
 */
function cp_base_is_woocommerce_active(): bool {
	$active = class_exists( 'WooCommerce' );

	/**
	 * Filter whether WooCommerce integrations should be enabled.
	 *
	 * @param bool $active True when WooCommerce is active.
	 */
	return (bool) apply_filters( 'cp_base_is_woocommerce_active', $active );
}

/**
 * Resolve an asset version using file modification time when available.
 *
 * Always resolves parent theme files via CP_BASE_DIR (get_template_directory()).
 *
 * @param string $relative_path Path relative to parent theme root.
 * @return string
 */
function cp_base_asset_version( string $relative_path ): string {
	$file_path = CP_BASE_DIR . '/' . ltrim( $relative_path, '/' );
	if ( file_exists( $file_path ) ) {
		return (string) filemtime( $file_path );
	}

	return CP_BASE_VERSION;
}

/**
 * Return the current list of required semantic color slugs from theme contract.
 *
 * @return string[]
 */
function cp_base_semantic_color_slugs(): array {
	return array(
		'base',
		'surface',
		'surface-alt',
		'contrast',
		'muted',
		'accent',
		'accent-hover',
		'border',
		'badge-sale',
	);
}
