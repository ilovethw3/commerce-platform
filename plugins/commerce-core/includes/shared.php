<?php
/**
 * Commerce Core — Shared Cross-Module Layer
 *
 * Provides shared WooCommerce helpers, product summary formatting,
 * page-ID-based functional page management, decoupled UI container slots,
 * and lightweight shortcode degradation fallbacks when a sub-module is off.
 *
 * @package CommerceCore
 * @since   1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Determine whether WooCommerce is active.
 */
function cp_core_is_woocommerce_active(): bool {
	return class_exists( 'WooCommerce' );
}

/**
 * Format lightweight product summary payload for REST responses.
 * Shared by Wishlist and Compare modules without cross-module coupling.
 *
 * @param int[] $ids   Product IDs.
 * @param int   $limit Maximum items to format (default 50; 0 = unlimited).
 * @return array<int, array<string, mixed>>
 */
function cp_core_format_product_summaries( array $ids, int $limit = 50 ): array {
	if ( ! cp_core_is_woocommerce_active() ) {
		return array();
	}

	$clean_ids = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
	if ( $limit > 0 ) {
		$clean_ids = array_slice( $clean_ids, 0, $limit );
	}

	$items = array();
	foreach ( $clean_ids as $pid ) {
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
 * Return functional page specification for a supported page-backed module.
 *
 * @param string $module Module key ('wishlist' or 'compare').
 * @return array<string, string>|null
 */
function cp_core_get_module_page_spec( string $module ): ?array {
	$specs = array(
		'wishlist' => array(
			'title'        => __( 'My Wishlist', 'commerce-core' ),
			'default_slug' => 'wishlist',
			'shortcode'    => 'cp_wishlist',
		),
		'compare'  => array(
			'title'        => __( 'Compare Products', 'commerce-core' ),
			'default_slug' => 'compare',
			'shortcode'    => 'cp_compare',
		),
	);

	return $specs[ $module ] ?? null;
}

/**
 * Return the bound functional page ID ONLY if the post exists, is a page, and is published.
 * Returns 0 when unbound, trashed, draft, or deleted.
 *
 * @param string $module Module key ('wishlist' or 'compare').
 * @return int
 */
function cp_core_get_module_page_id( string $module ): int {
	$settings = cp_core_get_settings();
	$page_id  = isset( $settings['pages'][ $module ] ) ? absint( $settings['pages'][ $module ] ) : 0;
	if ( $page_id <= 0 ) {
		return 0;
	}

	$post = get_post( $page_id );
	if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type || 'publish' !== $post->post_status ) {
		return 0;
	}

	return (int) $post->ID;
}

/**
 * Resolve the permalink of a module's bound functional page via Page ID.
 * Returns empty string when unbound or deleted — NEVER fabricates hardcoded slug URLs.
 *
 * @param string $module Module key ('wishlist' or 'compare').
 * @return string
 */
function cp_core_get_module_page_url( string $module ): string {
	$page_id = cp_core_get_module_page_id( $module );
	if ( $page_id <= 0 ) {
		return '';
	}
	$url = get_permalink( $page_id );
	return is_string( $url ) ? $url : '';
}

/**
 * Bind (or unbind with 0) a functional page ID for a module without modifying page content.
 *
 * @param string $module  Module key ('wishlist' or 'compare').
 * @param int    $page_id Target page ID (0 to unbind).
 * @return bool
 */
function cp_core_bind_module_page( string $module, int $page_id ): bool {
	if ( null === cp_core_get_module_page_spec( $module ) ) {
		return false;
	}
	if ( $page_id > 0 ) {
		$post = get_post( $page_id );
		if ( ! ( $post instanceof WP_Post ) || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
			return false;
		}
	}

	$settings                     = cp_core_get_settings();
	$settings['pages'][ $module ] = max( 0, $page_id );
	return cp_core_update_settings( $settings );
}

/**
 * Unified functional page provisioning & binding API (used by Settings UI & Demo Importer).
 *
 * Guarantees:
 *  - Reuses existing valid bound page without modifying it.
 *  - Never overwrites an existing unrelated user page (even if default slug is occupied).
 *  - Reuses an existing published page containing the exact shortcode if found.
 *  - Creates a new published page via `wp_insert_post()` when absent and binds its ID.
 *
 * @param string $module  Module key ('wishlist' or 'compare').
 * @param bool   $dry_run Preview mode without writing to DB.
 * @return array<string, mixed>
 */
function cp_core_ensure_module_page( string $module, bool $dry_run = false ): array {
	$spec = cp_core_get_module_page_spec( $module );
	if ( null === $spec ) {
		return array(
			'ok'      => false,
			'action'  => 'error',
			'page_id' => 0,
			'message' => sprintf( 'Unsupported functional page module: %s', $module ),
		);
	}

	// 1. Reuse already-bound published page.
	$bound_id = cp_core_get_module_page_id( $module );
	if ( $bound_id > 0 ) {
		return array(
			'ok'      => true,
			'action'  => 'existing',
			'page_id' => $bound_id,
			'url'     => cp_core_get_module_page_url( $module ),
			'message' => sprintf( 'Kept bound %s page (ID %d)', $module, $bound_id ),
		);
	}

	// 2. Reuse an existing published page that explicitly contains the module shortcode.
	$existing_sc_id = cp_core_find_legacy_shortcode_page_id( $spec['shortcode'] );
	if ( $existing_sc_id > 0 ) {
		if ( $dry_run ) {
			return array(
				'ok'      => true,
				'action'  => 'dry-run-bind',
				'page_id' => $existing_sc_id,
				'url'     => (string) get_permalink( $existing_sc_id ),
				'message' => sprintf( '[dry-run] Would bind existing %s shortcode page (ID %d)', $module, $existing_sc_id ),
			);
		}
		cp_core_bind_module_page( $module, $existing_sc_id );
		return array(
			'ok'      => true,
			'action'  => 'bound',
			'page_id' => $existing_sc_id,
			'url'     => cp_core_get_module_page_url( $module ),
			'message' => sprintf( 'Bound existing %s page (ID %d)', $module, $existing_sc_id ),
		);
	}

	// 3. Create a brand-new functional page (WordPress auto-suffixes slug if taken, never overwriting user pages).
	if ( $dry_run ) {
		return array(
			'ok'      => true,
			'action'  => 'dry-run-create',
			'page_id' => 0,
			'url'     => '',
			'message' => sprintf( '[dry-run] Would create and bind %s page (%s)', $module, $spec['title'] ),
		);
	}

	$page_id = wp_insert_post(
		array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => $spec['default_slug'],
			'post_title'   => $spec['title'],
			'post_content' => sprintf( "<!-- wp:shortcode -->\n[%s]\n<!-- /wp:shortcode -->", $spec['shortcode'] ),
		),
		true
	);

	if ( is_wp_error( $page_id ) ) {
		return array(
			'ok'      => false,
			'action'  => 'error',
			'page_id' => 0,
			'message' => sprintf( 'Error creating %s page: %s', $module, $page_id->get_error_message() ),
		);
	}

	$page_id = (int) $page_id;
	cp_core_bind_module_page( $module, $page_id );

	return array(
		'ok'      => true,
		'action'  => 'created',
		'page_id' => $page_id,
		'url'     => cp_core_get_module_page_url( $module ),
		'message' => sprintf( 'Created and bound %s page (ID %d)', $module, $page_id ),
	);
}

/**
 * Shared single-product action bar container.
 * Enabled modules contribute their own button HTML via `cp_core_single_product_action_buttons`.
 * Outputs nothing when no enabled module contributes a button.
 */
function cp_core_render_single_product_actions_container(): void {
	if ( ! cp_core_is_woocommerce_active() ) {
		return;
	}
	global $product;
	if ( ! ( $product instanceof WC_Product ) ) {
		return;
	}

	/**
	 * Collect independent single-product action buttons from enabled Commerce Core modules.
	 *
	 * @param string[]   $buttons Rendered button HTML strings.
	 * @param WC_Product $product Current WooCommerce product.
	 */
	$buttons = (array) apply_filters( 'cp_core_single_product_action_buttons', array(), $product );
	$buttons = array_values( array_filter( $buttons, 'is_string' ) );
	if ( empty( $buttons ) ) {
		return;
	}

	printf(
		'<div class="cp-core-product-actions" data-product-id="%s">%s</div>',
		esc_attr( (string) $product->get_id() ),
		implode( '', $buttons ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by each module.
	);
}
add_action( 'woocommerce_after_add_to_cart_form', 'cp_core_render_single_product_actions_container', 25 );

/**
 * Shared footer utility links container.
 * Enabled modules contribute link definitions via `cp_core_footer_utility_links`.
 * Outputs nothing when no enabled module provides a valid bound page link.
 *
 * @param string               $block_content Rendered template-part HTML.
 * @param array<string, mixed> $block         Parsed block array.
 * @return string
 */
function cp_core_render_footer_utility_links_container( string $block_content, array $block ): string {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return $block_content;
	}
	$slug = isset( $block['attrs']['slug'] ) ? (string) $block['attrs']['slug'] : '';
	if ( 'footer' !== $slug || false === strpos( $block_content, 'cp-site-footer__bottom' ) ) {
		return $block_content;
	}

	/**
	 * Collect footer utility links from enabled Commerce Core modules.
	 *
	 * @param array<int, array{url: string, label: string}> $links Link items.
	 */
	$links = (array) apply_filters( 'cp_core_footer_utility_links', array() );
	$items = array();
	foreach ( $links as $link ) {
		if ( ! is_array( $link ) || empty( $link['url'] ) || empty( $link['label'] ) ) {
			continue;
		}
		$items[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( (string) $link['url'] ),
			esc_html( (string) $link['label'] )
		);
	}
	if ( empty( $items ) ) {
		return $block_content;
	}

	$nav_html = sprintf(
		'<nav class="cp-core-footer-links" aria-label="%s">%s</nav>',
		esc_attr__( 'Customer Utilities', 'commerce-core' ),
		implode( '', $items )
	);

	return (string) preg_replace( '/(<div[^>]*class="[^"]*cp-site-footer__bottom[^"]*"[^>]*>)/', '$1' . $nav_html, $block_content, 1 );
}
add_filter( 'render_block_core/template-part', 'cp_core_render_footer_utility_links_container', 25, 2 );

/**
 * Register lightweight empty-output shortcode fallbacks ONLY for disabled sub-modules,
 * preventing raw `[cp_wishlist]` / `[cp_compare]` text from leaking onto pages when
 * Commerce Core is active but a specific sub-module is turned off.
 */
function cp_core_register_disabled_shortcode_fallbacks(): void {
	if ( ! cp_core_is_module_enabled( 'wishlist' ) && ! shortcode_exists( 'cp_wishlist' ) ) {
		add_shortcode( 'cp_wishlist', '__return_empty_string' );
	}
	if ( ! cp_core_is_module_enabled( 'compare' ) && ! shortcode_exists( 'cp_compare' ) ) {
		add_shortcode( 'cp_compare', '__return_empty_string' );
	}
}

/**
 * Register shared cross-module UI phrases via public Cozy dictionary filter.
 *
 * @param array<string, string> $phrases Existing phrases.
 * @param string                $lang    Active language ('es' or 'zh').
 * @return array<string, string>
 */
function cp_core_register_shared_multilang_phrases( array $phrases, string $lang ): array {
	$catalog = array(
		'es' => array(
			'Customer Utilities' => 'Accesos Rápidos',
			'Product'            => 'Producto',
			'Price'              => 'Precio',
			'SKU'                => 'SKU',
			'Availability'       => 'Disponibilidad',
			'In Stock'           => 'En Stock',
			'Out of Stock'       => 'Agotado',
			'Rating'             => 'Valoración',
			'Action'             => 'Acción',
			'Remove'             => 'Quitar',
			'View Product'       => 'Ver Producto',
		),
		'zh' => array(
			'Customer Utilities' => '快捷入口',
			'Product'            => '商品',
			'Price'              => '价格',
			'SKU'                => '货号 (SKU)',
			'Availability'       => '库存状态',
			'In Stock'           => '有货',
			'Out of Stock'       => '暂时缺货',
			'Rating'             => '评分',
			'Action'             => '操作',
			'Remove'             => '移除',
			'View Product'       => '查看商品',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_core_register_shared_multilang_phrases', 15, 2 );
