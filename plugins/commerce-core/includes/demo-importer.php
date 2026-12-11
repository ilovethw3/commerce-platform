<?php
/**
 * Commerce Core — Lightweight One-Click Demo Importer (P2-08)
 *
 * Uses strictly WordPress and WooCommerce official APIs (zero direct DB queries).
 * Supports idempotent preset imports via WP-Admin (Tools -> Commerce Demo Importer)
 * and WP-CLI (`wp cp-demo import --preset=general|fashion [--seed-products] [--force-home] [--dry-run]`).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return available industry demo presets.
 *
 * @return array<string, array<string, mixed>>
 */
function cp_core_demo_get_presets(): array {
	return array(
		'general' => array(
			'label'           => __( 'Commerce General (Modern B2C Storefront)', 'commerce-core' ),
			'theme'           => 'commerce-general',
			'home_pattern'    => 'commerce-general/homepage-general',
			'home_title'      => __( 'Home', 'commerce-core' ),
			'sample_products' => array(
				array(
					'sku'         => 'CP-DEMO-GEN-01',
					'name'        => 'Minimalist Ceramic Pour-Over Set',
					'price'       => '48.00',
					'short_desc'  => 'Matte stoneware dripper and carafe crafted for daily brewing.',
					'description' => 'Designed for clean thermal retention and balanced extraction. Dishwasher safe and gift-ready.',
				),
				array(
					'sku'         => 'CP-DEMO-GEN-02',
					'name'        => 'Organic Cotton Waffle Throw Blanket',
					'price'       => '64.00',
					'sale_price'  => '54.00',
					'short_desc'  => 'Breathable woven cotton throw for year-round sofa and bedroom comfort.',
					'description' => 'Loomed from 100% long-staple organic cotton with a soft textured waffle weave.',
				),
				array(
					'sku'         => 'CP-DEMO-GEN-03',
					'name'        => 'Brushed Brass Desk Organizer Tray',
					'price'       => '36.00',
					'short_desc'  => 'Compact catchall tray for keys, glasses, and everyday desk essentials.',
					'description' => 'Solid weighted metal base with felt underside to protect wood and stone surfaces.',
				),
			),
		),
		'fashion' => array(
			'label'           => __( 'Commerce Fashion (Editorial Apparel & Accessories)', 'commerce-core' ),
			'theme'           => 'commerce-fashion',
			'home_pattern'    => 'commerce-fashion/homepage-fashion',
			'home_title'      => __( 'Home', 'commerce-core' ),
			'sample_products' => array(
				array(
					'sku'         => 'CP-DEMO-FASH-01',
					'name'        => 'Tailored Merino Wool Trench Coat',
					'price'       => '245.00',
					'short_desc'  => 'Relaxed double-breasted silhouette in breathable Italian merino wool.',
					'description' => 'Unlined lightweight drape engineered for seamless autumn-to-winter layering.',
				),
				array(
					'sku'         => 'CP-DEMO-FASH-02',
					'name'        => 'Structured Silk Poplin Shirt',
					'price'       => '128.00',
					'sale_price'  => '108.00',
					'short_desc'  => 'Crisp collarless button-down cut in luminous washable silk poplin.',
					'description' => 'Finished with concealed mother-of-pearl buttons and tailored French seams.',
				),
				array(
					'sku'         => 'CP-DEMO-FASH-03',
					'name'        => 'Sculpted Leather Crossbody Tote',
					'price'       => '185.00',
					'short_desc'  => 'Full-grain vegetable-tanned leather with adjustable shoulder strap.',
					'description' => 'Minimalist architectural silhouette sized for a 13-inch laptop and daily essentials.',
				),
			),
		),
	);
}

/**
 * Recursively expand `<!-- wp:pattern {"slug":"..."} /-->` blocks into editable native Gutenberg markup.
 *
 * @param string $content Block markup.
 * @param int    $depth   Recursion guard.
 * @return string
 */
function cp_core_demo_expand_patterns( string $content, int $depth = 0 ): string {
	if ( $depth > 4 || ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
		return $content;
	}

	$registry = WP_Block_Patterns_Registry::get_instance();

	return (string) preg_replace_callback(
		'/<!--\s*wp:pattern\s+\{"slug":"([^"]+)"\}\s*\/-->/',
		static function ( array $matches ) use ( $registry, $depth ): string {
			$slug = $matches[1];
			if ( ! $registry->is_registered( $slug ) ) {
				return $matches[0];
			}
			$pattern = $registry->get_registered( $slug );
			if ( empty( $pattern['content'] ) ) {
				return $matches[0];
			}
			return cp_core_demo_expand_patterns( (string) $pattern['content'], $depth + 1 );
		},
		$content
	);
}

/**
 * Execute an idempotent demo preset import using official WordPress & WooCommerce APIs.
 *
 * @param string               $preset_key Preset key ('general' or 'fashion').
 * @param array<string, mixed> $options    Optional flags: force_home, seed_products, dry_run.
 * @return array<string, mixed> Structured execution report.
 */
function cp_core_demo_run_import( string $preset_key, array $options = array() ): array {
	$presets = cp_core_demo_get_presets();
	if ( ! isset( $presets[ $preset_key ] ) ) {
		return array(
			'ok'      => false,
			'message' => sprintf( 'Unknown preset: %s', $preset_key ),
			'actions' => array(),
		);
	}

	$preset        = $presets[ $preset_key ];
	$force_home    = ! empty( $options['force_home'] );
	$seed_products = ! empty( $options['seed_products'] );
	$dry_run       = ! empty( $options['dry_run'] );
	$actions       = array();

	// 1. Ensure Wishlist & Compare utility pages exist (idempotent by slug).
	$utility_pages = array(
		'wishlist' => array(
			'title'   => __( 'My Wishlist', 'commerce-core' ),
			'content' => "<!-- wp:shortcode -->\n[cp_wishlist]\n<!-- /wp:shortcode -->",
		),
		'compare'  => array(
			'title'   => __( 'Compare Products', 'commerce-core' ),
			'content' => "<!-- wp:shortcode -->\n[cp_compare]\n<!-- /wp:shortcode -->",
		),
	);

	foreach ( $utility_pages as $slug => $cfg ) {
		$existing = get_page_by_path( $slug );
		if ( $existing instanceof WP_Post && 'trash' !== $existing->post_status ) {
			$actions[] = sprintf( 'Kept existing page /%s/ (ID %d)', $slug, (int) $existing->ID );
			continue;
		}
		if ( $dry_run ) {
			$actions[] = sprintf( '[dry-run] Would create page /%s/ (%s)', $slug, $cfg['title'] );
			continue;
		}
		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => $cfg['title'],
				'post_content' => $cfg['content'],
			),
			true
		);
		if ( is_wp_error( $page_id ) ) {
			$actions[] = sprintf( 'Error creating /%s/: %s', $slug, $page_id->get_error_message() );
		} else {
			$actions[] = sprintf( 'Created page /%s/ (ID %d)', $slug, (int) $page_id );
		}
	}

	// 2. Ensure static Home page uses native editable Gutenberg blocks from the preset pattern.
	$front_id = (int) get_option( 'page_on_front', 0 );
	$home_obj = $front_id > 0 ? get_post( $front_id ) : get_page_by_path( 'home' );
	$has_home = ( $home_obj instanceof WP_Post && 'trash' !== $home_obj->post_status );

	$pattern_slug = (string) $preset['home_pattern'];
	$raw_home     = sprintf( '<!-- wp:pattern {"slug":"%s"} /-->', $pattern_slug );
	$expanded     = cp_core_demo_expand_patterns( $raw_home );

	if ( $has_home && ! $force_home ) {
		$actions[] = sprintf( 'Kept existing static Home page (ID %d); pass force_home to replace layout', (int) $home_obj->ID );
		if ( ! $dry_run ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $home_obj->ID );
		}
	} elseif ( $dry_run ) {
		$verb      = $has_home ? 'update' : 'create';
		$actions[] = sprintf( '[dry-run] Would %s Home page with expanded pattern %s (%d bytes, page-no-title)', $verb, $pattern_slug, strlen( $expanded ) );
	} else {
		$post_args = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $preset['home_title'],
			'post_name'    => 'home',
			'post_content' => $expanded,
		);
		if ( $has_home ) {
			$post_args['ID'] = (int) $home_obj->ID;
			$saved_id        = wp_update_post( $post_args, true );
		} else {
			$saved_id = wp_insert_post( $post_args, true );
		}

		if ( is_wp_error( $saved_id ) ) {
			$actions[] = sprintf( 'Error saving Home page: %s', $saved_id->get_error_message() );
		} else {
			update_post_meta( (int) $saved_id, '_wp_page_template', 'page-no-title' );
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', (int) $saved_id );
			$actions[] = sprintf( '%s Home page (ID %d) with template page-no-title from %s', $has_home ? 'Updated' : 'Created', (int) $saved_id, $pattern_slug );
		}
	}

	// 3. Optionally seed sample products via WooCommerce official WC_Product_Simple API (idempotent by SKU).
	if ( $seed_products ) {
		if ( ! cp_core_is_woocommerce_active() || ! class_exists( 'WC_Product_Simple' ) ) {
			$actions[] = 'Skipped sample products: WooCommerce is not active.';
		} else {
			foreach ( $preset['sample_products'] as $item ) {
				$existing_id = wc_get_product_id_by_sku( $item['sku'] );
				if ( $existing_id > 0 ) {
					$actions[] = sprintf( 'Kept existing sample product SKU %s (ID %d)', $item['sku'], $existing_id );
					continue;
				}
				if ( $dry_run ) {
					$actions[] = sprintf( '[dry-run] Would create WooCommerce product %s (%s)', $item['sku'], $item['name'] );
					continue;
				}
				$product = new WC_Product_Simple();
				$product->set_name( $item['name'] );
				$product->set_sku( $item['sku'] );
				$product->set_status( 'publish' );
				$product->set_catalog_visibility( 'visible' );
				$product->set_regular_price( $item['price'] );
				if ( ! empty( $item['sale_price'] ) ) {
					$product->set_sale_price( $item['sale_price'] );
				}
				$product->set_short_description( $item['short_desc'] );
				$product->set_description( $item['description'] );
				$product->set_manage_stock( true );
				$product->set_stock_quantity( 25 );
				$product->set_stock_status( 'instock' );
				$pid       = $product->save();
				$actions[] = sprintf( 'Created WooCommerce sample product SKU %s (ID %d)', $item['sku'], (int) $pid );
			}
		}
	}

	return array(
		'ok'      => true,
		'preset'  => $preset_key,
		'dry_run' => $dry_run,
		'actions' => $actions,
	);
}

/**
 * Register WP-Admin management screen under Tools -> Commerce Demo Importer.
 */
function cp_core_demo_register_admin_page(): void {
	add_management_page(
		__( 'Commerce Demo Importer', 'commerce-core' ),
		__( 'Commerce Demo Importer', 'commerce-core' ),
		'manage_options',
		'cp-demo-importer',
		'cp_core_demo_render_admin_page'
	);
}
add_action( 'admin_menu', 'cp_core_demo_register_admin_page' );

/**
 * Render the WP-Admin one-click Demo Importer page.
 */
function cp_core_demo_render_admin_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$report  = null;
	$presets = cp_core_demo_get_presets();

	if ( isset( $_POST['cp_demo_submit'] ) && check_admin_referer( 'cp_core_demo_import' ) ) {
		$preset_key = isset( $_POST['cp_demo_preset'] ) ? sanitize_key( wp_unslash( $_POST['cp_demo_preset'] ) ) : 'general';
		$report     = cp_core_demo_run_import(
			$preset_key,
			array(
				'force_home'    => ! empty( $_POST['cp_demo_force_home'] ),
				'seed_products' => ! empty( $_POST['cp_demo_seed_products'] ),
				'dry_run'       => false,
			)
		);
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Commerce Platform — One-Click Demo Importer', 'commerce-core' ); ?></h1>
		<p><?php esc_html_e( 'Safely initialize your storefront Home page (native editable Gutenberg blocks), Wishlist, Compare pages, and optional sample products using official WordPress & WooCommerce APIs. Existing merchant pages and products are preserved unless explicitly replaced.', 'commerce-core' ); ?></p>

		<?php if ( is_array( $report ) ) : ?>
			<div class="notice <?php echo ! empty( $report['ok'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
				<p><strong><?php esc_html_e( 'Demo Import Result:', 'commerce-core' ); ?></strong></p>
				<ul style="list-style:disc;padding-left:20px;">
					<?php foreach ( (array) ( $report['actions'] ?? array() ) as $line ) : ?>
						<li><?php echo esc_html( (string) $line ); ?></li>
					<?php endforeach; ?>
				</ul>
			</div>
		<?php endif; ?>

		<form method="post" style="max-width:680px;background:#fff;border:1px solid #dcdcde;padding:20px;margin-top:16px;">
			<?php wp_nonce_field( 'cp_core_demo_import' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cp_demo_preset"><?php esc_html_e( 'Industry Preset', 'commerce-core' ); ?></label></th>
					<td>
						<select name="cp_demo_preset" id="cp_demo_preset">
							<?php foreach ( $presets as $key => $cfg ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( (string) $cfg['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Options', 'commerce-core' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:8px;">
							<input type="checkbox" name="cp_demo_force_home" value="1" />
							<?php esc_html_e( 'Replace existing Home page layout with selected preset blocks', 'commerce-core' ); ?>
						</label>
						<label style="display:block;">
							<input type="checkbox" name="cp_demo_seed_products" value="1" />
							<?php esc_html_e( 'Seed 3 idempotent sample WooCommerce products (by SKU; never overwrites existing items)', 'commerce-core' ); ?>
						</label>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Run Demo Import', 'commerce-core' ), 'primary', 'cp_demo_submit' ); ?>
		</form>
	</div>
	<?php
}

/**
 * Register WP-CLI command: `wp cp-demo import --preset=general|fashion [--seed-products] [--force-home] [--dry-run]`.
 */
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	WP_CLI::add_command(
		'cp-demo import',
		static function ( array $args, array $assoc_args ): void {
			$preset = isset( $assoc_args['preset'] ) ? sanitize_key( (string) $assoc_args['preset'] ) : 'general';
			$report = cp_core_demo_run_import(
				$preset,
				array(
					'force_home'    => isset( $assoc_args['force-home'] ),
					'seed_products' => isset( $assoc_args['seed-products'] ),
					'dry_run'       => isset( $assoc_args['dry-run'] ),
				)
			);

			if ( empty( $report['ok'] ) ) {
				WP_CLI::error( (string) ( $report['message'] ?? 'Demo import failed.' ) );
			}

			foreach ( (array) $report['actions'] as $line ) {
				WP_CLI::log( ' - ' . $line );
			}
			WP_CLI::success( sprintf( 'Demo preset "%s" %s.', $preset, ! empty( $report['dry_run'] ) ? 'dry-run completed' : 'imported successfully' ) );
		}
	);
}
