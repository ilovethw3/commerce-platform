<?php
/**
 * Commerce Fashion — Industry Child Theme Bootstrap (P2-06)
 *
 * Directly inherits Commerce Base (`Template: commerce-base`), uses strict
 * `cp_fashion_` prefixes and `get_stylesheet_directory*()` for child assets.
 *
 * @package CommerceFashion
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'CP_FASHION_VERSION', '1.0.0' );
define( 'CP_FASHION_DIR', get_stylesheet_directory() );
define( 'CP_FASHION_URI', get_stylesheet_directory_uri() );

/**
 * Load fashion child theme translations and editor styles.
 */
function cp_fashion_setup(): void {
	load_child_theme_textdomain( 'commerce-fashion', CP_FASHION_DIR . '/languages' );
	add_editor_style( 'assets/css/fashion.css' );
}
add_action( 'after_setup_theme', 'cp_fashion_setup', 20 );

/**
 * Register Commerce Fashion pattern category via parent filter.
 *
 * @param array<string, array<string, string>> $categories Pattern categories.
 * @return array<string, array<string, string>>
 */
function cp_fashion_pattern_categories( array $categories ): array {
	$categories['commerce-fashion'] = array(
		'label'       => __( 'Commerce Fashion', 'commerce-fashion' ),
		'description' => __( 'Editorial lookbooks, size guides, and runway storefront patterns.', 'commerce-fashion' ),
	);

	return $categories;
}
add_filter( 'cp_base_pattern_categories', 'cp_fashion_pattern_categories' );

/**
 * Enqueue lightweight Fashion editorial CSS.
 */
function cp_fashion_enqueue_assets(): void {
	$css_file = CP_FASHION_DIR . '/assets/css/fashion.css';
	$version  = file_exists( $css_file ) ? (string) filemtime( $css_file ) : CP_FASHION_VERSION;

	wp_enqueue_style(
		'cp-fashion-styles',
		CP_FASHION_URI . '/assets/css/fashion.css',
		array( 'cp-base-styles' ),
		$version
	);
}
add_action( 'wp_enqueue_scripts', 'cp_fashion_enqueue_assets', 30 );

/**
 * Register Fashion-industry domain phrases via public dictionary filter.
 *
 * @param array<string, string> $phrases Existing phrases.
 * @param string                $lang    Target language ('es' or 'zh').
 * @return array<string, string>
 */
function cp_fashion_register_multilang_phrases( array $phrases, string $lang ): array {
	$catalog = array(
		'es' => array(
			'Runway Edit'                                                                  => 'Edición de Pasarela',
			'Autumn / Winter Lookbook'                                                     => 'Lookbook Otoño / Invierno',
			'Tailored silhouettes crafted in breathable natural fibers for day-to-evening versatility.' => 'Siluetas sastre confeccionadas en fibras naturales transpirables para todo el día.',
			'View Lookbook'                                                                => 'Ver Lookbook',
			'Capsule Wardrobe'                                                             => 'Armario Cápsula',
			'Effortless monochrome layers engineered for modern movement.'                 => 'Capas monocromáticas diseñadas para el movimiento moderno.',
			'Size Guide'                                                                   => 'Guía de Tallas',
			'Find Your Ideal Fit'                                                          => 'Encuentra tu Talla Ideal',
			'Measurements are listed in inches. Between sizes? Size up for a relaxed tailored drape.' => 'Medidas en pulgadas. ¿Entre dos tallas? Elige la superior para un corte relajado.',
			'Size'                                                                         => 'Talla',
			'Chest'                                                                        => 'Pecho',
			'Waist'                                                                        => 'Cintura',
			'Hips'                                                                         => 'Cadera',
		),
		'zh' => array(
			'Runway Edit'                                                                  => '秀场精选',
			'Autumn / Winter Lookbook'                                                     => '秋冬造型画册',
			'Tailored silhouettes crafted in breathable natural fibers for day-to-evening versatility.' => '精选透气天然面料与利落剪裁，轻松驾驭日间通勤与晚间聚会。',
			'View Lookbook'                                                                => '浏览造型画册',
			'Capsule Wardrobe'                                                             => '胶囊衣橱',
			'Effortless monochrome layers engineered for modern movement.'                 => '极简黑白灰层次叠穿，打造现代都市松弛感。',
			'Size Guide'                                                                   => '尺码指南',
			'Find Your Ideal Fit'                                                          => '找到你的理想版型',
			'Measurements are listed in inches. Between sizes? Size up for a relaxed tailored drape.' => '以下数据单位为英寸；若介于两个尺码之间，建议拍大一码获得更垂顺廓形。',
			'Chest'                                                                        => '胸围',
			'Waist'                                                                        => '腰围',
			'Hips'                                                                         => '臀围',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_fashion_register_multilang_phrases', 20, 2 );
