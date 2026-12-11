<?php
/**
 * Commerce Core — Wishlist Module (P2-05)
 *
 * Provides logged-in user meta persistence + guest browser persistence,
 * REST API endpoint `/wp-json/commerce-core/v1/wishlist`, single-product
 * wishlist toggle button, and `[cp_wishlist]` shortcode.
 *
 * @package CommerceCore
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_CORE_WISHLIST_META', '_cp_core_wishlist_ids' );

/**
 * Get current user's saved wishlist product IDs (returns empty array for guests).
 *
 * @return int[]
 */
function cp_core_get_user_wishlist_ids(): array {
	if ( ! is_user_logged_in() ) {
		return array();
	}
	$raw = get_user_meta( get_current_user_id(), CP_CORE_WISHLIST_META, true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	return array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
}

/**
 * Format lightweight product summary payload for REST responses.
 *
 * @param int[] $ids Product IDs.
 * @return array<int, array<string, mixed>>
 */
function cp_core_format_product_summaries( array $ids ): array {
	if ( ! cp_core_is_woocommerce_active() ) {
		return array();
	}

	$items = array();
	foreach ( array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 24 ) as $pid ) {
		$product = wc_get_product( $pid );
		if ( ! ( $product instanceof WC_Product ) || 'publish' !== $product->get_status() ) {
			continue;
		}
		$image_id  = $product->get_image_id();
		$image_url = $image_id ? wp_get_attachment_image_url( $image_id, 'woocommerce_thumbnail' ) : wc_placeholder_img_src();

		$attrs = array();
		foreach ( $product->get_attributes() as $attr_key => $attr_obj ) {
			$label = wc_attribute_label( $attr_key, $product );
			$val   = $product->get_attribute( $attr_key );
			if ( is_string( $val ) && '' !== trim( $val ) ) {
				$attrs[ $label ] = $val;
			}
		}

		$items[] = array(
			'id'         => $product->get_id(),
			'name'       => $product->get_name(),
			'permalink'  => $product->get_permalink(),
			'image'      => $image_url ? $image_url : '',
			'price_html' => wp_kses_post( $product->get_price_html() ),
			'sku'        => $product->get_sku(),
			'in_stock'   => $product->is_in_stock(),
			'rating'     => (float) $product->get_average_rating(),
			'type'       => $product->get_type(),
			'attributes' => $attrs,
		);
	}

	return $items;
}

/**
 * Register Wishlist REST routes.
 */
function cp_core_register_wishlist_rest_routes(): void {
	if ( ! cp_core_is_woocommerce_active() ) {
		return;
	}

	register_rest_route(
		'commerce-core/v1',
		'/wishlist',
		array(
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => '__return_true',
				'callback'            => function ( WP_REST_Request $request ) {
					$param_ids = $request->get_param( 'ids' );
					if ( is_string( $param_ids ) && '' !== trim( $param_ids ) ) {
						$ids = array_map( 'absint', explode( ',', $param_ids ) );
					} elseif ( is_array( $param_ids ) ) {
						$ids = array_map( 'absint', $param_ids );
					} else {
						$ids = cp_core_get_user_wishlist_ids();
					}

					return rest_ensure_response(
						array(
							'ids'   => array_values( array_unique( array_filter( $ids ) ) ),
							'items' => cp_core_format_product_summaries( $ids ),
						)
					);
				},
			),
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'permission_callback' => function () {
					return is_user_logged_in();
				},
				'callback'            => function ( WP_REST_Request $request ) {
					$product_id = absint( $request->get_param( 'product_id' ) );
					if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) ) {
						return new WP_Error( 'invalid_product', 'Invalid product ID.', array( 'status' => 400 ) );
					}

					$ids = cp_core_get_user_wishlist_ids();
					if ( in_array( $product_id, $ids, true ) ) {
						$ids   = array_values( array_diff( $ids, array( $product_id ) ) );
						$saved = false;
					} else {
						$ids[] = $product_id;
						$saved = true;
					}

					update_user_meta( get_current_user_id(), CP_CORE_WISHLIST_META, $ids );

					return rest_ensure_response(
						array(
							'saved' => $saved,
							'ids'   => $ids,
						)
					);
				},
			),
		)
	);
}
add_action( 'rest_api_init', 'cp_core_register_wishlist_rest_routes' );

/**
 * Render Wishlist + Compare action bar right below the single-product add-to-cart form.
 */
function cp_core_render_single_product_actions(): void {
	if ( ! cp_core_is_woocommerce_active() ) {
		return;
	}
	global $product;
	if ( ! ( $product instanceof WC_Product ) ) {
		return;
	}

	$pid   = $product->get_id();
	$saved = in_array( $pid, cp_core_get_user_wishlist_ids(), true );
	?>
	<div class="cp-core-product-actions" data-product-id="<?php echo esc_attr( (string) $pid ); ?>">
		<button type="button" class="cp-core-btn cp-core-wishlist-toggle <?php echo $saved ? 'is-active' : ''; ?>" data-product-id="<?php echo esc_attr( (string) $pid ); ?>" aria-pressed="<?php echo $saved ? 'true' : 'false'; ?>">
			<span class="cp-core-icon" aria-hidden="true">&#9825;</span>
			<span class="cp-core-label"><?php echo esc_html( $saved ? __( 'Saved', 'commerce-core' ) : __( 'Add to Wishlist', 'commerce-core' ) ); ?></span>
		</button>
		<button type="button" class="cp-core-btn cp-core-compare-toggle" data-product-id="<?php echo esc_attr( (string) $pid ); ?>" aria-pressed="false">
			<span class="cp-core-icon" aria-hidden="true">&#8644;</span>
			<span class="cp-core-label"><?php echo esc_html__( 'Compare', 'commerce-core' ); ?></span>
		</button>
	</div>
	<?php
}
add_action( 'woocommerce_after_add_to_cart_form', 'cp_core_render_single_product_actions', 25 );

/**
 * Shortcode [cp_wishlist]: renders interactive wishlist grid hydrated via REST API.
 */
function cp_core_wishlist_shortcode(): string {
	if ( ! cp_core_is_woocommerce_active() ) {
		return '';
	}

	ob_start();
	?>
	<div class="cp-core-wishlist-app" data-cp-wishlist-app="1">
		<p class="cp-core-empty-message"><?php echo esc_html__( 'Your wishlist is empty.', 'commerce-core' ); ?></p>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'cp_wishlist', 'cp_core_wishlist_shortcode' );
