<?php
/**
 * Plugin Name: Commerce Core
 * Description: First-party cross-theme commerce plugin for the Commerce Platform ecosystem. Provides Wishlist, Product Comparison, and lightweight Demo Importer capabilities across Commerce Base and all industry child themes without coupling business logic to themes.
 * Version: 1.1.0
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

define( 'CP_CORE_VERSION', '1.1.0' );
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

	wp_localize_script(
		'cp-core-script',
		'cpCoreConfig',
		array(
			'restUrl'     => esc_url_raw( rest_url( 'commerce-core/v1' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'isLoggedIn'  => is_user_logged_in(),
			'wishlistIds' => cp_core_get_user_wishlist_ids(),
			'compareUrl'  => $compare_page ? get_permalink( $compare_page ) : home_url( '/compare/' ),
			'wishlistUrl' => $wishlist_page ? get_permalink( $wishlist_page ) : home_url( '/wishlist/' ),
			'maxCompare'  => 4,
			'i18n'        => array(
				'wishlistAdd'    => __( 'Add to Wishlist', 'commerce-core' ),
				'wishlistSaved'  => __( 'Saved', 'commerce-core' ),
				'compareAdd'     => __( 'Compare', 'commerce-core' ),
				'compareAdded'   => __( 'Comparing', 'commerce-core' ),
				'compareMax'     => __( 'You can compare up to 4 products at a time.', 'commerce-core' ),
				'compareBarText' => __( 'Compare Products', 'commerce-core' ),
				'compareClear'   => __( 'Clear All', 'commerce-core' ),
				'compareView'    => __( 'View Comparison', 'commerce-core' ),
				'remove'         => __( 'Remove', 'commerce-core' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'cp_core_enqueue_assets', 35 );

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
			'Add to Wishlist'                              => 'Añadir a Favoritos',
			'Saved'                                        => 'Guardado',
			'Compare'                                      => 'Comparar',
			'Comparing'                                    => 'En Comparación',
			'My Wishlist'                                  => 'Mis Favoritos',
			'Compare Products'                             => 'Comparar Productos',
			'Clear All'                                    => 'Limpiar Todo',
			'View Comparison'                              => 'Ver Comparativa',
			'Your wishlist is empty.'                      => 'Tu lista de favoritos está vacía.',
			'Select products to compare side by side.'     => 'Selecciona productos para compararlos lado a lado.',
			'Price'                                        => 'Precio',
			'Availability'                                 => 'Disponibilidad',
			'In Stock'                                     => 'En Stock',
			'Out of Stock'                                 => 'Agotado',
			'Rating'                                       => 'Valoración',
			'Action'                                       => 'Acción',
			'Remove'                                       => 'Quitar',
			'View Product'                                 => 'Ver Producto',
		),
		'zh' => array(
			'Add to Wishlist'                              => '加入收藏',
			'Saved'                                        => '已收藏',
			'Compare'                                      => '加入对比',
			'Comparing'                                    => '已加入对比',
			'My Wishlist'                                  => '我的收藏夹',
			'Compare Products'                             => '商品对比',
			'Clear All'                                    => '清空全部',
			'View Comparison'                              => '查看对比',
			'Your wishlist is empty.'                      => '您的收藏夹目前为空。',
			'Select products to compare side by side.'     => '请选择商品进行参数并排对比。',
			'Price'                                        => '价格',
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
