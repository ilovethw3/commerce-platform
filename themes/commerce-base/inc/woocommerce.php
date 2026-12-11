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

/**
 * Return slugs of patterns that require WooCommerce blocks.
 *
 * Child themes can append their own WooCommerce-dependent pattern slugs via
 * the `cp_base_woocommerce_pattern_slugs` filter.
 *
 * @return string[]
 */
function cp_base_woocommerce_pattern_slugs(): array {
	$slugs = array(
		'commerce-base/category-grid',
		'commerce-base/featured-products',
		'commerce-base/new-arrivals',
	);

	/**
	 * Filter pattern slugs that must be hidden when WooCommerce is inactive.
	 *
	 * @param string[] $slugs Pattern slugs.
	 */
	return (array) apply_filters( 'cp_base_woocommerce_pattern_slugs', $slugs );
}

/**
 * Automatically hide WooCommerce-dependent patterns when WooCommerce is inactive.
 */
function cp_base_unregister_woocommerce_patterns(): void {
	if ( cp_base_is_woocommerce_active() ) {
		return;
	}

	$registry = WP_Block_Patterns_Registry::get_instance();
	foreach ( cp_base_woocommerce_pattern_slugs() as $slug ) {
		if ( is_string( $slug ) && $registry->is_registered( $slug ) ) {
			unregister_block_pattern( $slug );
		}
	}
}
add_action( 'init', 'cp_base_unregister_woocommerce_patterns', 20 );
