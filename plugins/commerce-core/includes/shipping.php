<?php
/**
 * Commerce Core — Shipping Policy Module (Prefer Free Shipping)
 *
 * Isolated business-logic module migrated out of Commerce Base so the parent
 * theme remains a 100% pure presentation layer.
 *
 * Strict policy boundaries:
 *  - NEVER fabricates free shipping eligibility; operates solely on rates
 *    already deemed eligible by WooCommerce shipping zones/rules.
 *  - Respects any valid paid shipping rate explicitly selected by the customer.
 *
 * @package CommerceCore
 * @since   1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_CORE_SHIPPING_EXPLICIT_KEY', 'cp_core_explicit_shipping_methods' );
define( 'CP_CORE_SHIPPING_FREE_SEEN_KEY', 'cp_core_free_shipping_seen' );

/**
 * Prioritize eligible Free Shipping rates at the top of available package rates
 * while preserving the relative order of all remaining rates.
 *
 * @param array<string, WC_Shipping_Rate> $rates Available shipping rates.
 * @return array<string, WC_Shipping_Rate>
 */
function cp_core_shipping_prioritize_free_rates( array $rates ): array {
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
add_filter( 'woocommerce_package_rates', 'cp_core_shipping_prioritize_free_rates', 15 );

/**
 * Record explicit customer shipping rate selection from Store API (Blocks Cart/Checkout).
 *
 * @param int|string $package_id Package index.
 * @param string     $rate_id    Selected rate ID.
 */
function cp_core_shipping_record_store_api_selection( $package_id, $rate_id ): void {
	if ( ! function_exists( 'WC' ) || ! WC()->session ) {
		return;
	}
	$rate_id = is_string( $rate_id ) ? sanitize_text_field( $rate_id ) : '';
	if ( '' === $rate_id ) {
		return;
	}
	$explicit = WC()->session->get( CP_CORE_SHIPPING_EXPLICIT_KEY, array() );
	if ( ! is_array( $explicit ) ) {
		$explicit = array();
	}
	$explicit[ (string) $package_id ] = $rate_id;
	WC()->session->set( CP_CORE_SHIPPING_EXPLICIT_KEY, $explicit );
}
add_action( 'woocommerce_store_api_cart_select_shipping_rate', 'cp_core_shipping_record_store_api_selection', 10, 2 );

/**
 * Record explicit customer shipping rate selection from Classic Cart / Checkout POST updates.
 */
function cp_core_shipping_record_classic_selection(): void {
	if ( ! function_exists( 'WC' ) || ! WC()->session ) {
		return;
	}
	if ( empty( $_POST['shipping_method'] ) || ! is_array( $_POST['shipping_method'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read alongside WC's own verified shipping update hooks.
		return;
	}
	$explicit = WC()->session->get( CP_CORE_SHIPPING_EXPLICIT_KEY, array() );
	if ( ! is_array( $explicit ) ) {
		$explicit = array();
	}
	foreach ( wp_unslash( $_POST['shipping_method'] ) as $pkg_key => $rate_id ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$clean_rate = sanitize_text_field( (string) $rate_id );
		if ( '' !== $clean_rate ) {
			$explicit[ (string) $pkg_key ] = $clean_rate;
		}
	}
	WC()->session->set( CP_CORE_SHIPPING_EXPLICIT_KEY, $explicit );
}
add_action( 'woocommerce_checkout_update_order_review', 'cp_core_shipping_record_classic_selection', 5 );
add_action( 'woocommerce_calculated_shipping', 'cp_core_shipping_record_classic_selection', 5 );

/**
 * Prefer an eligible Free Shipping rate as the default method without overriding
 * a valid paid shipping method explicitly chosen by the customer.
 *
 * @param string                          $default Current default rate ID.
 * @param array<string, WC_Shipping_Rate> $rates   Available package rates.
 * @param string                          $chosen  Previously chosen rate ID in session.
 * @return string
 */
function cp_core_shipping_prefer_free_method( string $default, array $rates, string $chosen ): string {
	$free_rate_id = '';
	foreach ( $rates as $rate_id => $rate ) {
		if ( is_object( $rate ) && isset( $rate->method_id ) && 'free_shipping' === $rate->method_id ) {
			$free_rate_id = (string) $rate_id;
			break;
		}
	}

	$session        = ( function_exists( 'WC' ) && WC()->session ) ? WC()->session : null;
	$had_free_prior = $session ? (bool) $session->get( CP_CORE_SHIPPING_FREE_SEEN_KEY, false ) : false;

	if ( '' === $free_rate_id ) {
		if ( $session ) {
			$session->set( CP_CORE_SHIPPING_FREE_SEEN_KEY, false );
		}
		return $default;
	}

	// Mark that an eligible free_shipping rate is now present in this session.
	if ( $session ) {
		$session->set( CP_CORE_SHIPPING_FREE_SEEN_KEY, true );
	}

	// 1. If no method has been chosen yet, or the previously chosen method is no longer valid, select Free Shipping.
	if ( '' === $chosen || ! isset( $rates[ $chosen ] ) ) {
		return $free_rate_id;
	}

	// 2. If the customer explicitly selected this valid paid rate, always respect their choice.
	$explicit_methods = $session ? $session->get( CP_CORE_SHIPPING_EXPLICIT_KEY, array() ) : array();
	if ( is_array( $explicit_methods ) && in_array( $chosen, $explicit_methods, true ) ) {
		return $default;
	}

	// 3. If Free Shipping just became newly eligible (was not available previously) and the customer
	//    had only been auto-assigned a paid rate before reaching the threshold, upgrade to Free Shipping once.
	if ( $session && ! $had_free_prior ) {
		return $free_rate_id;
	}

	// 4. Otherwise respect the customer's existing valid chosen shipping method.
	return $default;
}
add_filter( 'woocommerce_shipping_chosen_method', 'cp_core_shipping_prefer_free_method', 20, 3 );
