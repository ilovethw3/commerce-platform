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
			'Curated Selection'                                                                      => 'Selección Cuidada',
			'Thoughtfully chosen everyday essentials balanced for comfort, utility, and durability.' => 'Esenciales diarios elegidos por su equilibrio entre confort, utilidad y durabilidad.',
			'Careful Fulfillment'                                                                    => 'Preparación Cuidada',
			'Order preparation with protective packaging and transparent delivery updates.'          => 'Preparación de pedidos con empaque protector y actualizaciones claras de envío.',
			'Customer-First Care'                                                                    => 'Atención Dedicada',
			'Clear store policies, attentive support, and dependable post-purchase care.'            => 'Políticas claras, soporte atento y seguimiento confiable después de la compra.',
		),
		'zh' => array(
			'Curated Selection'                                                                      => '匠心严选系列',
			'Thoughtfully chosen everyday essentials balanced for comfort, utility, and durability.' => '逐件甄选兼顾舒适度、实用性与耐用度的日常单品。',
			'Careful Fulfillment'                                                                    => '细致出库履约',
			'Order preparation with protective packaging and transparent delivery updates.'          => '细致防损包装与清晰透明的物流进度同步。',
			'Customer-First Care'                                                                    => '用心售后服务',
			'Clear store policies, attentive support, and dependable post-purchase care.'            => '清晰透明的店铺政策、贴心客服支持与可靠售后保障。',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_general_register_multilang_phrases', 20, 2 );
