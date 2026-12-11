<?php
/**
 * Commerce Base — Frontend Asset Enqueue
 *
 * Always loads parent assets via CP_BASE_URI (get_template_directory_uri()).
 *
 * @package CommerceBase
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue base stylesheet for the storefront.
 */
function cp_base_enqueue_assets(): void {
	wp_enqueue_style(
		'cp-base-styles',
		CP_BASE_URI . '/assets/css/base.css',
		array(),
		cp_base_asset_version( 'assets/css/base.css' )
	);

	/**
	 * Fires after Commerce Base core frontend styles have been enqueued.
	 */
	do_action( 'cp_base_after_enqueue_assets' );
}
add_action( 'wp_enqueue_scripts', 'cp_base_enqueue_assets', 20 );
