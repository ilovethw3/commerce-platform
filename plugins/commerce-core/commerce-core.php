<?php
/**
 * Plugin Name: Commerce Core
 * Description: First-party cross-theme commerce plugin for the Commerce Platform ecosystem. Provides Wishlist, Product Comparison, and lightweight Demo Importer capabilities across Commerce Base and all industry child themes without coupling business logic to themes.
 * Version: 1.2.0
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Author: Commerce Platform
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: commerce-core
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_CORE_VERSION', '1.2.0' );
define( 'CP_CORE_DIR', plugin_dir_path( __FILE__ ) );
define( 'CP_CORE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Determine whether WooCommerce is active.
 */
function cp_core_is_woocommerce_active(): bool {
	return class_exists( 'WooCommerce' );
}

/**
 * Load plugin translations.
 */
function cp_core_load_textdomain(): void {
	load_plugin_textdomain( 'commerce-core', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
}
add_action( 'init', 'cp_core_load_textdomain', 5 );

require_once CP_CORE_DIR . 'includes/wishlist.php';
require_once CP_CORE_DIR . 'includes/compare.php';
require_once CP_CORE_DIR . 'includes/demo-importer.php';

/**
 * Enqueue lightweight vanilla JS & semantic-token CSS when WooCommerce is active.
 */
function cp_core_enqueue_assets(): void {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return;
	}

	wp_enqueue_style(
		'cp-core-styles',
		CP_CORE_URL . 'assets/css/commerce-core.css',
		array(),
		CP_CORE_VERSION
	);

	wp_enqueue_script(
		'cp-core-script',
		CP_CORE_URL . 'assets/js/commerce-core.js',
		array(),
		CP_CORE_VERSION,
		true
	);

	$compare_page  = get_page_by_path( 'compare' );
	$wishlist_page = get_page_by_path( 'wishlist' );
	$active_lang   = (string) apply_filters( 'cozy_ml_current_lang', '' );

	wp_localize_script(
		'cp-core-script',
		'cpCoreConfig',
		array(
			'restUrl'     => esc_url_raw( rest_url( 'commerce-core/v1' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'lang'        => sanitize_key( $active_lang ),
			'isLoggedIn'  => is_user_logged_in(),
			'wishlistIds' => cp_core_get_user_wishlist_ids(),
			'compareUrl'  => $compare_page ? get_permalink( $compare_page ) : home_url( '/compare/' ),
			'wishlistUrl' => $wishlist_page ? get_permalink( $wishlist_page ) : home_url( '/wishlist/' ),
			'maxCompare'  => 4,
			'i18n'        => array(
				'wishlistAdd'    => __( 'Add to Wishlist', 'commerce-core' ),
				'wishlistSaved'  => __( 'Saved', 'commerce-core' ),
				'wishlistEmpty'  => __( 'Your wishlist is empty.', 'commerce-core' ),
				'compareAdd'     => __( 'Compare', 'commerce-core' ),
				'compareAdded'   => __( 'Comparing', 'commerce-core' ),
				'compareMax'     => __( 'You can compare up to 4 products at a time.', 'commerce-core' ),
				'compareBarText' => __( 'Compare Products', 'commerce-core' ),
				'compareClear'   => __( 'Clear All', 'commerce-core' ),
				'compareView'    => __( 'View Comparison', 'commerce-core' ),
				'compareEmpty'   => __( 'Select products to compare side by side.', 'commerce-core' ),
				'product'        => __( 'Product', 'commerce-core' ),
				'price'          => __( 'Price', 'commerce-core' ),
				'sku'            => __( 'SKU', 'commerce-core' ),
				'availability'   => __( 'Availability', 'commerce-core' ),
				'inStock'        => __( 'In Stock', 'commerce-core' ),
				'outOfStock'     => __( 'Out of Stock', 'commerce-core' ),
				'rating'         => __( 'Rating', 'commerce-core' ),
				'action'         => __( 'Action', 'commerce-core' ),
				'remove'         => __( 'Remove', 'commerce-core' ),
				'viewProduct'    => __( 'View Product', 'commerce-core' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'cp_core_enqueue_assets', 35 );

/**
 * Helper: resolve localized Wishlist and Compare page URLs cleanly.
 */
function cp_core_get_page_url( string $slug ): string {
	$page = get_page_by_path( $slug );
	if ( $page instanceof WP_Post ) {
		return (string) get_permalink( $page );
	}
	return (string) home_url( '/' . trim( $slug, '/' ) . '/' );
}

/**
 * Inject compact Wishlist icon entry right next to WooCommerce Mini-Cart in the header
 * (theme-decoupled: zero hard dependency in Commerce Base or child themes).
 */
function cp_core_inject_header_wishlist_entry( string $block_content ): string {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return $block_content;
	}
	$wishlist_url   = cp_core_get_page_url( 'wishlist' );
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
add_filter( 'render_block_woocommerce/mini-cart', 'cp_core_inject_header_wishlist_entry', 15 );

/**
 * Inject subtle Wishlist & Compare utility links in the site footer bottom bar.
 */
function cp_core_inject_footer_utility_links( string $block_content, array $block ): string {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return $block_content;
	}
	$slug = isset( $block['attrs']['slug'] ) ? (string) $block['attrs']['slug'] : '';
	if ( 'footer' !== $slug || false === strpos( $block_content, 'cp-site-footer__bottom' ) ) {
		return $block_content;
	}

	$links_html = sprintf(
		'<nav class="cp-core-footer-links" aria-label="%1$s"><a href="%2$s">%3$s</a><a href="%4$s">%5$s</a></nav>',
		esc_attr__( 'Customer Utilities', 'commerce-core' ),
		esc_url( cp_core_get_page_url( 'wishlist' ) ),
		esc_html__( 'My Wishlist', 'commerce-core' ),
		esc_url( cp_core_get_page_url( 'compare' ) ),
		esc_html__( 'Compare Products', 'commerce-core' )
	);

	return (string) preg_replace( '/(<div[^>]*class="[^"]*cp-site-footer__bottom[^"]*"[^>]*>)/', '$1' . $links_html, $block_content, 1 );
}
add_filter( 'render_block_core/template-part', 'cp_core_inject_footer_utility_links', 25, 2 );

/**
 * Add Wishlist link to WooCommerce My Account navigation menu.
 *
 * @param array<string, string> $items Account menu items.
 * @return array<string, string>
 */
function cp_core_add_account_wishlist_item( array $items ): array {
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
add_filter( 'woocommerce_account_menu_items', 'cp_core_add_account_wishlist_item', 20 );

/**
 * Route the My Account Wishlist menu item directly to the localized Wishlist page.
 */
function cp_core_account_wishlist_url( string $url, string $endpoint ): string {
	if ( 'cp-wishlist' === $endpoint ) {
		return cp_core_get_page_url( 'wishlist' );
	}
	return $url;
}
add_filter( 'woocommerce_get_endpoint_url', 'cp_core_account_wishlist_url', 10, 2 );

/**
 * Register Commerce Core storefront UI phrases via the public Cozy dictionary filter.
 * Zero hard dependency on Cozy Multi-Language when Cozy is absent.
 *
 * @param array<string, string> $phrases Existing phrases.
 * @param string                $lang    Active language ('es' or 'zh').
 * @return array<string, string>
 */
function cp_core_register_multilang_phrases( array $phrases, string $lang ): array {
	$catalog = array(
		'es' => array(
			'Wishlist'                                     => 'Favoritos',
			'Add to Wishlist'                              => 'Añadir a Favoritos',
			'Saved'                                        => 'Guardado',
			'Compare'                                      => 'Comparar',
			'Comparing'                                    => 'En Comparación',
			'You can compare up to 4 products at a time.'  => 'Puedes comparar hasta 4 productos a la vez.',
			'My Wishlist'                                  => 'Mis Favoritos',
			'Compare Products'                             => 'Comparar Productos',
			'Clear All'                                    => 'Limpiar Todo',
			'View Comparison'                              => 'Ver Comparativa',
			'Your wishlist is empty.'                      => 'Tu lista de favoritos está vacía.',
			'Select products to compare side by side.'     => 'Selecciona productos para compararlos lado a lado.',
			'Customer Utilities'                           => 'Accesos Rápidos',
			'Product'                                      => 'Producto',
			'Price'                                        => 'Precio',
			'SKU'                                          => 'SKU',
			'Availability'                                 => 'Disponibilidad',
			'In Stock'                                     => 'En Stock',
			'Out of Stock'                                 => 'Agotado',
			'Rating'                                       => 'Valoración',
			'Action'                                       => 'Acción',
			'Remove'                                       => 'Quitar',
			'View Product'                                 => 'Ver Producto',
		),
		'zh' => array(
			'Wishlist'                                     => '收藏夹',
			'Add to Wishlist'                              => '加入收藏',
			'Saved'                                        => '已收藏',
			'Compare'                                      => '加入对比',
			'Comparing'                                    => '已加入对比',
			'You can compare up to 4 products at a time.'  => '每次最多可同时对比 4 件商品。',
			'My Wishlist'                                  => '我的收藏夹',
			'Compare Products'                             => '商品对比',
			'Clear All'                                    => '清空全部',
			'View Comparison'                              => '查看对比',
			'Your wishlist is empty.'                      => '您的收藏夹目前为空。',
			'Select products to compare side by side.'     => '请选择商品进行参数并排对比。',
			'Customer Utilities'                           => '快捷入口',
			'Product'                                      => '商品',
			'Price'                                        => '价格',
			'SKU'                                          => '货号 (SKU)',
			'Availability'                                 => '库存状态',
			'In Stock'                                     => '有货',
			'Out of Stock'                                 => '暂时缺货',
			'Rating'                                       => '评分',
			'Action'                                       => '操作',
			'Remove'                                       => '移除',
			'View Product'                                 => '查看商品',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_core_register_multilang_phrases', 15, 2 );
