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

/**
 * Prioritize eligible Free Shipping rates at the top of available package rates.
 *
 * @param array<string, WC_Shipping_Rate> $rates Available shipping rates.
 * @return array<string, WC_Shipping_Rate>
 */
function cp_base_prioritize_free_shipping_rates( array $rates ): array {
	if ( empty( $rates ) ) {
		return $rates;
	}

	$free  = array();
	$other = array();

	foreach ( $rates as $rate_id => $rate ) {
		if ( is_object( $rate ) && isset( $rate->method_id ) && 'free_shipping' === $rate->method_id ) {
			$free[ $rate_id ] = $rate;
		} else {
			$other[ $rate_id ] = $rate;
		}
	}

	if ( empty( $free ) ) {
		return $rates;
	}

	return $free + $other;
}
add_filter( 'woocommerce_package_rates', 'cp_base_prioritize_free_shipping_rates', 15 );

/**
 * Auto-select Free Shipping by default whenever a package qualifies for it
 * (e.g. cart subtotal meets the store's configured Free Shipping threshold).
 *
 * @param string                          $default Current default rate ID.
 * @param array<string, WC_Shipping_Rate> $rates   Available package rates.
 * @param string                          $chosen  Previously chosen rate ID in session.
 * @return string
 */
function cp_base_prefer_free_shipping_method( string $default, array $rates, string $chosen ): string {
	$free_rate_id = '';
	foreach ( $rates as $rate_id => $rate ) {
		if ( is_object( $rate ) && isset( $rate->method_id ) && 'free_shipping' === $rate->method_id ) {
			$free_rate_id = (string) $rate_id;
			break;
		}
	}

	if ( '' === $free_rate_id ) {
		return $default;
	}

	// If session has no chosen method or was on flat_rate before reaching the free-shipping threshold, prefer Free Shipping.
	if ( '' === $chosen || 0 === strpos( $chosen, 'flat_rate' ) ) {
		return $free_rate_id;
	}

	return $default;
}
add_filter( 'woocommerce_shipping_chosen_method', 'cp_base_prefer_free_shipping_method', 20, 3 );
