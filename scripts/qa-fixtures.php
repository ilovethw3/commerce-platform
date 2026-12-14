<?php
/**
 * Commerce Platform — Isolated QA Test Fixture Manager
 *
 * Manages idempotent, allowlist-guarded WooCommerce test fixtures using official
 * WordPress & WooCommerce APIs. Never touches non-fixture storefront records.
 *
 * Usage (via WP-CLI):
 *   wp eval-file scripts/qa-fixtures.php setup    --path=/var/www/wordpress --allow-root
 *   wp eval-file scripts/qa-fixtures.php teardown --path=/var/www/wordpress --allow-root
 *   wp eval-file scripts/qa-fixtures.php status   --path=/var/www/wordpress --allow-root
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "ERROR: Must be executed inside WordPress (via wp eval-file).\n" );
	exit( 1 );
}

$cp_qa_allowed_path      = '/var/www/wordpress';
$cp_qa_allowed_siteurls  = array( 'https://qivandra.com', 'http://qivandra.com' );
$cp_qa_allowed_env_types = array( 'development', 'local', 'staging' );

$cp_qa_fixture_sku       = 'CP-TEST-SIMPLE-001';
$cp_qa_fixture_slug      = 'cp-test-simple-product-001';
$cp_qa_fixture_meta_flag = '_cp_qa_fixture';
$cp_qa_fixture_meta_key  = '_cp_qa_fixture_key';

$cp_qa_fixture_data = array(
	'sku'      => $cp_qa_fixture_sku,
	'slug'     => $cp_qa_fixture_slug,
	'price'    => '29.00',
	'en_name'  => 'QA Test Ceramic Mug',
	'en_short' => 'Isolated QA fixture product for automated storefront verification.',
	'en_desc'  => 'This product is managed exclusively by scripts/qa-fixtures.php on the allowlisted test site.',
	'es_name'  => 'Producto de Prueba QA',
	'es_short' => 'Producto de prueba QA aislado para verificación automatizada.',
	'es_desc'  => 'Este producto es administrado exclusivamente por scripts/qa-fixtures.php en el entorno de pruebas.',
	'zh_name'  => 'QA测试专用商品',
	'zh_short' => '用于自动化验收的独立QA测试商品简介。',
	'zh_desc'  => '本商品仅由 scripts/qa-fixtures.php 在白名单测试站创建与清理。',
);

/**
 * Abort immediately with error message.
 */
$cp_qa_abort = static function ( string $message ): void {
	fwrite( STDERR, "ERROR [qa-fixtures]: {$message}\n" );
	exit( 1 );
};

/**
 * Enforce strict test-site allowlist guardrails.
 */
$resolved_abspath = rtrim( (string) realpath( ABSPATH ), '/' );
if ( $resolved_abspath !== $cp_qa_allowed_path ) {
	$cp_qa_abort( "ABSPATH '{$resolved_abspath}' is not in test allowlist ('{$cp_qa_allowed_path}')." );
}

$marker_file = $resolved_abspath . '/.commerce-platform-test-env';
if ( ! is_file( $marker_file ) ) {
	$cp_qa_abort( "Missing test environment marker file: {$marker_file}" );
}
$marker_contents = (string) file_get_contents( $marker_file );
if ( ! preg_match( '/^ENV=commerce-platform-test$/m', $marker_contents ) ) {
	$cp_qa_abort( "Invalid test environment marker contents in {$marker_file}" );
}

$siteurl = (string) get_option( 'siteurl', '' );
if ( ! in_array( $siteurl, $cp_qa_allowed_siteurls, true ) ) {
	$cp_qa_abort( "siteurl '{$siteurl}' is not in test allowlist." );
}

$env_type = function_exists( 'wp_get_environment_type' ) ? (string) wp_get_environment_type() : 'production';
if ( ! in_array( $env_type, $cp_qa_allowed_env_types, true ) ) {
	$cp_qa_abort( "WP_ENVIRONMENT_TYPE '{$env_type}' is forbidden for QA fixtures." );
}

if ( ! class_exists( 'WooCommerce' ) || ! class_exists( 'WC_Product_Simple' ) ) {
	$cp_qa_abort( 'WooCommerce must be active to manage product fixtures.' );
}

/**
 * Verify whether a post ID matches BOTH fixture SKU and fixture meta markers.
 */
$cp_qa_is_verified_fixture = static function ( int $post_id ) use ( $cp_qa_fixture_sku, $cp_qa_fixture_meta_flag, $cp_qa_fixture_meta_key ): bool {
	if ( $post_id <= 0 || 'product' !== get_post_type( $post_id ) ) {
		return false;
	}
	$flag = (string) get_post_meta( $post_id, $cp_qa_fixture_meta_flag, true );
	$key  = (string) get_post_meta( $post_id, $cp_qa_fixture_meta_key, true );
	$sku  = (string) get_post_meta( $post_id, '_sku', true );
	return ( '1' === $flag && $key === $cp_qa_fixture_sku && $sku === $cp_qa_fixture_sku );
};

/**
 * Find all candidate posts matching the fixture SKU or slug (including trash/draft).
 *
 * @return int[]
 */
$cp_qa_find_candidates = static function () use ( $cp_qa_fixture_sku, $cp_qa_fixture_slug, $cp_qa_fixture_meta_flag, $cp_qa_fixture_meta_key ): array {
	$ids = array();

	$sku_id = (int) wc_get_product_id_by_sku( $cp_qa_fixture_sku );
	if ( $sku_id > 0 ) {
		$ids[] = $sku_id;
	}

	$by_slug = get_posts(
		array(
			'post_type'      => 'product',
			'name'           => $cp_qa_fixture_slug,
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $by_slug as $pid ) {
		$ids[] = (int) $pid;
	}

	$by_meta = get_posts(
		array(
			'post_type'      => 'product',
			'post_status'    => 'any',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array(
				'relation' => 'AND',
				array(
					'key'   => $cp_qa_fixture_meta_flag,
					'value' => '1',
				),
				array(
					'key'   => $cp_qa_fixture_meta_key,
					'value' => $cp_qa_fixture_sku,
				),
			),
		)
	);
	foreach ( $by_meta as $pid ) {
		$ids[] = (int) $pid;
	}

	return array_values( array_unique( array_filter( $ids ) ) );
};

$action = ( isset( $args ) && is_array( $args ) && ! empty( $args[0] ) ) ? sanitize_key( (string) $args[0] ) : 'status';

if ( 'setup' === $action ) {
	$candidates        = $cp_qa_find_candidates();
	$verified_fixtures = array();

	foreach ( $candidates as $cid ) {
		if ( ! $cp_qa_is_verified_fixture( $cid ) ) {
			$cp_qa_abort(
				"Refusing to proceed: existing non-fixture product #{$cid} collides with SKU '{$cp_qa_fixture_sku}' or slug '{$cp_qa_fixture_slug}'."
			);
		}
		$verified_fixtures[] = $cid;
	}

	// Idempotent reuse of primary fixture; remove any accidental duplicate test fixtures.
	$product_id = 0;
	if ( ! empty( $verified_fixtures ) ) {
		sort( $verified_fixtures );
		$product_id = (int) array_shift( $verified_fixtures );
		foreach ( $verified_fixtures as $extra_id ) {
			$extra_product = wc_get_product( $extra_id );
			if ( $extra_product ) {
				$extra_product->delete( true );
			}
		}
	}

	$product = $product_id > 0 ? wc_get_product( $product_id ) : null;
	if ( ! ( $product instanceof WC_Product_Simple ) ) {
		$product = new WC_Product_Simple();
	}

	$product->set_name( $cp_qa_fixture_data['en_name'] );
	$product->set_slug( $cp_qa_fixture_data['slug'] );
	$product->set_sku( $cp_qa_fixture_data['sku'] );
	$product->set_regular_price( $cp_qa_fixture_data['price'] );
	$product->set_short_description( $cp_qa_fixture_data['en_short'] );
	$product->set_description( $cp_qa_fixture_data['en_desc'] );
	$product->set_status( 'publish' );
	$product->set_catalog_visibility( 'visible' );
	$product->set_stock_status( 'instock' );
	$product->set_manage_stock( false );
	$product_id = (int) $product->save();

	if ( $product_id <= 0 ) {
		$cp_qa_abort( 'Failed to create/update QA fixture product via WC_Product_Simple::save().' );
	}

	update_post_meta( $product_id, $cp_qa_fixture_meta_flag, '1' );
	update_post_meta( $product_id, $cp_qa_fixture_meta_key, $cp_qa_fixture_sku );

	// Set official Cozy Multi-Language post meta via WordPress API.
	update_post_meta( $product_id, '_cindy_ml_es_name', $cp_qa_fixture_data['es_name'] );
	update_post_meta( $product_id, '_cindy_ml_es_short', $cp_qa_fixture_data['es_short'] );
	update_post_meta( $product_id, '_cindy_ml_es_desc', $cp_qa_fixture_data['es_desc'] );
	update_post_meta( $product_id, '_cindy_ml_zh_name', $cp_qa_fixture_data['zh_name'] );
	update_post_meta( $product_id, '_cindy_ml_zh_short', $cp_qa_fixture_data['zh_short'] );
	update_post_meta( $product_id, '_cindy_ml_zh_desc', $cp_qa_fixture_data['zh_desc'] );

	if ( function_exists( 'wc_delete_product_transients' ) ) {
		wc_delete_product_transients( $product_id );
	}

	$actual_post = get_post( $product_id );
	$actual_slug = ( $actual_post instanceof WP_Post ) ? (string) $actual_post->post_name : $cp_qa_fixture_slug;

	echo wp_json_encode(
		array(
			'status'     => 'ready',
			'product_id' => $product_id,
			'sku'        => $cp_qa_fixture_sku,
			'slug'       => $actual_slug,
			'en_name'    => $cp_qa_fixture_data['en_name'],
			'es_name'    => $cp_qa_fixture_data['es_name'],
			'zh_name'    => $cp_qa_fixture_data['zh_name'],
		)
	) . "\n";
	exit( 0 );
}

if ( 'teardown' === $action ) {
	$candidates = $cp_qa_find_candidates();
	$deleted    = array();

	foreach ( $candidates as $cid ) {
		if ( ! $cp_qa_is_verified_fixture( $cid ) ) {
			// Never touch non-fixture records during teardown.
			continue;
		}
		$product = wc_get_product( $cid );
		if ( $product ) {
			$product->delete( true );
		} else {
			wp_delete_post( $cid, true );
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $cid );
		}
		$deleted[] = $cid;
	}

	echo wp_json_encode(
		array(
			'status'      => 'cleaned',
			'deleted_ids' => $deleted,
		)
	) . "\n";
	exit( 0 );
}

if ( 'status' === $action ) {
	$candidates = $cp_qa_find_candidates();
	$verified   = array();
	$conflicts  = array();
	foreach ( $candidates as $cid ) {
		if ( $cp_qa_is_verified_fixture( $cid ) ) {
			$verified[] = $cid;
		} else {
			$conflicts[] = $cid;
		}
	}
	echo wp_json_encode(
		array(
			'status'       => 'ok',
			'verified_ids' => $verified,
			'conflict_ids' => $conflicts,
		)
	) . "\n";
	exit( 0 );
}

$cp_qa_abort( "Unknown action '{$action}'. Expected: setup | teardown | status." );
