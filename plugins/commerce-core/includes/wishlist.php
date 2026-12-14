<?php
/**
 * Commerce Core — Wishlist Module (Isolated)
 *
 * Loaded ONLY when `cp_core_is_module_enabled( 'wishlist' )` is true.
 * Self-contained: manages its own REST API, frontend JS/CSS, header/footer/account
 * entries, single-product button, `[cp_wishlist]` shortcode, and dictionary phrases.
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
 * Enqueue Wishlist-only frontend CSS and JS when WooCommerce is active.
 */
function cp_core_wishlist_enqueue_assets(): void {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return;
	}

	wp_enqueue_style(
		'cp-core-wishlist',
		CP_CORE_URL . 'assets/css/wishlist.css',
		array(),
		CP_CORE_VERSION
	);

	wp_enqueue_script(
		'cp-core-wishlist',
		CP_CORE_URL . 'assets/js/wishlist.js',
		array(),
		CP_CORE_VERSION,
		true
	);

	$active_lang = (string) apply_filters( 'cozy_ml_current_lang', '' );

	wp_localize_script(
		'cp-core-wishlist',
		'cpCoreWishlistConfig',
		array(
			'restUrl'     => esc_url_raw( rest_url( 'commerce-core/v1' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'lang'        => sanitize_key( $active_lang ),
			'isLoggedIn'  => is_user_logged_in(),
			'wishlistIds' => cp_core_get_user_wishlist_ids(),
			'wishlistUrl' => cp_core_get_module_page_url( 'wishlist' ),
			'i18n'        => array(
				'wishlistAdd'   => __( 'Add to Wishlist', 'commerce-core' ),
				'wishlistSaved' => __( 'Saved', 'commerce-core' ),
				'wishlistEmpty' => __( 'Your wishlist is empty.', 'commerce-core' ),
				'remove'        => __( 'Remove', 'commerce-core' ),
				'viewProduct'   => __( 'View Product', 'commerce-core' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'cp_core_wishlist_enqueue_assets', 35 );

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
 * Contribute the Wishlist toggle button to the shared single-product action bar.
 *
 * @param string[]   $buttons Existing action buttons.
 * @param WC_Product $product Current WooCommerce product.
 * @return string[]
 */
function cp_core_wishlist_product_action_button( array $buttons, WC_Product $product ): array {
	$pid   = $product->get_id();
	$saved = in_array( $pid, cp_core_get_user_wishlist_ids(), true );

	$buttons[] = sprintf(
		'<button type="button" class="cp-core-btn cp-core-wishlist-toggle %1$s" data-product-id="%2$s" aria-pressed="%3$s">'
		. '<span class="cp-core-icon" aria-hidden="true">&#9825;</span>'
		. '<span class="cp-core-label">%4$s</span>'
		. '</button>',
		$saved ? 'is-active' : '',
		esc_attr( (string) $pid ),
		$saved ? 'true' : 'false',
		esc_html( $saved ? __( 'Saved', 'commerce-core' ) : __( 'Add to Wishlist', 'commerce-core' ) )
	);

	return $buttons;
}
add_filter( 'cp_core_single_product_action_buttons', 'cp_core_wishlist_product_action_button', 10, 2 );

/**
 * Inject compact Wishlist icon entry next to WooCommerce Mini-Cart in the header.
 * Automatically hidden when no published Wishlist page ID is bound.
 *
 * @param string $block_content Mini-Cart block HTML.
 * @return string
 */
function cp_core_wishlist_inject_header_entry( string $block_content ): string {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return $block_content;
	}
	$wishlist_url = cp_core_get_module_page_url( 'wishlist' );
	if ( '' === $wishlist_url ) {
		return $block_content;
	}

	$wishlist_label = __( 'Wishlist', 'commerce-core' );
	$count          = count( cp_core_get_user_wishlist_ids() );
	$badge_attr     = $count > 0 ? '' : ' hidden';

	$icon_html = sprintf(
		'<a class="cp-core-header-wishlist" href="%1$s" aria-label="%2$s" title="%2$s">'
		. '<svg class="cp-core-header-wishlist__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
		. '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>'
		. '</svg>'
		. '<span class="cp-core-header-wishlist__badge"%3$s>%4$d</span>'
		. '</a>',
		esc_url( $wishlist_url ),
		esc_attr( $wishlist_label ),
		$badge_attr,
		$count
	);

	return $icon_html . $block_content;
}
add_filter( 'render_block_woocommerce/mini-cart', 'cp_core_wishlist_inject_header_entry', 15 );

/**
 * Contribute Wishlist footer utility link when a published Wishlist page is bound.
 *
 * @param array<int, array{url: string, label: string}> $links Existing footer utility links.
 * @return array<int, array{url: string, label: string}>
 */
function cp_core_wishlist_footer_link( array $links ): array {
	$url = cp_core_get_module_page_url( 'wishlist' );
	if ( '' !== $url ) {
		$links[] = array(
			'url'   => $url,
			'label' => __( 'My Wishlist', 'commerce-core' ),
		);
	}
	return $links;
}
add_filter( 'cp_core_footer_utility_links', 'cp_core_wishlist_footer_link', 10 );

/**
 * Add Wishlist link to WooCommerce My Account menu when a published Wishlist page is bound.
 *
 * @param array<string, string> $items Account menu items.
 * @return array<string, string>
 */
function cp_core_wishlist_add_account_item( array $items ): array {
	if ( '' === cp_core_get_module_page_url( 'wishlist' ) ) {
		return $items;
	}
	$new_items = array();
	$inserted  = false;
	foreach ( $items as $key => $label ) {
		if ( 'customer-logout' === $key ) {
			$new_items['cp-wishlist'] = __( 'My Wishlist', 'commerce-core' );
			$inserted                 = true;
		}
		$new_items[ $key ] = $label;
	}
	if ( ! $inserted ) {
		$new_items['cp-wishlist'] = __( 'My Wishlist', 'commerce-core' );
	}
	return $new_items;
}
add_filter( 'woocommerce_account_menu_items', 'cp_core_wishlist_add_account_item', 20 );

/**
 * Route the My Account Wishlist menu item to the bound Wishlist page permalink.
 *
 * @param string $url      Endpoint URL.
 * @param string $endpoint Endpoint slug.
 * @return string
 */
function cp_core_wishlist_account_url( string $url, string $endpoint ): string {
	if ( 'cp-wishlist' === $endpoint ) {
		$bound_url = cp_core_get_module_page_url( 'wishlist' );
		if ( '' !== $bound_url ) {
			return $bound_url;
		}
	}
	return $url;
}
add_filter( 'woocommerce_get_endpoint_url', 'cp_core_wishlist_account_url', 10, 2 );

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

/**
 * Register Wishlist-specific storefront phrases via public Cozy dictionary filter.
 *
 * @param array<string, string> $phrases Existing phrases.
 * @param string                $lang    Active language ('es' or 'zh').
 * @return array<string, string>
 */
function cp_core_wishlist_register_phrases( array $phrases, string $lang ): array {
	$catalog = array(
		'es' => array(
			'Wishlist'                => 'Favoritos',
			'Add to Wishlist'         => 'Añadir a Favoritos',
			'Saved'                   => 'Guardado',
			'My Wishlist'             => 'Mis Favoritos',
			'Your wishlist is empty.' => 'Tu lista de favoritos está vacía.',
		),
		'zh' => array(
			'Wishlist'                => '收藏夹',
			'Add to Wishlist'         => '加入收藏',
			'Saved'                   => '已收藏',
			'My Wishlist'             => '我的收藏夹',
			'Your wishlist is empty.' => '您的收藏夹目前为空。',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_core_wishlist_register_phrases', 16, 2 );
