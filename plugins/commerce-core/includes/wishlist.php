<?php
/**
 * Commerce Core — Wishlist Module (Isolated)
 *
 * Loaded ONLY when `cp_core_is_module_enabled( 'wishlist' )` is true.
 * Self-contained:
 *  - Cache-safe HTML (never prints user private wishlist IDs into localized JS or SSR buttons/badges)
 *  - Strict guest (`cp_core_wishlist_guest_v2`) vs authenticated isolation (never silently degrades on 401/403)
 *  - Idempotent REST write API: `PUT /wishlist/{id}` (add) and `DELETE /wishlist/{id}` (remove)
 *  - Paginated `GET /wishlist` (`page`, `per_page` default 24 / max 50) filtering invisible/deleted
 *    products without mutating historical user meta records
 *
 * @package CommerceCore
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_CORE_WISHLIST_META', '_cp_core_wishlist_ids' );
define( 'CP_CORE_WISHLIST_DEFAULT_PER_PAGE', 24 );
define( 'CP_CORE_WISHLIST_MAX_PER_PAGE', 50 );

/**
 * Get a user's raw saved wishlist product IDs from User Meta (fresh read when `$fresh` is true).
 * Never mutates stored historical IDs on read.
 *
 * @param int  $user_id User ID (defaults to current logged-in user).
 * @param bool $fresh   Bypass user-meta object cache for write safety.
 * @return int[]
 */
function cp_core_get_user_wishlist_ids( int $user_id = 0, bool $fresh = false ): array {
	if ( $user_id <= 0 ) {
		if ( ! is_user_logged_in() ) {
			return array();
		}
		$user_id = get_current_user_id();
	}
	if ( $fresh ) {
		wp_cache_delete( $user_id, 'user_meta' );
	}
	$raw = get_user_meta( $user_id, CP_CORE_WISHLIST_META, true );
	if ( ! is_array( $raw ) ) {
		return array();
	}
	return array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
}

/**
 * Filter an ordered list of product IDs down to currently publicly viewable published products
 * without modifying the caller's persisted storage.
 *
 * @param int[] $raw_ids Candidate product IDs.
 * @return int[]
 */
function cp_core_wishlist_filter_visible_ids( array $raw_ids ): array {
	if ( ! cp_core_is_woocommerce_active() ) {
		return array();
	}

	$visible = array();
	$seen    = array();
	foreach ( $raw_ids as $raw_id ) {
		$pid = absint( $raw_id );
		if ( $pid <= 0 || isset( $seen[ $pid ] ) ) {
			continue;
		}
		$seen[ $pid ] = true;
		$product      = wc_get_product( $pid );
		if ( ! ( $product instanceof WC_Product ) ) {
			continue;
		}
		if ( 'publish' !== $product->get_status() ) {
			continue;
		}
		$post = get_post( $pid );
		if ( ! ( $post instanceof WP_Post ) || '' !== (string) $post->post_password ) {
			continue;
		}
		$visible[] = $pid;
	}

	return $visible;
}

/**
 * Build a deterministic paginated Wishlist response payload from an ordered raw ID list.
 *
 * Filters unpublished/private/deleted products first (leaving user meta untouched),
 * then computes stable pagination metadata and formats only the active page slice.
 *
 * @param int[] $raw_ids  Ordered candidate product IDs.
 * @param int   $page     Requested 1-based page number.
 * @param int   $per_page Requested page size (clamped 1..50, default 24).
 * @return array<string, mixed>
 */
function cp_core_wishlist_build_paginated_payload( array $raw_ids, int $page = 1, int $per_page = CP_CORE_WISHLIST_DEFAULT_PER_PAGE ): array {
	$per_page    = max( 1, min( CP_CORE_WISHLIST_MAX_PER_PAGE, $per_page ) );
	$page        = max( 1, $page );
	$visible_ids = cp_core_wishlist_filter_visible_ids( $raw_ids );
	$total       = count( $visible_ids );
	$total_pages = $total > 0 ? (int) ceil( $total / $per_page ) : 0;

	$offset   = ( $page - 1 ) * $per_page;
	$page_ids = ( $total > 0 && $offset < $total ) ? array_slice( $visible_ids, $offset, $per_page ) : array();
	$items    = ! empty( $page_ids ) ? cp_core_format_product_summaries( $page_ids, $per_page ) : array();

	return array(
		'page'        => $page,
		'per_page'    => $per_page,
		'total'       => $total,
		'total_pages' => $total_pages,
		'all_ids'     => $visible_ids,
		'ids'         => $page_ids,
		'items'       => $items,
	);
}

/**
 * Idempotently add or remove a single product ID in a user's persisted wishlist meta.
 * Always re-reads fresh User Meta immediately before modifying and verifies persistence.
 *
 * @param int  $user_id    WordPress user ID.
 * @param int  $product_id WooCommerce product ID.
 * @param bool $save       True to add (PUT), false to remove (DELETE).
 * @return array<string, mixed>|WP_Error
 */
function cp_core_wishlist_set_user_item( int $user_id, int $product_id, bool $save ) {
	if ( $user_id <= 0 ) {
		return new WP_Error( 'rest_not_logged_in', __( 'Authentication required.', 'commerce-core' ), array( 'status' => 401 ) );
	}
	if ( $product_id <= 0 ) {
		return new WP_Error( 'invalid_product', __( 'Invalid product ID.', 'commerce-core' ), array( 'status' => 400 ) );
	}

	if ( $save ) {
		$product = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
		$post    = get_post( $product_id );
		if ( ! ( $product instanceof WC_Product ) || 'publish' !== $product->get_status() || ! ( $post instanceof WP_Post ) || '' !== (string) $post->post_password ) {
			return new WP_Error( 'invalid_product', __( 'Product is unavailable.', 'commerce-core' ), array( 'status' => 404 ) );
		}
	}

	$current = cp_core_get_user_wishlist_ids( $user_id, true );
	$updated = $current;

	if ( $save ) {
		if ( ! in_array( $product_id, $updated, true ) ) {
			$updated[] = $product_id;
		}
	} else {
		$updated = array_values( array_diff( $updated, array( $product_id ) ) );
	}

	if ( $updated !== $current ) {
		$res = update_user_meta( $user_id, CP_CORE_WISHLIST_META, $updated );
		if ( false === $res ) {
			// Verify whether DB actually matches expected value before failing.
			$verified = cp_core_get_user_wishlist_ids( $user_id, true );
			if ( $verified !== $updated ) {
				return new WP_Error( 'wishlist_save_failed', __( 'Could not update your wishlist. Please try again.', 'commerce-core' ), array( 'status' => 500 ) );
			}
		} else {
			$verified = cp_core_get_user_wishlist_ids( $user_id, true );
			if ( $verified !== $updated ) {
				return new WP_Error( 'wishlist_save_failed', __( 'Wishlist persistence check failed. Please try again.', 'commerce-core' ), array( 'status' => 500 ) );
			}
		}
	}

	$visible = cp_core_wishlist_filter_visible_ids( $updated );

	return array(
		'ok'         => true,
		'saved'      => $save,
		'product_id' => $product_id,
		'total'      => count( $visible ),
		'all_ids'    => $visible,
	);
}

/**
 * Enqueue Wishlist-only frontend CSS and JS when WooCommerce is active.
 *
 * Cache-safe: NEVER serializes private user wishlist IDs into HTML.
 * Logged-in browsers dynamically hydrate via authenticated GET /wishlist?mine=1.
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
	$logged_in   = is_user_logged_in();

	wp_localize_script(
		'cp-core-wishlist',
		'cpCoreWishlistConfig',
		array(
			'restUrl'     => esc_url_raw( rest_url( 'commerce-core/v1' ) ),
			'nonce'       => $logged_in ? wp_create_nonce( 'wp_rest' ) : '',
			'lang'        => sanitize_key( $active_lang ),
			'isLoggedIn'  => $logged_in,
			'wishlistUrl' => cp_core_get_module_page_url( 'wishlist' ),
			'perPage'     => CP_CORE_WISHLIST_DEFAULT_PER_PAGE,
			'maxPerPage'  => CP_CORE_WISHLIST_MAX_PER_PAGE,
			'i18n'        => array(
				'wishlistAdd'    => __( 'Add to Wishlist', 'commerce-core' ),
				'wishlistSaved'  => __( 'Saved', 'commerce-core' ),
				'wishlistEmpty'  => __( 'Your wishlist is empty.', 'commerce-core' ),
				'remove'         => __( 'Remove', 'commerce-core' ),
				'removing'       => __( 'Removing...', 'commerce-core' ),
				'viewProduct'    => __( 'View Product', 'commerce-core' ),
				'prevPage'       => __( 'Previous', 'commerce-core' ),
				'nextPage'       => __( 'Next', 'commerce-core' ),
				'pageOf'         => __( 'Page %1$d of %2$d', 'commerce-core' ),
				'authError'      => __( 'Your session has expired. Please refresh or sign in again to manage your wishlist.', 'commerce-core' ),
				'requestError'   => __( 'Unable to update your wishlist right now. Please try again.', 'commerce-core' ),
				'loading'        => __( 'Loading wishlist...', 'commerce-core' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'cp_core_wishlist_enqueue_assets', 35 );

/**
 * Register Wishlist REST routes:
 *  - GET    /commerce-core/v1/wishlist         (paginated read; supports ?mine=1 for logged-in users or ?ids=... for guests)
 *  - PUT    /commerce-core/v1/wishlist/{id}    (idempotent add for logged-in users)
 *  - DELETE /commerce-core/v1/wishlist/{id}    (idempotent remove for logged-in users)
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
				'args'                => array(
					'page'     => array(
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'per_page' => array(
						'default'           => CP_CORE_WISHLIST_DEFAULT_PER_PAGE,
						'sanitize_callback' => 'absint',
					),
					'mine'     => array(
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
				'callback'            => function ( WP_REST_Request $request ) {
					$page     = max( 1, (int) $request->get_param( 'page' ) );
					$per_page = (int) $request->get_param( 'per_page' );
					if ( $per_page <= 0 ) {
						$per_page = CP_CORE_WISHLIST_DEFAULT_PER_PAGE;
					}
					$mine      = (int) $request->get_param( 'mine' ) === 1;
					$param_ids = $request->get_param( 'ids' );
					$has_ids   = ( is_string( $param_ids ) && '' !== trim( $param_ids ) ) || ( is_array( $param_ids ) && ! empty( $param_ids ) );

					if ( $mine ) {
						if ( ! is_user_logged_in() ) {
							return new WP_Error( 'rest_not_logged_in', __( 'Authentication required.', 'commerce-core' ), array( 'status' => 401 ) );
						}
						$raw_ids = cp_core_get_user_wishlist_ids( get_current_user_id(), true );
					} elseif ( $has_ids ) {
						if ( is_string( $param_ids ) ) {
							$raw_ids = array_map( 'absint', explode( ',', $param_ids ) );
						} else {
							$raw_ids = array_map( 'absint', (array) $param_ids );
						}
					} elseif ( is_user_logged_in() ) {
						$raw_ids = cp_core_get_user_wishlist_ids( get_current_user_id(), true );
					} else {
						$raw_ids = array();
					}

					$payload  = cp_core_wishlist_build_paginated_payload( $raw_ids, $page, $per_page );
					$response = rest_ensure_response( $payload );

					if ( $mine || is_user_logged_in() ) {
						$response->header( 'Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0' );
						$response->header( 'Vary', 'Cookie' );
					}

					return $response;
				},
			),
		)
	);

	register_rest_route(
		'commerce-core/v1',
		'/wishlist/(?P<id>\d+)',
		array(
			array(
				'methods'             => WP_REST_Server::EDITABLE, // PUT / PATCH
				'permission_callback' => function () {
					if ( ! is_user_logged_in() ) {
						return new WP_Error( 'rest_not_logged_in', __( 'Authentication required.', 'commerce-core' ), array( 'status' => 401 ) );
					}
					return true;
				},
				'callback'            => function ( WP_REST_Request $request ) {
					$product_id = absint( $request->get_param( 'id' ) );
					$result     = cp_core_wishlist_set_user_item( get_current_user_id(), $product_id, true );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					$response = rest_ensure_response( $result );
					$response->header( 'Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0' );
					return $response;
				},
			),
			array(
				'methods'             => WP_REST_Server::DELETABLE, // DELETE
				'permission_callback' => function () {
					if ( ! is_user_logged_in() ) {
						return new WP_Error( 'rest_not_logged_in', __( 'Authentication required.', 'commerce-core' ), array( 'status' => 401 ) );
					}
					return true;
				},
				'callback'            => function ( WP_REST_Request $request ) {
					$product_id = absint( $request->get_param( 'id' ) );
					$result     = cp_core_wishlist_set_user_item( get_current_user_id(), $product_id, false );
					if ( is_wp_error( $result ) ) {
						return $result;
					}
					$response = rest_ensure_response( $result );
					$response->header( 'Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0' );
					return $response;
				},
			),
		)
	);
}
add_action( 'rest_api_init', 'cp_core_register_wishlist_rest_routes' );

/**
 * Contribute a cache-safe Wishlist button to the shared single-product action bar.
 * Initial saved state is hydrated dynamically on the client so cached HTML never leaks private user state.
 *
 * @param string[]   $buttons Existing action buttons.
 * @param WC_Product $product Current WooCommerce product.
 * @return string[]
 */
function cp_core_wishlist_product_action_button( array $buttons, WC_Product $product ): array {
	$pid = $product->get_id();

	$buttons[] = sprintf(
		'<button type="button" class="cp-core-btn cp-core-wishlist-toggle" data-product-id="%1$s" aria-pressed="false">'
		. '<span class="cp-core-icon" aria-hidden="true">&#9825;</span>'
		. '<span class="cp-core-label">%2$s</span>'
		. '</button>',
		esc_attr( (string) $pid ),
		esc_html__( 'Add to Wishlist', 'commerce-core' )
	);

	return $buttons;
}
add_filter( 'cp_core_single_product_action_buttons', 'cp_core_wishlist_product_action_button', 10, 2 );

/**
 * Inject cache-safe compact Wishlist icon entry next to WooCommerce Mini-Cart in the header.
 * Badge count is hydrated dynamically on the client so page caches never expose private counts.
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

	$icon_html = sprintf(
		'<a class="cp-core-header-wishlist" href="%1$s" aria-label="%2$s" title="%2$s">'
		. '<svg class="cp-core-header-wishlist__icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
		. '<path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path>'
		. '</svg>'
		. '<span class="cp-core-header-wishlist__badge" hidden>0</span>'
		. '</a>',
		esc_url( $wishlist_url ),
		esc_attr( $wishlist_label )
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
 * Shortcode [cp_wishlist]: renders interactive wishlist grid container hydrated via REST API.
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
			'Wishlist'                                                                      => 'Favoritos',
			'Add to Wishlist'                                                               => 'Añadir a Favoritos',
			'Saved'                                                                         => 'Guardado',
			'My Wishlist'                                                                   => 'Mis Favoritos',
			'Your wishlist is empty.'                                                       => 'Tu lista de favoritos está vacía.',
			'Removing...'                                                                   => 'Quitando...',
			'Previous'                                                                      => 'Anterior',
			'Next'                                                                          => 'Siguiente',
			'Page %1$d of %2$d'                                                             => 'Página %1$d de %2$d',
			'Your session has expired. Please refresh or sign in again to manage your wishlist.' => 'Tu sesión ha expirado. Actualiza la página o inicia sesión nuevamente para gestionar tus favoritos.',
			'Unable to update your wishlist right now. Please try again.'                   => 'No se pudo actualizar tu lista de favoritos en este momento. Inténtalo de nuevo.',
			'Loading wishlist...'                                                           => 'Cargando favoritos...',
		),
		'zh' => array(
			'Wishlist'                                                                      => '收藏夹',
			'Add to Wishlist'                                                               => '加入收藏',
			'Saved'                                                                         => '已收藏',
			'My Wishlist'                                                                   => '我的收藏夹',
			'Your wishlist is empty.'                                                       => '您的收藏夹目前为空。',
			'Removing...'                                                                   => '正在移除...',
			'Previous'                                                                      => '上一页',
			'Next'                                                                          => '下一页',
			'Page %1$d of %2$d'                                                             => '第 %1$d / %2$d 页',
			'Your session has expired. Please refresh or sign in again to manage your wishlist.' => '登录状态已失效，请刷新页面或重新登录后再管理收藏夹。',
			'Unable to update your wishlist right now. Please try again.'                   => '暂时无法更新收藏夹，请稍后重试。',
			'Loading wishlist...'                                                           => '正在加载收藏夹...',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_core_wishlist_register_phrases', 16, 2 );
