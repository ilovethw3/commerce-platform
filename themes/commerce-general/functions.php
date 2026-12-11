<?php
/**
 * Commerce General — Child Theme Bootstrap
 *
 * Extends Commerce Base cleanly using cp_general_ prefixes and
 * get_stylesheet_directory*() for child theme assets.
 *
 * @package CommerceGeneral
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_GENERAL_VERSION', '1.0.0' );
define( 'CP_GENERAL_DIR', get_stylesheet_directory() );
define( 'CP_GENERAL_URI', get_stylesheet_directory_uri() );

/**
 * Load child theme translations and editor styles.
 */
function cp_general_setup(): void {
	load_child_theme_textdomain( 'commerce-general', CP_GENERAL_DIR . '/languages' );
	add_editor_style( 'assets/css/general.css' );
}
add_action( 'after_setup_theme', 'cp_general_setup', 20 );

/**
 * Register Commerce General brand pattern category via parent theme filter.
 *
 * @param array<string, array<string, string>> $categories Registered pattern categories.
 * @return array<string, array<string, string>>
 */
function cp_general_pattern_categories( array $categories ): array {
	$categories['commerce-general'] = array(
		'label'       => __( 'Commerce General', 'commerce-general' ),
		'description' => __( 'Homepage compositions and brand showcase sections for Commerce General.', 'commerce-general' ),
	);

	return $categories;
}
add_filter( 'cp_base_pattern_categories', 'cp_general_pattern_categories' );

/**
 * Enqueue lightweight child theme visual polish stylesheet.
 */
function cp_general_enqueue_assets(): void {
	$css_file = CP_GENERAL_DIR . '/assets/css/general.css';
	$version  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : CP_GENERAL_VERSION;

	wp_enqueue_style(
		'cp-general-styles',
		CP_GENERAL_URI . '/assets/css/general.css',
		array( 'cp-base-styles' ),
		$version
	);
}
add_action( 'wp_enqueue_scripts', 'cp_general_enqueue_assets', 30 );

/**
 * Register Commerce General exclusive brand phrases via public dictionary filter.
 *
 * @param array<string, string> $phrases Existing registered phrases.
 * @param string                $lang    Target language code ('es' or 'zh').
 * @return array<string, string>
 */
function cp_general_register_multilang_phrases( array $phrases, string $lang ): array {
	$catalog = array(
		'es' => array(
			'100% Curated'                                                                 => '100% Seleccionado',
			'Handpicked everyday essentials vetted for comfort, utility, and longevity.'   => 'Esenciales diarios seleccionados por su confort, utilidad y durabilidad.',
			'48h Dispatch'                                                                 => 'Despacho en 48h',
			'Fast fulfillment with protective packaging and live carrier tracking.'        => 'Preparación rápida con empaque protector y seguimiento en tiempo real.',
			'30-Day Guarantee'                                                             => 'Garantía de 30 Días',
			'Simple returns, responsive human care, and worry-free gifting.'               => 'Devoluciones simples, atención humana cercana y regalos sin preocupaciones.',
		),
		'zh' => array(
			'100% Curated'                                                                 => '100% 严选好物',
			'Handpicked everyday essentials vetted for comfort, utility, and longevity.'   => '逐件甄选兼顾舒适度、实用性与耐用度的日常单品。',
			'48h Dispatch'                                                                 => '48 小时快速发货',
			'Fast fulfillment with protective packaging and live carrier tracking.'        => '高效出库配防损包装，全程物流实时可查。',
			'30-Day Guarantee'                                                             => '30 天品质保障',
			'Simple returns, responsive human care, and worry-free gifting.'               => '退换省心、真人客服及时响应，送礼自用都放心。',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_general_register_multilang_phrases', 20, 2 );
