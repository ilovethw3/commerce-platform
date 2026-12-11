<?php
/**
 * Commerce Base — Theme Setup & Pattern Categories
 *
 * @package CommerceBase
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Configure core theme features, translations, and editor styles.
 */
function cp_base_setup(): void {
	load_theme_textdomain( 'commerce-base', CP_BASE_DIR . '/languages' );

	add_theme_support( 'wp-block-styles' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'editor-styles' );
	add_editor_style( 'assets/css/base.css' );

	// Keep the pattern inserter focused on platform and child-theme patterns.
	remove_theme_support( 'core-block-patterns' );

	/**
	 * Fires after Commerce Base core theme setup completes.
	 */
	do_action( 'cp_base_after_setup' );
}
add_action( 'after_setup_theme', 'cp_base_setup' );

/**
 * Register shared block pattern categories for Commerce Base and child themes.
 */
function cp_base_register_pattern_categories(): void {
	$categories = array(
		'commerce-base-sections' => array(
			'label'       => __( 'Commerce Sections', 'commerce-base' ),
			'description' => __( 'Reusable storefront and content sections provided by Commerce Base.', 'commerce-base' ),
		),
		'commerce-base-pages'    => array(
			'label'       => __( 'Commerce Pages', 'commerce-base' ),
			'description' => __( 'Full-page layouts composed from Commerce Platform patterns.', 'commerce-base' ),
		),
	);

	if ( cp_base_is_woocommerce_active() ) {
		$categories['commerce-base-shop'] = array(
			'label'       => __( 'Commerce Shop', 'commerce-base' ),
			'description' => __( 'Product collections and category merchandising patterns.', 'commerce-base' ),
		);
	}

	/**
	 * Filter block pattern categories registered by Commerce Base.
	 *
	 * @param array<string, array<string, string>> $categories Pattern categories keyed by slug.
	 */
	$categories = apply_filters( 'cp_base_pattern_categories', $categories );

	foreach ( $categories as $slug => $properties ) {
		if ( ! WP_Block_Pattern_Categories_Registry::get_instance()->is_registered( $slug ) ) {
			register_block_pattern_category( $slug, $properties );
		}
	}
}
add_action( 'init', 'cp_base_register_pattern_categories', 9 );
