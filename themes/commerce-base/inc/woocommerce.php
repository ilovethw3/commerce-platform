<?php
/**
 * Commerce Base — Conditional WooCommerce Integration
 *
 * Loads ONLY when WooCommerce is active so the parent theme degrades cleanly
 * into a full WordPress CMS Block Theme when WooCommerce is absent.
 *
 * @package CommerceBase
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register WooCommerce theme support when WooCommerce is active.
 */
function cp_base_woocommerce_setup(): void {
	if ( ! cp_base_is_woocommerce_active() ) {
		return;
	}

	add_theme_support( 'woocommerce' );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );

	/**
	 * Fires after Commerce Base initializes WooCommerce support.
	 */
	do_action( 'cp_base_after_woocommerce_setup' );
}
add_action( 'after_setup_theme', 'cp_base_woocommerce_setup', 15 );

/**
 * Enqueue lightweight WooCommerce semantic token overrides when active.
 */
function cp_base_enqueue_woocommerce_assets(): void {
	if ( ! cp_base_is_woocommerce_active() ) {
		return;
	}

	wp_enqueue_style(
		'cp-base-woocommerce',
		CP_BASE_URI . '/assets/css/woocommerce.css',
		array( 'cp-base-styles' ),
		cp_base_asset_version( 'assets/css/woocommerce.css' )
	);
}
add_action( 'wp_enqueue_scripts', 'cp_base_enqueue_woocommerce_assets', 25 );
