<?php
/**
 * Commerce Core — Hardened Two-Phase Demo Importer Engine
 *
 * Architecture:
 *  Phase 1 (`cp_core_demo_build_plan`): Complete read-only preflight validation & unified
 *    execution plan shared by both `--dry-run` and real execution. Predictable errors
 *    (unknown preset, missing WooCommerce when seeding products, unregistered/unexpandable
 *    home pattern, non-demo SKU conflict, `page_for_posts` collision, missing backup
 *    capability on `force_home`) abort BEFORE any write with `ok: false, status: 'failed'`.
 *  Phase 2 (`cp_core_demo_run_import`): Executes the validated plan using official WordPress
 *    and WooCommerce APIs only. Never overwrites existing Home page by default; when
 *    `force_home` is true, replaces ONLY `post_content` (and page template) while strictly
 *    preserving `post_title`, `post_name`, `post_status`, `post_author`, `_cindy_ml_*`,
 *    and SEO metadata, after ensuring a recoverable revision or independent backup exists.
 *
 * @package CommerceCore
 * @since   1.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_CORE_DEMO_PRODUCT_META', '_cp_core_demo_product' );
define( 'CP_CORE_DEMO_PRESET_META', '_cp_core_demo_preset' );
define( 'CP_CORE_DEMO_HOME_BACKUP_META', '_cp_core_demo_home_backup' );
define( 'CP_CORE_DEMO_HOME_BACKUP_OPT', 'cp_core_demo_home_backups' );

// Load built-in industry preset data definitions (registered via `cp_core_demo_presets` filter).
foreach ( array( 'general.php', 'fashion.php' ) as $cp_demo_preset_file ) {
	$cp_demo_preset_path = CP_CORE_DIR . 'includes/demo-data/' . $cp_demo_preset_file;
	if ( is_readable( $cp_demo_preset_path ) ) {
		require_once $cp_demo_preset_path;
	}
}

/**
 * Return all registered industry demo presets via public WordPress filter.
 *
 * @return array<string, array<string, mixed>>
 */
function cp_core_demo_get_presets(): array {
	/**
	 * Filter available Commerce Core demo presets.
	 *
	 * @param array<string, array<string, mixed>> $presets Keyed preset definitions.
	 */
	$presets = (array) apply_filters( 'cp_core_demo_presets', array() );

	$valid = array();
	foreach ( $presets as $key => $cfg ) {
		$clean_key = sanitize_key( (string) $key );
		if ( '' === $clean_key || ! is_array( $cfg ) || empty( $cfg['home_pattern'] ) ) {
			continue;
		}
		$valid[ $clean_key ] = $cfg;
	}

	return $valid;
}

/**
 * Recursively expand `<!-- wp:pattern {"slug":"..."} /-->` blocks into editable native Gutenberg markup.
 *
 * @param string $content Block markup.
 * @param int    $depth   Recursion guard.
 * @return string
 */
function cp_core_demo_expand_patterns( string $content, int $depth = 0 ): string {
	if ( $depth > 6 || ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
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
 * Resolve & expand a preset's home pattern with strict registration & expansion validation.
 *
 * @param string $pattern_slug Pattern slug.
 * @return array{ok: bool, content: string, error: string}
 */
function cp_core_demo_resolve_home_pattern( string $pattern_slug ): array {
	if ( '' === trim( $pattern_slug ) || ! class_exists( 'WP_Block_Patterns_Registry' ) ) {
		return array(
			'ok'      => false,
			'content' => '',
			'error'   => sprintf( 'Target home pattern "%s" cannot be resolved (pattern registry unavailable).', $pattern_slug ),
		);
	}

	$registry = WP_Block_Patterns_Registry::get_instance();
	if ( ! $registry->is_registered( $pattern_slug ) ) {
		return array(
			'ok'      => false,
			'content' => '',
			'error'   => sprintf( 'Target home pattern "%s" is not registered in the active theme.', $pattern_slug ),
		);
	}

	$raw      = sprintf( '<!-- wp:pattern {"slug":"%s"} /-->', $pattern_slug );
	$expanded = trim( cp_core_demo_expand_patterns( $raw ) );

	if ( '' === $expanded || false !== strpos( $expanded, '<!-- wp:pattern' ) ) {
		return array(
			'ok'      => false,
			'content' => '',
			'error'   => sprintf( 'Target home pattern "%s" failed to expand completely into native Gutenberg blocks.', $pattern_slug ),
		);
	}

	return array(
		'ok'      => true,
		'content' => $expanded,
		'error'   => '',
	);
}

/**
 * Check whether an existing product ID is a Demo-managed product (safe for idempotent retry)
 * vs a merchant/non-demo product (which must be treated as an SKU conflict).
 *
 * @param int $product_id Existing WooCommerce product ID.
 * @return bool
 */
function cp_core_demo_is_demo_managed_product( int $product_id ): bool {
	return '1' === (string) get_post_meta( $product_id, CP_CORE_DEMO_PRODUCT_META, true );
}

/**
 * Save an independent recoverable backup of a page's `post_content` prior to `force_home` overwrite
 * (used when WP Revisions are disabled or as an explicit safety copy).
 *
 * @param WP_Post $page Target page object.
 * @return array{ok: bool, method: string, error: string}
 */
function cp_core_demo_ensure_home_backup( WP_Post $page ): array {
	$revisions_ok = function_exists( 'wp_revisions_enabled' ) && wp_revisions_enabled( $page );

	/**
	 * Filter allowing environments/tests to signal whether backup persistence is permitted.
	 *
	 * @param bool    $can_backup   Whether backup storage is available.
	 * @param WP_Post $page         Target page.
	 * @param bool    $revisions_ok Whether WP Revisions are enabled.
	 */
	$can_backup = (bool) apply_filters( 'cp_core_demo_can_create_backup', true, $page, $revisions_ok );
	if ( ! $can_backup ) {
		return array(
			'ok'     => false,
			'method' => 'none',
			'error'  => sprintf( 'Cannot create recoverable backup for Home page #%d before force_home overwrite.', (int) $page->ID ),
		);
	}

	if ( $revisions_ok ) {
		return array(
			'ok'     => true,
			'method' => 'wp_revision',
			'error'  => '',
		);
	}

	// WP Revisions disabled -> persist independent content backup in post meta + non-autoload option & verify!
	$backup_record = array(
		'page_id'       => (int) $page->ID,
		'saved_at'      => gmdate( 'c' ),
		'post_title'    => (string) $page->post_title,
		'post_name'     => (string) $page->post_name,
		'post_content'  => (string) $page->post_content,
		'page_template' => (string) get_post_meta( (int) $page->ID, '_wp_page_template', true ),
		'checksum'      => hash( 'sha256', (string) $page->post_content ),
	);

	update_post_meta( (int) $page->ID, CP_CORE_DEMO_HOME_BACKUP_META, $backup_record );
	$stored_meta = get_post_meta( (int) $page->ID, CP_CORE_DEMO_HOME_BACKUP_META, true );

	$all_backups = get_option( CP_CORE_DEMO_HOME_BACKUP_OPT, array() );
	if ( ! is_array( $all_backups ) ) {
		$all_backups = array();
	}
	$all_backups[ (string) $page->ID ] = $backup_record;
	update_option( CP_CORE_DEMO_HOME_BACKUP_OPT, $all_backups, false );

	if ( ! is_array( $stored_meta ) || ( $stored_meta['checksum'] ?? '' ) !== $backup_record['checksum'] ) {
		return array(
			'ok'     => false,
			'method' => 'none',
			'error'  => sprintf( 'Independent content backup verification failed for Home page #%d (WP Revisions disabled).', (int) $page->ID ),
		);
	}

	return array(
		'ok'     => true,
		'method' => 'independent_backup',
		'error'  => '',
	);
}

/**
 * Phase 1: Preflight checks & unified operation plan generator shared by `--dry-run` and real import.
 * Performs ZERO business-data mutations.
 *
 * @param string               $preset_key Registered preset key.
 * @param array<string, mixed> $options    Options: force_home (bool), seed_products (bool), dry_run (bool).
 * @return array<string, mixed>
 */
function cp_core_demo_build_plan( string $preset_key, array $options = array() ): array {
	$preset_key    = sanitize_key( $preset_key );
	$force_home    = ! empty( $options['force_home'] );
	$seed_products = ! empty( $options['seed_products'] );
	$dry_run       = ! empty( $options['dry_run'] );

	$plan     = array();
	$warnings = array();
	$errors   = array();

	$presets = cp_core_demo_get_presets();
	if ( ! isset( $presets[ $preset_key ] ) ) {
		$errors[] = sprintf( 'Unknown demo preset "%s".', $preset_key );
		return array(
			'ok'            => false,
			'preset_key'    => $preset_key,
			'preset'        => null,
			'force_home'    => $force_home,
			'seed_products' => $seed_products,
			'dry_run'       => $dry_run,
			'plan'          => $plan,
			'warnings'      => $warnings,
			'errors'        => $errors,
		);
	}

	$preset = $presets[ $preset_key ];

	// 1. Plan functional module pages (module-aware via public API).
	foreach ( array( 'wishlist', 'compare' ) as $mod ) {
		if ( ! cp_core_is_module_enabled( $mod ) ) {
			$plan[] = array(
				'step'    => 'module_page',
				'module'  => $mod,
				'op'      => 'skip_disabled',
				'summary' => sprintf( 'Skipped %s page (module is disabled)', $mod ),
			);
			continue;
		}
		$preview = cp_core_ensure_module_page( $mod, true );
		$plan[]  = array(
			'step'    => 'module_page',
			'module'  => $mod,
			'op'      => (string) ( $preview['action'] ?? 'ensure' ),
			'page_id' => (int) ( $preview['page_id'] ?? 0 ),
			'summary' => (string) ( $preview['message'] ?? sprintf( 'Ensure %s page', $mod ) ),
		);
	}

	// 2. Plan static Home page & run strict identity/backup preflight checks.
	$show_on_front  = (string) get_option( 'show_on_front', 'posts' );
	$front_id       = (int) get_option( 'page_on_front', 0 );
	$posts_page_id  = (int) get_option( 'page_for_posts', 0 );
	$front_post     = $front_id > 0 ? get_post( $front_id ) : null;
	$has_valid_front = ( 'page' === $show_on_front && $front_post instanceof WP_Post && 'page' === $front_post->post_type && 'trash' !== $front_post->post_status );

	$home_target = null;
	if ( $has_valid_front ) {
		$home_target = $front_post;
	} else {
		$by_slug = get_page_by_path( 'home' );
		if ( $by_slug instanceof WP_Post && 'page' === $by_slug->post_type && 'trash' !== $by_slug->post_status ) {
			$home_target = $by_slug;
		}
	}

	// Guard: NEVER overwrite or bind the configured Blog Posts page (`page_for_posts`).
	if ( $home_target instanceof WP_Post && $posts_page_id > 0 && (int) $home_target->ID === $posts_page_id ) {
		$errors[] = sprintf(
			'Refusing to target page #%d because it is currently assigned as the Posts page (page_for_posts).',
			(int) $home_target->ID
		);
	}

	$needs_pattern = ( ! ( $home_target instanceof WP_Post ) || $force_home );
	$expanded_home = '';

	if ( $needs_pattern ) {
		$pattern_slug = (string) ( $preset['home_pattern'] ?? '' );
		$resolved     = cp_core_demo_resolve_home_pattern( $pattern_slug );
		if ( ! $resolved['ok'] ) {
			$errors[] = $resolved['error'];
		} else {
			$expanded_home = $resolved['content'];
		}
	}

	if ( $home_target instanceof WP_Post ) {
		if ( ! $force_home ) {
			// Default mode: NEVER overwrite existing page content; if static front already configured, NEVER touch show_on_front/page_on_front!
			$plan[] = array(
				'step'              => 'home_page',
				'op'                => 'keep_existing',
				'page_id'           => (int) $home_target->ID,
				'bind_static_front' => ! $has_valid_front && ( $posts_page_id <= 0 || (int) $home_target->ID !== $posts_page_id ),
				'summary'           => sprintf(
					'Keep existing Home page #%d untouched (%s)',
					(int) $home_target->ID,
					$has_valid_front ? 'static front already configured; show_on_front/page_on_front preserved' : 'existing /home/ content preserved'
				),
			);
		} else {
			// Force overwrite mode: verify recoverable backup capability in preflight!
			$revisions_ok = function_exists( 'wp_revisions_enabled' ) && wp_revisions_enabled( $home_target );
			$can_backup   = (bool) apply_filters( 'cp_core_demo_can_create_backup', true, $home_target, $revisions_ok );
			if ( ! $can_backup ) {
				$errors[] = sprintf(
					'Cannot force-overwrite Home page #%d: no recoverable backup mechanism is available.',
					(int) $home_target->ID
				);
			}
			$plan[] = array(
				'step'              => 'home_page',
				'op'                => 'force_update_content',
				'page_id'           => (int) $home_target->ID,
				'pattern_slug'      => (string) ( $preset['home_pattern'] ?? '' ),
				'content'           => $expanded_home,
				'needs_ind_backup'  => ! $revisions_ok,
				'bind_static_front' => ! $has_valid_front,
				'summary'           => sprintf(
					'Replace ONLY post_content of Home page #%d with %s (%d bytes; preserving title/slug/status/author/_cindy_ml_*/SEO meta; backup=%s)',
					(int) $home_target->ID,
					(string) ( $preset['home_pattern'] ?? '' ),
					strlen( $expanded_home ),
					$revisions_ok ? 'wp_revision' : 'independent_backup'
				),
			);
		}
	} else {
		$plan[] = array(
			'step'         => 'home_page',
			'op'           => 'create_new',
			'pattern_slug' => (string) ( $preset['home_pattern'] ?? '' ),
			'title'        => (string) ( $preset['home_title'] ?? __( 'Home', 'commerce-core' ) ),
			'content'      => $expanded_home,
			'summary'      => sprintf(
				'Create new static Home page with expanded pattern %s (%d bytes, template page-no-title)',
				(string) ( $preset['home_pattern'] ?? '' ),
				strlen( $expanded_home )
			),
		);
	}

	// 3. Plan optional sample products & check WooCommerce availability + SKU conflicts BEFORE any write.
	if ( $seed_products ) {
		if ( ! cp_core_is_woocommerce_active() || ! class_exists( 'WC_Product_Simple' ) ) {
			$errors[] = 'Cannot seed sample products because WooCommerce is not active.';
		} else {
			$sample_products = isset( $preset['sample_products'] ) && is_array( $preset['sample_products'] ) ? $preset['sample_products'] : array();
			$seen_skus       = array();

			foreach ( $sample_products as $item ) {
				$sku = isset( $item['sku'] ) ? trim( (string) $item['sku'] ) : '';
				if ( '' === $sku ) {
					$errors[] = 'Preset contains a sample product with an empty SKU.';
					continue;
				}
				if ( isset( $seen_skus[ $sku ] ) ) {
					$errors[] = sprintf( 'Duplicate sample product SKU "%s" in preset "%s".', $sku, $preset_key );
					continue;
				}
				$seen_skus[ $sku ] = true;

				$existing_id = (int) wc_get_product_id_by_sku( $sku );
				if ( $existing_id > 0 ) {
					if ( cp_core_demo_is_demo_managed_product( $existing_id ) ) {
						$plan[] = array(
							'step'       => 'sample_product',
							'op'         => 'keep_existing_demo',
							'sku'        => $sku,
							'product_id' => $existing_id,
							'summary'    => sprintf( 'Keep existing demo product SKU %s (ID %d)', $sku, $existing_id ),
						);
					} else {
						$errors[] = sprintf(
							'SKU conflict detected: non-demo product #%d already uses SKU "%s". Aborting before writing any data.',
							$existing_id,
							$sku
						);
					}
				} else {
					$plan[] = array(
						'step'    => 'sample_product',
						'op'      => 'create_product',
						'sku'     => $sku,
						'item'    => $item,
						'summary' => sprintf( 'Create WooCommerce sample product SKU %s (%s)', $sku, (string) ( $item['name'] ?? '' ) ),
					);
				}
			}
		}
	}

	return array(
		'ok'            => empty( $errors ),
		'preset_key'    => $preset_key,
		'preset'        => $preset,
		'force_home'    => $force_home,
		'seed_products' => $seed_products,
		'dry_run'       => $dry_run,
		'plan'          => $plan,
		'warnings'      => $warnings,
		'errors'        => $errors,
	);
}

/**
 * Phase 2: Execute an idempotent two-phase demo preset import using official WP & WC APIs.
 *
 * Return contract:
 *  - `ok` (bool): true ONLY when zero errors occurred (status === 'success')
 *  - `status` ('success' | 'partial_failure' | 'failed')
 *  - `actions` (string[]), `warnings` (string[]), `errors` (string[])
 *  - `created_ids` (array{pages: int[], products: int[]})
 *
 * @param string               $preset_key Registered preset key.
 * @param array<string, mixed> $options    Optional flags: force_home, seed_products, dry_run.
 * @return array<string, mixed>
 */
function cp_core_demo_run_import( string $preset_key, array $options = array() ): array {
	$built   = cp_core_demo_build_plan( $preset_key, $options );
	$dry_run = ! empty( $built['dry_run'] );

	$actions     = array();
	$warnings    = (array) $built['warnings'];
	$errors      = (array) $built['errors'];
	$created_ids = array(
		'pages'    => array(),
		'products' => array(),
	);

	// Phase 1 preflight failure -> abort BEFORE writing any business data!
	if ( ! $built['ok'] ) {
		return array(
			'ok'          => false,
			'status'      => 'failed',
			'preset'      => $built['preset_key'],
			'dry_run'     => $dry_run,
			'message'     => implode( '; ', $errors ),
			'plan'        => $built['plan'],
			'actions'     => $actions,
			'warnings'    => $warnings,
			'errors'      => $errors,
			'created_ids' => $created_ids,
		);
	}

	// Dry-run returns the exact validated plan without writing anything.
	if ( $dry_run ) {
		foreach ( $built['plan'] as $step ) {
			$actions[] = '[dry-run] ' . (string) $step['summary'];
		}
		return array(
			'ok'          => true,
			'status'      => 'success',
			'preset'      => $built['preset_key'],
			'dry_run'     => true,
			'message'     => sprintf( 'Dry-run preflight passed for preset "%s".', $built['preset_key'] ),
			'plan'        => $built['plan'],
			'actions'     => $actions,
			'warnings'    => $warnings,
			'errors'      => array(),
			'created_ids' => $created_ids,
		);
	}

	$succeeded_writes = 0;

	foreach ( $built['plan'] as $step ) {
		$stype = (string) ( $step['step'] ?? '' );
		$op    = (string) ( $step['op'] ?? '' );

		if ( 'module_page' === $stype ) {
			if ( 'skip_disabled' === $op ) {
				$actions[] = (string) $step['summary'];
				continue;
			}
			$mod = (string) $step['module'];
			$res = cp_core_ensure_module_page( $mod, false );
			if ( empty( $res['ok'] ) ) {
				$errors[] = (string) ( $res['message'] ?? sprintf( 'Failed to ensure %s page.', $mod ) );
			} else {
				$actions[] = (string) $res['message'];
				if ( 'created' === ( $res['action'] ?? '' ) && ! empty( $res['page_id'] ) ) {
					$created_ids['pages'][] = (int) $res['page_id'];
					$succeeded_writes++;
				}
			}
			continue;
		}

		if ( 'home_page' === $stype ) {
			if ( 'keep_existing' === $op ) {
				$hid = (int) $step['page_id'];
				if ( ! empty( $step['bind_static_front'] ) ) {
					update_option( 'show_on_front', 'page' );
					update_option( 'page_on_front', $hid );
					$actions[] = sprintf( 'Bound existing Home page #%d as static front without altering content', $hid );
					$succeeded_writes++;
				} else {
					$actions[] = (string) $step['summary'];
				}
				continue;
			}

			if ( 'force_update_content' === $op ) {
				$hid      = (int) $step['page_id'];
				$page_obj = get_post( $hid );
				if ( ! ( $page_obj instanceof WP_Post ) ) {
					$errors[] = sprintf( 'Home page #%d no longer exists.', $hid );
					continue;
				}

				$backup = cp_core_demo_ensure_home_backup( $page_obj );
				if ( ! $backup['ok'] ) {
					$errors[] = $backup['error'];
					continue;
				}

				// Strictly update ONLY post_content: preserves post_title, post_name, post_status,
				// post_author, _cindy_ml_* multilingual meta, and SEO meta untouched!
				$saved_id = wp_update_post(
					array(
						'ID'           => $hid,
						'post_content' => wp_slash( (string) $step['content'] ),
					),
					true
				);

				if ( is_wp_error( $saved_id ) ) {
					$errors[] = sprintf( 'Error updating Home page #%d: %s', $hid, $saved_id->get_error_message() );
				} else {
					update_post_meta( $hid, '_wp_page_template', 'page-no-title' );
					if ( ! empty( $step['bind_static_front'] ) ) {
						update_option( 'show_on_front', 'page' );
						update_option( 'page_on_front', $hid );
					}
					$actions[] = sprintf(
						'Updated post_content of Home page #%d from %s (identity/meta preserved; backup=%s)',
						$hid,
						(string) $step['pattern_slug'],
						$backup['method']
					);
					$succeeded_writes++;
				}
				continue;
			}

			if ( 'create_new' === $op ) {
				$saved_id = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_title'   => (string) $step['title'],
						'post_name'    => 'home',
						'post_content' => wp_slash( (string) $step['content'] ),
					),
					true
				);

				if ( is_wp_error( $saved_id ) ) {
					$errors[] = sprintf( 'Error creating Home page: %s', $saved_id->get_error_message() );
				} else {
					$saved_id = (int) $saved_id;
					update_post_meta( $saved_id, '_wp_page_template', 'page-no-title' );
					update_option( 'show_on_front', 'page' );
					update_option( 'page_on_front', $saved_id );
					$created_ids['pages'][] = $saved_id;
					$actions[]              = sprintf( 'Created Home page #%d with template page-no-title from %s', $saved_id, (string) $step['pattern_slug'] );
					$succeeded_writes++;
				}
				continue;
			}
		}

		if ( 'sample_product' === $stype ) {
			if ( 'keep_existing_demo' === $op ) {
				$actions[] = (string) $step['summary'];
				continue;
			}
			if ( 'create_product' === $op ) {
				$item = (array) $step['item'];
				try {
					$product = new WC_Product_Simple();
					$product->set_name( (string) $item['name'] );
					$product->set_sku( (string) $item['sku'] );
					$product->set_status( 'publish' );
					$product->set_catalog_visibility( 'visible' );
					$product->set_regular_price( (string) $item['price'] );
					if ( ! empty( $item['sale_price'] ) ) {
						$product->set_sale_price( (string) $item['sale_price'] );
					}
					$product->set_short_description( (string) ( $item['short_desc'] ?? '' ) );
					$product->set_description( (string) ( $item['description'] ?? '' ) );
					$product->set_manage_stock( true );
					$product->set_stock_quantity( 25 );
					$product->set_stock_status( 'instock' );
					$pid = (int) $product->save();

					if ( $pid <= 0 ) {
						$errors[] = sprintf( 'Failed to save sample product SKU %s.', (string) $item['sku'] );
					} else {
						update_post_meta( $pid, CP_CORE_DEMO_PRODUCT_META, '1' );
						update_post_meta( $pid, CP_CORE_DEMO_PRESET_META, $built['preset_key'] );
						$created_ids['products'][] = $pid;
						$actions[]                 = sprintf( 'Created WooCommerce sample product SKU %s (ID %d)', (string) $item['sku'], $pid );
						$succeeded_writes++;
					}
				} catch ( Throwable $e ) {
					$errors[] = sprintf( 'Error creating sample product SKU %s: %s', (string) $item['sku'], $e->getMessage() );
				}
			}
		}
	}

	$has_errors = ! empty( $errors );
	$status     = 'success';
	if ( $has_errors ) {
		$status = ( $succeeded_writes > 0 ) ? 'partial_failure' : 'failed';
	}

	return array(
		'ok'          => ! $has_errors,
		'status'      => $status,
		'preset'      => $built['preset_key'],
		'dry_run'     => false,
		'message'     => $has_errors ? implode( '; ', $errors ) : sprintf( 'Demo preset "%s" imported successfully.', $built['preset_key'] ),
		'plan'        => $built['plan'],
		'actions'     => $actions,
		'warnings'    => $warnings,
		'errors'      => $errors,
		'created_ids' => $created_ids,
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
				'dry_run'       => ! empty( $_POST['cp_demo_dry_run'] ),
			)
		);
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Commerce Platform — One-Click Demo Importer', 'commerce-core' ); ?></h1>
		<p><?php esc_html_e( 'Two-phase preflight importer using official WordPress & WooCommerce APIs. Existing Home page content and page identity (title, slug, status, author, multilingual and SEO metadata) are strictly protected.', 'commerce-core' ); ?></p>

		<?php if ( is_array( $report ) ) :
			$notice_class = ! empty( $report['ok'] ) ? 'notice-success' : 'notice-error';
			?>
			<div class="notice <?php echo esc_attr( $notice_class ); ?> is-dismissible">
				<p>
					<strong><?php esc_html_e( 'Demo Import Result:', 'commerce-core' ); ?></strong>
					<code><?php echo esc_html( (string) ( $report['status'] ?? 'unknown' ) ); ?></code>
				</p>
				<?php if ( ! empty( $report['errors'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Errors:', 'commerce-core' ); ?></strong></p>
					<ul style="list-style:disc;padding-left:20px;">
						<?php foreach ( (array) $report['errors'] as $err ) : ?>
							<li><?php echo esc_html( (string) $err ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( ! empty( $report['warnings'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Warnings:', 'commerce-core' ); ?></strong></p>
					<ul style="list-style:disc;padding-left:20px;">
						<?php foreach ( (array) $report['warnings'] as $warn ) : ?>
							<li><?php echo esc_html( (string) $warn ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
				<?php if ( ! empty( $report['actions'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Actions:', 'commerce-core' ); ?></strong></p>
					<ul style="list-style:disc;padding-left:20px;">
						<?php foreach ( (array) $report['actions'] as $line ) : ?>
							<li><?php echo esc_html( (string) $line ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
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
								<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( (string) ( $cfg['label'] ?? $key ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Options', 'commerce-core' ); ?></th>
					<td>
						<label style="display:block;margin-bottom:8px;">
							<input type="checkbox" name="cp_demo_force_home" value="1" />
							<?php esc_html_e( 'Replace existing Home page layout (post_content ONLY; preserves title, slug, status, author, multilingual & SEO meta with backup)', 'commerce-core' ); ?>
						</label>
						<label style="display:block;margin-bottom:8px;">
							<input type="checkbox" name="cp_demo_seed_products" value="1" />
							<?php esc_html_e( 'Seed idempotent sample WooCommerce products (aborts in preflight if a non-demo SKU conflict exists)', 'commerce-core' ); ?>
						</label>
						<label style="display:block;">
							<input type="checkbox" name="cp_demo_dry_run" value="1" />
							<?php esc_html_e( 'Dry-run preview (run full preflight and inspect plan without writing to database)', 'commerce-core' ); ?>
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
 * Register WP-CLI command: `wp cp-demo import --preset=<key> [--seed-products] [--force-home] [--dry-run]`.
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

			foreach ( (array) ( $report['actions'] ?? array() ) as $line ) {
				WP_CLI::log( ' - ' . $line );
			}
			foreach ( (array) ( $report['warnings'] ?? array() ) as $warn ) {
				WP_CLI::warning( (string) $warn );
			}

			if ( empty( $report['ok'] ) ) {
				foreach ( (array) ( $report['errors'] ?? array() ) as $err ) {
					WP_CLI::log( ' [ERROR] ' . $err );
				}
				WP_CLI::error(
					sprintf(
						'Demo import %s (status=%s): %s',
						! empty( $report['dry_run'] ) ? 'dry-run failed' : 'failed',
						(string) ( $report['status'] ?? 'failed' ),
						(string) ( $report['message'] ?? 'Unknown error.' )
					)
				);
			}

			WP_CLI::success( sprintf( 'Demo preset "%s" %s (status=%s).', $preset, ! empty( $report['dry_run'] ) ? 'dry-run completed' : 'imported successfully', (string) $report['status'] ) );
		}
	);
}
