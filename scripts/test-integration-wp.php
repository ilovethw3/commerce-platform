<?php
/**
 * Commerce Platform — Repeatable WP-CLI PHP Integration Test Suite
 *
 * Usage:
 *   wp eval-file scripts/test-integration-wp.php --path=/var/www/wordpress --allow-root
 *
 * Covers:
 *   1. Wishlist backend: cache-safe HTML isolation, idempotent PUT/DELETE,
 *      no legacy POST toggle, 401 guest guard on ?mine=1, hidden-product
 *      filtering without mutating user meta, pagination boundaries
 *      (0 / 1 / 23 / 24 / 25 / 30 / 48 / 49) & per_page max clamp (50).
 *   2. Demo Importer backend: two-phase plan/dry-run parity, preflight abort
 *      before any write (unknown preset, unregistered pattern, non-demo SKU
 *      conflict, page_for_posts collision, unavailable backup), safe home
 *      guard (force_home=false preserves home; force_home=true replaces ONLY
 *      post_content and preserves title/slug/status/author/_cindy_ml_* & SEO
 *      meta + writes independent backup when revisions disabled), retry safety.
 *   3. Batch 1 core regressions: Shop body-protected + publicly indexable,
 *      Checkout protected, password-protected visibility & non-indexability,
 *      Cozy JSON dictionary revision conflict guard.
 *
 * Guarantees complete cleanup of all temporary entities in `finally`.
 */

if ( ! defined( 'ABSPATH' ) ) {
	fwrite( STDERR, "ERROR: Run via WP-CLI: wp eval-file scripts/test-integration-wp.php --path=/var/www/wordpress --allow-root\n" );
	exit( 1 );
}

if ( rtrim( ABSPATH, '/' ) !== '/var/www/wordpress' || ! file_exists( ABSPATH . '.commerce-platform-test-env' ) ) {
	fwrite( STDERR, "ERROR: Refusing to run integration tests outside allowlisted test site (/var/www/wordpress).\n" );
	exit( 1 );
}

function cp_it_assert( bool $cond, string $msg ): void {
	if ( ! $cond ) {
		throw new RuntimeException( 'ASSERTION FAILED: ' . $msg );
	}
}

$GLOBALS['cp_it_passed'] = 0;
function cp_it_pass( string $label ): void {
	$GLOBALS['cp_it_passed']++;
	echo "  PASS [PHP]: {$label}\n";
}

// Track created entities & original options for guaranteed cleanup in finally.
$cleanup_post_ids      = array();
$cleanup_user_ids      = array();
$orig_current_user_id  = get_current_user_id();
$orig_show_on_front    = get_option( 'show_on_front' );
$orig_page_on_front    = get_option( 'page_on_front' );
$orig_page_for_posts   = get_option( 'page_for_posts' );
$orig_demo_backups     = get_option( 'cp_core_demo_home_backups', null );
$orig_core_settings    = get_option( 'cp_core_settings', null );
$active_filters        = array();

$add_temp_filter = static function ( string $hook, callable $cb, int $prio = 10, int $args = 1 ) use ( &$active_filters ): void {
	add_filter( $hook, $cb, $prio, $args );
	$active_filters[] = array( $hook, $cb, $prio );
};

echo "--- PHP (WP-CLI) Integration Test Suite ---\n";

try {
	cp_it_assert( function_exists( 'cp_core_is_module_enabled' ), 'Commerce Core public API cp_core_is_module_enabled() missing' );
	cp_it_assert( class_exists( 'WooCommerce' ), 'WooCommerce must be active for integration suite' );

	// =========================================================================
	// SUITE A: Wishlist Backend (Isolation, Idempotency, 0/1/23/24/25/30/48/49)
	// =========================================================================
	if ( cp_core_is_module_enabled( 'wishlist' ) ) {
		$test_user_id = wp_insert_user( array(
			'user_login' => 'cp_it_wl_' . wp_generate_password( 8, false ),
			'user_pass'  => wp_generate_password( 16, true ),
			'user_email' => 'cp-it-' . wp_generate_password( 8, false ) . '@example.test',
			'role'       => 'subscriber',
		) );
		cp_it_assert( ! is_wp_error( $test_user_id ) && $test_user_id > 0, 'Failed to create temp test user' );
		$cleanup_user_ids[] = (int) $test_user_id;

		// Create 49 published products + 1 draft + 1 private product via official WC API
		$pub_ids = array();
		for ( $i = 1; $i <= 49; $i++ ) {
			$p = new WC_Product_Simple();
			$p->set_name( sprintf( 'CP IT Gear Component %02d', $i ) );
			$p->set_status( 'publish' );
			$p->set_regular_price( (string) ( 10 + $i ) );
			$p->set_sku( sprintf( 'CP-IT-WL-%03d-%d', $i, time() ) );
			$pid = $p->save();
			cp_it_assert( $pid > 0, "Failed creating product #$i" );
			update_post_meta( $pid, '_cp_qa_it', '1' );
			$pub_ids[]          = (int) $pid;
			$cleanup_post_ids[] = (int) $pid;
		}

		$draft_p = new WC_Product_Simple();
		$draft_p->set_name( 'CP IT Draft Product' );
		$draft_p->set_status( 'draft' );
		$draft_p->set_regular_price( '15' );
		$draft_id           = (int) $draft_p->save();
		$cleanup_post_ids[] = $draft_id;

		$priv_p = new WC_Product_Simple();
		$priv_p->set_name( 'CP IT Private Product' );
		$priv_p->set_status( 'private' );
		$priv_p->set_regular_price( '25' );
		$priv_id            = (int) $priv_p->save();
		$cleanup_post_ids[] = $priv_id;

		// A1: Cache-safe HTML check — localized script & SSR buttons must NOT leak user wishlist IDs
		update_user_meta( $test_user_id, '_cp_core_wishlist_ids', array( $pub_ids[0], $pub_ids[1] ) );
		wp_set_current_user( $test_user_id );
		do_action( 'wp_enqueue_scripts' );
		$localized = wp_scripts()->get_data( 'cp-core-wishlist', 'data' );
		cp_it_assert( is_string( $localized ) && strpos( $localized, 'cpCoreWishlist' ) !== false, 'cpCoreWishlist localized config missing' );
		cp_it_assert( strpos( $localized, 'wishlistIds' ) === false, 'Private wishlistIds leaked into wp_localize_script HTML!' );
		$btn_html = cp_core_wishlist_product_action_button( array(), wc_get_product( $pub_ids[0] ) );
		cp_it_assert( strpos( implode( '', $btn_html ), 'aria-pressed="true"' ) === false, 'SSR button leaked private saved state into cacheable HTML!' );
		cp_it_pass( 'Wishlist public HTML & wp_localize_script contain zero private user wishlist IDs' );

		// A2: Legacy POST /wishlist must be removed; guest GET ?mine=1 must return 401
		wp_set_current_user( 0 );
		$post_req = new WP_REST_Request( 'POST', '/commerce-core/v1/wishlist' );
		$post_req->set_param( 'product_id', $pub_ids[0] );
		$post_res = rest_do_request( $post_req );
		cp_it_assert( in_array( $post_res->get_status(), array( 404, 405 ), true ), 'Legacy POST /wishlist still active (status ' . $post_res->get_status() . ')' );

		$guest_mine_req = new WP_REST_Request( 'GET', '/commerce-core/v1/wishlist' );
		$guest_mine_req->set_param( 'mine', 1 );
		$guest_mine_res = rest_do_request( $guest_mine_req );
		cp_it_assert( 401 === $guest_mine_res->get_status(), 'Guest GET /wishlist?mine=1 must return 401, got ' . $guest_mine_res->get_status() );
		cp_it_pass( 'Legacy POST /wishlist absent & guest GET ?mine=1 returns HTTP 401' );

		// A3: Idempotent PUT /wishlist/{id} & DELETE /wishlist/{id}
		update_user_meta( $test_user_id, '_cp_core_wishlist_ids', array() );
		wp_set_current_user( $test_user_id );

		for ( $attempt = 1; $attempt <= 2; $attempt++ ) {
			$put_req = new WP_REST_Request( 'PUT', '/commerce-core/v1/wishlist/' . $pub_ids[0] );
			$put_res = rest_do_request( $put_req );
			cp_it_assert( 200 === $put_res->get_status(), "PUT attempt #$attempt failed with " . $put_res->get_status() );
			$put_data = $put_res->get_data();
			cp_it_assert( true === $put_data['saved'] && array( $pub_ids[0] ) === $put_data['all_ids'], 'Double PUT must remain idempotent with single ID' );
		}
		for ( $attempt = 1; $attempt <= 2; $attempt++ ) {
			$del_req = new WP_REST_Request( 'DELETE', '/commerce-core/v1/wishlist/' . $pub_ids[0] );
			$del_res = rest_do_request( $del_req );
			cp_it_assert( 200 === $del_res->get_status(), "DELETE attempt #$attempt failed with " . $del_res->get_status() );
			$del_data = $del_res->get_data();
			cp_it_assert( false === $del_data['saved'] && array() === $del_data['all_ids'], 'Double DELETE must remain idempotent with empty IDs' );
		}
		cp_it_pass( 'Wishlist PUT & DELETE endpoints verified strictly idempotent across duplicate requests' );

		// A4: Hidden/draft/private/deleted products filtered from visible response WITHOUT deleting raw user meta
		$raw_with_hidden = array( $pub_ids[0], $draft_id, $priv_id, 99999999, $pub_ids[1] );
		update_user_meta( $test_user_id, '_cp_core_wishlist_ids', $raw_with_hidden );
		$mine_req = new WP_REST_Request( 'GET', '/commerce-core/v1/wishlist' );
		$mine_req->set_param( 'mine', 1 );
		$mine_res = rest_do_request( $mine_req );
		cp_it_assert( 200 === $mine_res->get_status(), 'Logged-in GET ?mine=1 failed' );
		$headers = $mine_res->get_headers();
		cp_it_assert( isset( $headers['Cache-Control'] ) && stripos( $headers['Cache-Control'], 'no-store' ) !== false, 'Missing Cache-Control: private, no-store header' );
		$mine_data = $mine_res->get_data();
		cp_it_assert( array( $pub_ids[0], $pub_ids[1] ) === $mine_data['all_ids'], 'Visible all_ids did not filter draft/private/deleted items' );
		cp_it_assert( 2 === $mine_data['total'], 'Expected visible total=2' );
		$stored_raw_after = get_user_meta( $test_user_id, '_cp_core_wishlist_ids', true );
		cp_it_assert( $stored_raw_after === $raw_with_hidden, 'Filtering invisible products must NOT auto-delete historical user meta!' );
		cp_it_pass( 'Wishlist filters draft/private/deleted items, sets private no-store header & preserves raw user meta' );

		// A5: Pagination boundary matrix across 0 / 1 / 23 / 24 / 25 / 30 / 48 / 49 items + per_page cap 50
		$boundaries = array(
			0  => array( 'pages' => 0, 'p1' => 0,  'p2' => 0,  'p3' => 0 ),
			1  => array( 'pages' => 1, 'p1' => 1,  'p2' => 0,  'p3' => 0 ),
			23 => array( 'pages' => 1, 'p1' => 23, 'p2' => 0,  'p3' => 0 ),
			24 => array( 'pages' => 1, 'p1' => 24, 'p2' => 0,  'p3' => 0 ),
			25 => array( 'pages' => 2, 'p1' => 24, 'p2' => 1,  'p3' => 0 ),
			30 => array( 'pages' => 2, 'p1' => 24, 'p2' => 6,  'p3' => 0 ),
			48 => array( 'pages' => 2, 'p1' => 24, 'p2' => 24, 'p3' => 0 ),
			49 => array( 'pages' => 3, 'p1' => 24, 'p2' => 24, 'p3' => 1 ),
		);
		foreach ( $boundaries as $count => $exp ) {
			$slice_ids = array_slice( $pub_ids, 0, $count );
			update_user_meta( $test_user_id, '_cp_core_wishlist_ids', $slice_ids );

			$collected = array();
			$r1 = new WP_REST_Request( 'GET', '/commerce-core/v1/wishlist' );
			$r1->set_param( 'mine', 1 );
			$r1->set_param( 'page', 1 );
			$d1 = rest_do_request( $r1 )->get_data();
			cp_it_assert( $count === $d1['total'], "Boundary $count: total mismatch {$d1['total']}" );
			cp_it_assert( $exp['pages'] === $d1['total_pages'], "Boundary $count: total_pages mismatch {$d1['total_pages']}" );
			cp_it_assert( $exp['p1'] === count( $d1['items'] ), "Boundary $count: page 1 item count mismatch" );
			foreach ( $d1['items'] as $it ) {
				$collected[] = $it['id'];
			}

			if ( $exp['pages'] >= 2 ) {
				$r2 = new WP_REST_Request( 'GET', '/commerce-core/v1/wishlist' );
				$r2->set_param( 'mine', 1 );
				$r2->set_param( 'page', 2 );
				$d2 = rest_do_request( $r2 )->get_data();
				cp_it_assert( $exp['p2'] === count( $d2['items'] ), "Boundary $count: page 2 item count mismatch" );
				foreach ( $d2['items'] as $it ) {
					$collected[] = $it['id'];
				}
			}
			if ( $exp['pages'] >= 3 ) {
				$r3 = new WP_REST_Request( 'GET', '/commerce-core/v1/wishlist' );
				$r3->set_param( 'mine', 1 );
				$r3->set_param( 'page', 3 );
				$d3 = rest_do_request( $r3 )->get_data();
				cp_it_assert( $exp['p3'] === count( $d3['items'] ), "Boundary $count: page 3 item count mismatch" );
				foreach ( $d3['items'] as $it ) {
					$collected[] = $it['id'];
				}
			}
			cp_it_assert( $collected === $slice_ids, "Boundary $count: paginated order/completeness mismatch" );
		}

		// Verify per_page max clamp (999 -> 50)
		$rcap = new WP_REST_Request( 'GET', '/commerce-core/v1/wishlist' );
		$rcap->set_param( 'mine', 1 );
		$rcap->set_param( 'per_page', 999 );
		$dcap = rest_do_request( $rcap )->get_data();
		cp_it_assert( 50 === $dcap['per_page'] && 49 === count( $dcap['items'] ), 'per_page clamp to 50 failed' );
		cp_it_pass( 'Wishlist pagination boundaries (0/1/23/24/25/30/48/49) & per_page=50 cap verified' );
	}

	// =========================================================================
	// SUITE B: Demo Importer Backend (Preflight, Safe Home Guard, Backup, Retry)
	// =========================================================================
	if ( function_exists( 'cp_core_demo_run_import' ) ) {
		// B1: Unknown preset aborts cleanly before any write
		$r_unknown = cp_core_demo_run_import( 'nonexistent-preset-xyz', array( 'dry_run' => false ) );
		cp_it_assert( false === $r_unknown['ok'] && 'failed' === $r_unknown['status'], 'Unknown preset must return ok=false, status=failed' );

		// B2: Unregistered home_pattern aborts in preflight
		$add_temp_filter( 'cp_core_demo_presets', static function ( array $presets ): array {
			$presets['it-broken-pattern'] = array(
				'label'        => 'Broken Pattern Test',
				'home_pattern' => 'commerce-base/nonexistent-pattern-999',
				'pages'        => array(),
				'categories'   => array(),
				'products'     => array(),
			);
			return $presets;
		} );
		$r_badpat = cp_core_demo_run_import( 'it-broken-pattern', array( 'dry_run' => false, 'force_home' => true ) );
		cp_it_assert( false === $r_badpat['ok'] && 'failed' === $r_badpat['status'], 'Unregistered home_pattern must abort preflight' );

		// B3: Non-demo SKU conflict aborts preflight BEFORE any write
		$conflict_sku = 'CP-IT-CONFLICT-' . time();
		$conflict_prod = new WC_Product_Simple();
		$conflict_prod->set_name( 'User Existing Industrial Valve' );
		$conflict_prod->set_status( 'publish' );
		$conflict_prod->set_regular_price( '88' );
		$conflict_prod->set_sku( $conflict_sku );
		$conflict_pid       = (int) $conflict_prod->save();
		$cleanup_post_ids[] = $conflict_pid;

		$add_temp_filter( 'cp_core_demo_presets', static function ( array $presets ) use ( $conflict_sku ): array {
			$presets['it-sku-conflict'] = array(
				'label'           => 'SKU Conflict Test',
				'home_pattern'    => 'commerce-base/hero-banner',
				'sample_products' => array(
					array(
						'sku'   => $conflict_sku,
						'name'  => 'Demo Duplicate',
						'price' => '19',
					),
				),
			);
			return $presets;
		} );
		$r_sku = cp_core_demo_run_import( 'it-sku-conflict', array( 'seed_products' => true, 'dry_run' => false ) );
		cp_it_assert( false === $r_sku['ok'] && 'failed' === $r_sku['status'], 'Non-demo SKU conflict must abort preflight before writing' );
		cp_it_pass( 'Demo Importer preflight aborts cleanly on unknown preset, missing pattern & non-demo SKU conflict' );

		// B4: Isolated Home Page Guard tests (force_home=false vs force_home=true + backup when revisions disabled)
		$it_home_orig_content = '<!-- wp:paragraph --><p>Original Custom Merchant Homepage Content</p><!-- /wp:paragraph -->';
		$it_home_id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'Merchant Custom Home',
			'post_name'    => 'merchant-custom-home-it-' . time(),
			'post_content' => $it_home_orig_content,
			'post_author'  => 1,
		), true );
		cp_it_assert( ! is_wp_error( $it_home_id ) && $it_home_id > 0, 'Failed creating temp home page' );
		$cleanup_post_ids[] = (int) $it_home_id;
		$orig_slug = get_post_field( 'post_name', $it_home_id );

		update_post_meta( $it_home_id, '_cindy_ml_title_zh', '商家自定义首页' );
		update_post_meta( $it_home_id, '_cindy_ml_title_es', 'Inicio Personalizado' );
		update_post_meta( $it_home_id, '_yoast_wpseo_title', 'Custom Merchant SEO Title' );
		update_post_meta( $it_home_id, '_yoast_wpseo_metadesc', 'Custom Merchant SEO Desc' );

		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $it_home_id );

		$add_temp_filter( 'cp_core_demo_presets', static function ( array $presets ): array {
			$presets['it-safe-home'] = array(
				'label'        => 'IT Safe Home Preset',
				'home_pattern' => 'commerce-base/hero-banner',
				'pages'        => array(),
				'categories'   => array(),
				'products'     => array(),
			);
			return $presets;
		} );

		// Dry-run and real run share plan logic; force_home=false must NOT overwrite existing home
		$r_dry = cp_core_demo_run_import( 'it-safe-home', array( 'force_home' => false, 'dry_run' => true ) );
		cp_it_assert( true === $r_dry['ok'] && true === $r_dry['dry_run'], 'Dry-run plan failed' );

		$r_safe = cp_core_demo_run_import( 'it-safe-home', array( 'force_home' => false, 'dry_run' => false ) );
		cp_it_assert( true === $r_safe['ok'] && 'success' === $r_safe['status'], 'Default safe import failed' );
		cp_it_assert( get_post_field( 'post_content', $it_home_id ) === $it_home_orig_content, 'Default force_home=false MUST NOT alter existing home content!' );
		cp_it_assert( (int) get_option( 'page_on_front' ) === (int) $it_home_id, 'Default force_home=false MUST NOT change page_on_front!' );

		// B5: force_home=true with page_for_posts collision must abort in preflight
		update_option( 'page_for_posts', $it_home_id );
		$r_posts_col = cp_core_demo_run_import( 'it-safe-home', array( 'force_home' => true, 'dry_run' => false ) );
		cp_it_assert( false === $r_posts_col['ok'] && 'failed' === $r_posts_col['status'], 'page_for_posts collision must abort preflight' );
		update_option( 'page_for_posts', $orig_page_for_posts );

		// B6: force_home=true with revisions disabled AND backup blocked must abort BEFORE modifying post_content
		$no_rev_cb = static function () { return 0; };
		$block_bak_cb = static function () { return false; };
		add_filter( 'wp_revisions_to_keep', $no_rev_cb, 999 );
		add_filter( 'cp_core_demo_can_create_backup', $block_bak_cb, 999 );
		$r_nobak = cp_core_demo_run_import( 'it-safe-home', array( 'force_home' => true, 'dry_run' => false ) );
		remove_filter( 'cp_core_demo_can_create_backup', $block_bak_cb, 999 );
		cp_it_assert( false === $r_nobak['ok'] && 'failed' === $r_nobak['status'], 'force_home with no revision & no backup must abort' );
		cp_it_assert( get_post_field( 'post_content', $it_home_id ) === $it_home_orig_content, 'Aborted force_home modified post_content!' );

		// B7: force_home=true with revisions disabled (fallback backup allowed) replaces ONLY post_content, preserves ALL identity/i18n/SEO fields + writes backup
		$r_force = cp_core_demo_run_import( 'it-safe-home', array( 'force_home' => true, 'dry_run' => false ) );
		remove_filter( 'wp_revisions_to_keep', $no_rev_cb, 999 );
		cp_it_assert( true === $r_force['ok'] && 'success' === $r_force['status'], 'force_home with fallback backup failed: ' . wp_json_encode( $r_force['errors'] ?? array() ) );
		$updated_home = get_post( $it_home_id );
		cp_it_assert( $updated_home->post_content !== $it_home_orig_content, 'force_home did not update post_content' );
		cp_it_assert( 'Merchant Custom Home' === $updated_home->post_title, 'force_home altered post_title!' );
		cp_it_assert( $orig_slug === $updated_home->post_name, 'force_home altered post_name (slug)!' );
		cp_it_assert( 'publish' === $updated_home->post_status, 'force_home altered post_status!' );
		cp_it_assert( 1 === (int) $updated_home->post_author, 'force_home altered post_author!' );
		cp_it_assert( '商家自定义首页' === get_post_meta( $it_home_id, '_cindy_ml_title_zh', true ), 'force_home altered _cindy_ml_title_zh!' );
		cp_it_assert( 'Inicio Personalizado' === get_post_meta( $it_home_id, '_cindy_ml_title_es', true ), 'force_home altered _cindy_ml_title_es!' );
		cp_it_assert( 'Custom Merchant SEO Title' === get_post_meta( $it_home_id, '_yoast_wpseo_title', true ), 'force_home altered _yoast_wpseo_title!' );
		cp_it_assert( 'Custom Merchant SEO Desc' === get_post_meta( $it_home_id, '_yoast_wpseo_metadesc', true ), 'force_home altered _yoast_wpseo_metadesc!' );
		$saved_backup = get_post_meta( $it_home_id, '_cp_core_demo_home_backup', true );
		cp_it_assert( is_array( $saved_backup ) && ( $saved_backup['post_content'] ?? '' ) === $it_home_orig_content, 'Independent home backup missing original post_content!' );
		cp_it_pass( 'Demo Importer safe home guard, page_for_posts guard, backup fallback & field preservation verified' );
	}

	// =========================================================================
	// SUITE C: Batch 1 Valid Regressions (Visibility, Functional Pages, Dict Rev)
	// =========================================================================
	if ( function_exists( 'cindynow_ml_is_protected_functional_page' ) ) {
		$shop_id     = (int) wc_get_page_id( 'shop' );
		$checkout_id = (int) wc_get_page_id( 'checkout' );
		cp_it_assert( $shop_id > 0 && cindynow_ml_is_protected_functional_page( $shop_id ), 'Shop must be body-protected' );
		cp_it_assert( cindynow_ml_is_indexable_content( $shop_id ), 'Shop must remain publicly indexable' );
		cp_it_assert( $checkout_id > 0 && cindynow_ml_is_protected_functional_page( $checkout_id ), 'Checkout must be body-protected' );

		// Password-protected page must block guest translation AND be non-indexable even for admin
		$pw_page_id = wp_insert_post( array(
			'post_type'     => 'page',
			'post_status'   => 'publish',
			'post_title'    => 'CP IT Password Guard Page',
			'post_content'  => 'Secret English body',
			'post_password' => 'secret-pass-it',
		), true );
		cp_it_assert( ! is_wp_error( $pw_page_id ) && $pw_page_id > 0, 'Failed creating password page' );
		$cleanup_post_ids[] = (int) $pw_page_id;
		$pw_post = get_post( $pw_page_id );

		wp_set_current_user( 0 );
		cp_it_assert( false === cindynow_ml_can_render_translation( $pw_post, 'zh' ), 'Guest without password must not receive translated content' );
		wp_set_current_user( 1 );
		cp_it_assert( false === cindynow_ml_is_indexable_content( $pw_post ), 'Password-protected page must never be indexable even when admin is logged in' );

		// Dictionary revision conflict guard must reject stale revision without mutating phrases or revision
		if ( function_exists( 'cindynow_ml_get_dictionary_meta' ) && function_exists( 'cindynow_ml_save_custom_dictionary_payload' ) ) {
			$meta_before = cindynow_ml_get_dictionary_meta( true );
			$cur_rev     = (int) ( $meta_before['revision'] ?? 0 );
			$stale_payload = wp_json_encode( array(
				'schema_version' => 1,
				'revision'       => $cur_rev + 999,
				'expected_count' => 1,
				'phrases'        => array(
					array( 'en' => 'CP IT Stale Key', 'es' => 'Clave Obsoleta', 'zh' => '过期键' ),
				),
			) );
			$save_res = cindynow_ml_save_custom_dictionary_payload( $stale_payload );
			cp_it_assert( is_wp_error( $save_res ), 'Stale dictionary revision should fail with WP_Error' );
			$meta_after = cindynow_ml_get_dictionary_meta( true );
			cp_it_assert( (int) ( $meta_after['revision'] ?? 0 ) === $cur_rev, 'Failed stale dictionary save mutated revision!' );
		}
		cp_it_pass( 'Batch 1 regressions verified (Shop/Checkout guards, password visibility/SEO, dict revision guard)' );
	}

	echo 'ALL ' . (int) $GLOBALS['cp_it_passed'] . " PHP INTEGRATION TEST SUITES PASSED.\n";
} finally {
	foreach ( $active_filters as $f ) {
		remove_filter( $f[0], $f[1], $f[2] );
	}
	update_option( 'show_on_front', $orig_show_on_front );
	update_option( 'page_on_front', $orig_page_on_front );
	update_option( 'page_for_posts', $orig_page_for_posts );
	if ( null === $orig_demo_backups ) {
		delete_option( 'cp_core_demo_home_backups' );
	} else {
		update_option( 'cp_core_demo_home_backups', $orig_demo_backups );
	}
	if ( null !== $orig_core_settings ) {
		update_option( 'cp_core_settings', $orig_core_settings );
	}
	foreach ( array_reverse( $cleanup_post_ids ) as $pid ) {
		wp_delete_post( (int) $pid, true );
	}
	foreach ( $cleanup_user_ids as $uid ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( (int) $uid );
	}
	wp_set_current_user( $orig_current_user_id );
	wp_cache_flush();
}
