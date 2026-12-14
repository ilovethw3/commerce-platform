<?php
/**
 * Commerce Core — Persistent Settings, Module State & Lifecycle Migration
 *
 * Manages schema-versioned configuration (`cp_core_settings`), installed version
 * tracking (`cp_core_installed_version`, `cp_core_settings_version`), idempotent
 * migrations across fresh install / file-overwrite upgrade / reactivate, and
 * WP-Admin settings & functional page management UI.
 *
 * @package CommerceCore
 * @since   1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_CORE_OPT_INSTALLED_VERSION', 'cp_core_installed_version' );
define( 'CP_CORE_OPT_SETTINGS_VERSION', 'cp_core_settings_version' );
define( 'CP_CORE_OPT_SETTINGS', 'cp_core_settings' );
define( 'CP_CORE_SETTINGS_SCHEMA_VERSION', 1 );

/**
 * Supported optional module keys.
 *
 * @return string[]
 */
function cp_core_supported_modules(): array {
	return array( 'wishlist', 'compare', 'shipping' );
}

/**
 * Default Commerce Core settings schema for fresh installations.
 *
 * Fresh install enables wishlist & compare, and disables shipping (Prefer Free Shipping).
 *
 * @return array<string, mixed>
 */
function cp_core_default_settings(): array {
	return array(
		'schema_version'           => CP_CORE_SETTINGS_SCHEMA_VERSION,
		'modules'                  => array(
			'wishlist' => true,
			'compare'  => true,
			'shipping' => false,
		),
		'pages'                    => array(
			'wishlist' => 0,
			'compare'  => 0,
		),
		'migration_notice_pending' => false,
	);
}

/**
 * Normalize an arbitrary settings array against the canonical schema.
 *
 * @param mixed $raw Raw option value.
 * @return array<string, mixed>
 */
function cp_core_normalize_settings( $raw ): array {
	$defaults = cp_core_default_settings();
	if ( ! is_array( $raw ) ) {
		return $defaults;
	}

	$modules = $defaults['modules'];
	if ( isset( $raw['modules'] ) && is_array( $raw['modules'] ) ) {
		foreach ( cp_core_supported_modules() as $mod ) {
			if ( array_key_exists( $mod, $raw['modules'] ) ) {
				$modules[ $mod ] = (bool) $raw['modules'][ $mod ];
			}
		}
	}

	$pages = $defaults['pages'];
	if ( isset( $raw['pages'] ) && is_array( $raw['pages'] ) ) {
		foreach ( array( 'wishlist', 'compare' ) as $pmod ) {
			if ( array_key_exists( $pmod, $raw['pages'] ) ) {
				$pages[ $pmod ] = absint( $raw['pages'][ $pmod ] );
			}
		}
	}

	return array(
		'schema_version'           => CP_CORE_SETTINGS_SCHEMA_VERSION,
		'modules'                  => $modules,
		'pages'                    => $pages,
		'migration_notice_pending' => ! empty( $raw['migration_notice_pending'] ),
	);
}

/**
 * Retrieve normalized Commerce Core settings (read-only).
 *
 * @return array<string, mixed>
 */
function cp_core_get_settings(): array {
	$raw = get_option( CP_CORE_OPT_SETTINGS, null );
	return cp_core_normalize_settings( $raw );
}

/**
 * Public API: check whether a Commerce Core module is currently enabled.
 *
 * @param string $module Module key: 'wishlist' | 'compare' | 'shipping'.
 * @return bool
 */
function cp_core_is_module_enabled( string $module ): bool {
	$module = sanitize_key( $module );
	if ( ! in_array( $module, cp_core_supported_modules(), true ) ) {
		return false;
	}
	$settings = cp_core_get_settings();
	$enabled  = ! empty( $settings['modules'][ $module ] );

	/**
	 * Filter effective enabled state of a Commerce Core module.
	 *
	 * @param bool   $enabled Current enabled state.
	 * @param string $module  Module key.
	 */
	return (bool) apply_filters( 'cp_core_is_module_enabled', $enabled, $module );
}

/**
 * Persist updated Commerce Core settings cleanly via WordPress Options API.
 *
 * @param array<string, mixed> $new_settings Settings payload.
 * @return bool
 */
function cp_core_update_settings( array $new_settings ): bool {
	$normalized = cp_core_normalize_settings( $new_settings );
	update_option( CP_CORE_OPT_SETTINGS, $normalized, true );
	update_option( CP_CORE_OPT_SETTINGS_VERSION, CP_CORE_SETTINGS_SCHEMA_VERSION, true );
	return true;
}

/**
 * Read-only lookup for an existing published page containing a specific shortcode.
 * Used exclusively during initial migration from pre-1.3.0 installs; never modifies pages.
 *
 * @param string $shortcode Shortcode tag without brackets (e.g. 'cp_wishlist').
 * @return int Page ID or 0 if not found.
 */
function cp_core_find_legacy_shortcode_page_id( string $shortcode ): int {
	$needle = '[' . $shortcode;
	$pages  = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 50,
			'orderby'        => 'ID',
			'order'          => 'ASC',
		)
	);
	foreach ( $pages as $page ) {
		if ( $page instanceof WP_Post && false !== strpos( (string) $page->post_content, $needle ) ) {
			return (int) $page->ID;
		}
	}
	return 0;
}

/**
 * Detect whether the current site is upgrading from a pre-1.3.0 version
 * (where shipping preference lived in Commerce Base and cp_core_settings did not exist).
 *
 * @return bool
 */
function cp_core_detect_legacy_upgrade(): bool {
	$prev_version = (string) get_option( CP_CORE_OPT_INSTALLED_VERSION, '' );
	if ( '' !== $prev_version && version_compare( $prev_version, '1.3.0', '<' ) ) {
		return true;
	}

	// Detect pre-1.3.0 file-overwrite upgrade where installed_version was never recorded yet.
	if ( '' === $prev_version && false === get_option( CP_CORE_OPT_SETTINGS, false ) ) {
		if ( cp_core_find_legacy_shortcode_page_id( 'cp_wishlist' ) > 0 || cp_core_find_legacy_shortcode_page_id( 'cp_compare' ) > 0 ) {
			return true;
		}
		$users_with_wl = get_users(
			array(
				'meta_key' => '_cp_core_wishlist_ids',
				'number'   => 1,
				'fields'   => 'ID',
			)
		);
		if ( ! empty( $users_with_wl ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Idempotent lifecycle migration covering:
 *  1. Fresh install (defaults: wishlist=on, compare=on, shipping=off)
 *  2. File-overwrite upgrade (runs on plugins_loaded, never relies solely on activation hook)
 *  3. Deactivate + reactivate (preserves all admin toggles & page bindings)
 *
 * Existing admin settings ALWAYS win. Legacy upgrades without reliable shipping-preference
 * records NEVER silently guess `shipping=true`; instead they keep `shipping=false` and
 * surface an explicit WP-Admin confirmation prompt.
 *
 * @param bool $is_activation Whether triggered from plugin activation hook.
 */
function cp_core_maybe_migrate( bool $is_activation = false ): void {
	$installed_ver = (string) get_option( CP_CORE_OPT_INSTALLED_VERSION, '' );
	$settings_ver  = (int) get_option( CP_CORE_OPT_SETTINGS_VERSION, 0 );
	$existing      = get_option( CP_CORE_OPT_SETTINGS, false );

	if (
		! $is_activation
		&& CP_CORE_VERSION === $installed_ver
		&& CP_CORE_SETTINGS_SCHEMA_VERSION === $settings_ver
		&& is_array( $existing )
	) {
		return;
	}

	if ( is_array( $existing ) ) {
		// Existing admin configuration takes strict priority: preserve every saved toggle & page ID.
		$normalized = cp_core_normalize_settings( $existing );
		update_option( CP_CORE_OPT_SETTINGS, $normalized, true );
		update_option( CP_CORE_OPT_SETTINGS_VERSION, CP_CORE_SETTINGS_SCHEMA_VERSION, true );
		update_option( CP_CORE_OPT_INSTALLED_VERSION, CP_CORE_VERSION, true );
		return;
	}

	$defaults  = cp_core_default_settings();
	$is_legacy = cp_core_detect_legacy_upgrade();

	if ( $is_legacy ) {
		// Do not silently guess shipping=true; keep false and request explicit admin confirmation.
		$defaults['modules']['shipping']      = false;
		$defaults['migration_notice_pending'] = true;

		$wl_page_id = cp_core_find_legacy_shortcode_page_id( 'cp_wishlist' );
		if ( $wl_page_id > 0 ) {
			$defaults['pages']['wishlist'] = $wl_page_id;
		}
		$cp_page_id = cp_core_find_legacy_shortcode_page_id( 'cp_compare' );
		if ( $cp_page_id > 0 ) {
			$defaults['pages']['compare'] = $cp_page_id;
		}
	}

	update_option( CP_CORE_OPT_SETTINGS, $defaults, true );
	update_option( CP_CORE_OPT_SETTINGS_VERSION, CP_CORE_SETTINGS_SCHEMA_VERSION, true );
	update_option( CP_CORE_OPT_INSTALLED_VERSION, CP_CORE_VERSION, true );
}

/**
 * Plugin activation callback.
 */
function cp_core_on_activate(): void {
	cp_core_maybe_migrate( true );
}

/**
 * Register WP-Admin settings page under Settings -> Commerce Core.
 */
function cp_core_register_settings_page(): void {
	add_options_page(
		__( 'Commerce Core Settings', 'commerce-core' ),
		__( 'Commerce Core', 'commerce-core' ),
		'manage_options',
		'commerce-core-settings',
		'cp_core_render_settings_page'
	);
}
add_action( 'admin_menu', 'cp_core_register_settings_page' );

/**
 * Display explicit upgrade confirmation notice when migrating from pre-1.3.0 installs.
 */
function cp_core_render_migration_admin_notice(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$settings = cp_core_get_settings();
	if ( empty( $settings['migration_notice_pending'] ) ) {
		return;
	}
	$settings_url = admin_url( 'options-general.php?page=commerce-core-settings' );
	?>
	<div class="notice notice-warning">
		<p>
			<strong><?php esc_html_e( 'Commerce Core Upgrade Notice:', 'commerce-core' ); ?></strong>
			<?php esc_html_e( 'Prefer Free Shipping has been migrated out of Commerce Base into Commerce Core (disabled by default to avoid unintended checkout changes). Please confirm your preferred setting in Commerce Core Settings.', 'commerce-core' ); ?>
			<a href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Review Commerce Core Settings', 'commerce-core' ); ?></a>
		</p>
	</div>
	<?php
}
add_action( 'admin_notices', 'cp_core_render_migration_admin_notice' );

/**
 * Render the WP-Admin Settings -> Commerce Core screen.
 */
function cp_core_render_settings_page(): void {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$notice_msg  = '';
	$notice_type = 'success';
	$settings    = cp_core_get_settings();

	if ( isset( $_POST['cp_core_action'] ) && check_admin_referer( 'cp_core_settings_save', 'cp_core_settings_nonce' ) ) {
		$action = sanitize_key( wp_unslash( $_POST['cp_core_action'] ) );

		if ( 'save_settings' === $action ) {
			$settings['modules']                  = array(
				'wishlist' => ! empty( $_POST['cp_core_mod_wishlist'] ),
				'compare'  => ! empty( $_POST['cp_core_mod_compare'] ),
				'shipping' => ! empty( $_POST['cp_core_mod_shipping'] ),
			);
			$settings['pages']                    = array(
				'wishlist' => isset( $_POST['cp_core_page_wishlist'] ) ? absint( wp_unslash( $_POST['cp_core_page_wishlist'] ) ) : 0,
				'compare'  => isset( $_POST['cp_core_page_compare'] ) ? absint( wp_unslash( $_POST['cp_core_page_compare'] ) ) : 0,
			);
			$settings['migration_notice_pending'] = false;
			cp_core_update_settings( $settings );
			$notice_msg = __( 'Commerce Core settings saved.', 'commerce-core' );
		} elseif ( 'migration_enable_shipping' === $action ) {
			$settings['modules']['shipping']      = true;
			$settings['migration_notice_pending'] = false;
			cp_core_update_settings( $settings );
			$notice_msg = __( 'Prefer Free Shipping module enabled and migration confirmed.', 'commerce-core' );
		} elseif ( 'migration_dismiss' === $action ) {
			$settings['migration_notice_pending'] = false;
			cp_core_update_settings( $settings );
			$notice_msg = __( 'Migration confirmed. Prefer Free Shipping remains disabled.', 'commerce-core' );
		} elseif ( 'create_page_wishlist' === $action || 'create_page_compare' === $action ) {
			$target_mod = ( 'create_page_wishlist' === $action ) ? 'wishlist' : 'compare';
			$res        = cp_core_ensure_module_page( $target_mod, false );
			$settings   = cp_core_get_settings();
			if ( ! empty( $res['ok'] ) ) {
				$notice_msg = (string) $res['message'];
			} else {
				$notice_type = 'error';
				$notice_msg  = (string) ( $res['message'] ?? __( 'Failed to create functional page.', 'commerce-core' ) );
			}
		}
	}

	$settings = cp_core_get_settings();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Commerce Core Settings', 'commerce-core' ); ?></h1>

		<?php if ( '' !== $notice_msg ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice_type ); ?> is-dismissible"><p><?php echo esc_html( $notice_msg ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! empty( $settings['migration_notice_pending'] ) ) : ?>
			<div style="background:#fff8e5;border:1px solid #dba617;border-radius:6px;padding:16px;margin:16px 0;max-width:780px;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Shipping Policy Migration Confirmation', 'commerce-core' ); ?></h3>
				<p><?php esc_html_e( 'Free Shipping preference has moved from Commerce Base into the optional Commerce Core Shipping module. Please choose whether to enable it on this store:', 'commerce-core' ); ?></p>
				<form method="post" style="display:inline-block;margin-right:10px;">
					<?php wp_nonce_field( 'cp_core_settings_save', 'cp_core_settings_nonce' ); ?>
					<input type="hidden" name="cp_core_action" value="migration_enable_shipping" />
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Enable Prefer Free Shipping', 'commerce-core' ); ?></button>
				</form>
				<form method="post" style="display:inline-block;">
					<?php wp_nonce_field( 'cp_core_settings_save', 'cp_core_settings_nonce' ); ?>
					<input type="hidden" name="cp_core_action" value="migration_dismiss" />
					<button type="submit" class="button"><?php esc_html_e( 'Keep Disabled & Dismiss', 'commerce-core' ); ?></button>
				</form>
			</div>
		<?php endif; ?>

		<form method="post" style="max-width:780px;background:#fff;border:1px solid #dcdcde;padding:20px;margin-top:16px;">
			<?php wp_nonce_field( 'cp_core_settings_save', 'cp_core_settings_nonce' ); ?>
			<input type="hidden" name="cp_core_action" value="save_settings" />

			<h2><?php esc_html_e( 'Modules', 'commerce-core' ); ?></h2>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><?php esc_html_e( 'Wishlist Module', 'commerce-core' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="cp_core_mod_wishlist" value="1" <?php checked( ! empty( $settings['modules']['wishlist'] ) ); ?> />
							<?php esc_html_e( 'Enable customer Wishlist buttons, REST API, and [cp_wishlist] shortcode.', 'commerce-core' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Compare Module', 'commerce-core' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="cp_core_mod_compare" value="1" <?php checked( ! empty( $settings['modules']['compare'] ) ); ?> />
							<?php esc_html_e( 'Enable Product Comparison buttons, floating tray, REST API, and [cp_compare] shortcode.', 'commerce-core' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Shipping Policy (Prefer Free Shipping)', 'commerce-core' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="cp_core_mod_shipping" value="1" <?php checked( ! empty( $settings['modules']['shipping'] ) ); ?> />
							<?php esc_html_e( 'Prioritize eligible WooCommerce Free Shipping rates at checkout while respecting explicit paid choices.', 'commerce-core' ); ?>
						</label>
					</td>
				</tr>
			</table>

			<h2><?php esc_html_e( 'Functional Pages (Page ID Binding)', 'commerce-core' ); ?></h2>
			<p class="description"><?php esc_html_e( 'Bind existing WordPress pages containing [cp_wishlist] or [cp_compare], or create dedicated pages without overwriting existing user pages.', 'commerce-core' ); ?></p>
			<table class="form-table" role="presentation">
				<?php foreach ( array( 'wishlist' => __( 'Wishlist Page', 'commerce-core' ), 'compare' => __( 'Compare Page', 'commerce-core' ) ) as $pmod => $plabel ) :
					$bound_id   = (int) ( $settings['pages'][ $pmod ] ?? 0 );
					$active_id  = cp_core_get_module_page_id( $pmod );
					$active_url = cp_core_get_module_page_url( $pmod );
					?>
					<tr>
						<th scope="row"><label for="cp_core_page_<?php echo esc_attr( $pmod ); ?>"><?php echo esc_html( $plabel ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'cp_core_page_' . $pmod,
									'id'                => 'cp_core_page_' . $pmod,
									'selected'          => $bound_id,
									'show_option_none'  => __( '— Unbound (hide storefront links) —', 'commerce-core' ),
									'option_none_value' => '0',
									'post_status'       => array( 'publish', 'draft', 'private' ),
								)
							);
							?>
							<?php if ( $active_id > 0 && '' !== $active_url ) : ?>
								<p class="description">
									<?php echo esc_html( sprintf( __( 'Active URL (ID #%d):', 'commerce-core' ), $active_id ) ); ?>
									<a href="<?php echo esc_url( $active_url ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $active_url ); ?></a>
								</p>
							<?php elseif ( $bound_id > 0 ) : ?>
								<p class="description" style="color:#b32d2e;">
									<?php echo esc_html( sprintf( __( 'Bound page #%d is missing or not published. Storefront links are hidden until resolved.', 'commerce-core' ), $bound_id ) ); ?>
								</p>
							<?php else : ?>
								<p class="description"><?php esc_html_e( 'Not bound yet. Storefront navigation links for this module stay hidden until bound.', 'commerce-core' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</table>

			<?php submit_button( __( 'Save Settings', 'commerce-core' ) ); ?>
		</form>

		<div style="max-width:780px;background:#fff;border:1px solid #dcdcde;padding:16px 20px;margin-top:16px;">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Quick Page Provisioning (Safe — Never Overwrites Existing Pages)', 'commerce-core' ); ?></h3>
			<form method="post" style="display:inline-block;margin-right:10px;">
				<?php wp_nonce_field( 'cp_core_settings_save', 'cp_core_settings_nonce' ); ?>
				<input type="hidden" name="cp_core_action" value="create_page_wishlist" />
				<button type="submit" class="button"><?php esc_html_e( 'Ensure Wishlist Page', 'commerce-core' ); ?></button>
			</form>
			<form method="post" style="display:inline-block;">
				<?php wp_nonce_field( 'cp_core_settings_save', 'cp_core_settings_nonce' ); ?>
				<input type="hidden" name="cp_core_action" value="create_page_compare" />
				<button type="submit" class="button"><?php esc_html_e( 'Ensure Compare Page', 'commerce-core' ); ?></button>
			</form>
		</div>
	</div>
	<?php
}
