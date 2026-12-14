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

/**
 * Register Commerce Base default pattern & UI phrases for optional multi-language dictionaries.
 *
 * Uses a pure WordPress filter so the theme has zero runtime dependency on Cozy Multi-Language.
 *
 * @param array<string, string> $phrases Existing registered phrases.
 * @param string                $lang    Target language code ('es' or 'zh').
 * @return array<string, string>
 */
function cp_base_register_multilang_phrases( array $phrases, string $lang ): array {
	$catalog = array(
		'es' => array(
			// Hero Banner
			'New Season Collection'                                                                             => 'Colección de Nueva Temporada',
			'Everyday Essentials Designed to Last'                                                              => 'Esenciales Cotidianos Hechos para Durar',
			'Discover thoughtfully crafted products built for daily comfort, reliable quality, and effortless living.' => 'Descubre productos cuidadosamente elaborados para el confort diario, calidad confiable y una vida práctica.',
			'Shop Now'                                                                                          => 'Comprar Ahora',
			'Explore Bestsellers'                                                                               => 'Explorar Más Vendidos',
			// Category Grid & Collections
			'Browse Departments'                                                                                => 'Explorar Categorías',
			'Shop by Category'                                                                                  => 'Comprar por Categoría',
			'View All Products'                                                                                 => 'Ver Todos los Productos',
			'Customer Favorites'                                                                                => 'Favoritos de los Clientes',
			'Featured Products'                                                                                 => 'Productos Destacados',
			'Shop All'                                                                                          => 'Ver Todo',
			'Just Landed'                                                                                       => 'Recién Llegados',
			'New Arrivals'                                                                                      => 'Novedades',
			'See What Is New'                                                                                   => 'Ver lo Nuevo',
			// Product Benefits
			'Why Shop With Us'                                                                                  => 'Por Qué Comprar Con Nosotros',
			'Built Around Quality and Care'                                                                     => 'Calidad y Cuidado en Cada Detalle',
			'Tracked Delivery'                                                                                  => 'Envío con Seguimiento',
			'Clear delivery updates and shipping options tailored to your store regions.'                       => 'Actualizaciones claras de entrega y opciones de envío adaptadas a tu región.',
			'Clear Return Guidelines'                                                                           => 'Política Clara de Devoluciones',
			'Straightforward return and exchange instructions outlined in your store policy.'                   => 'Instrucciones claras de devolución y cambio detalladas en la política de la tienda.',
			'Quality Checked Materials'                                                                         => 'Materiales Verificados',
			'Every item is carefully inspected and securely packed before leaving our warehouse.'               => 'Cada artículo se inspecciona y empaca con cuidado antes del envío.',
			'Responsive Support'                                                                                => 'Atención Cercana',
			'Dedicated customer care ready to help with sizing, gifting, and order questions.'                  => 'Equipo de soporte listo para ayudarte con tallas, regalos y pedidos.',
			// Image & Text
			'Thoughtful Craftsmanship'                                                                          => 'Diseño y Calidad',
			'Designed for Everyday Reliability'                                                                 => 'Pensado para el Uso Diario',
			'We focus on clean silhouettes, practical details, and durable materials so every piece integrates effortlessly into your routine.' => 'Nos enfocamos en líneas limpias, detalles prácticos y materiales duraderos para integrarse fácilmente en tu rutina.',
			'Carefully selected materials built for repeated daily use'                                         => 'Materiales seleccionados para un uso diario duradero',
			'Protective gift-ready packaging on every order'                                                    => 'Empaque protector listo para regalo en cada pedido',
			'Transparent pricing without seasonal markups'                                                      => 'Precios transparentes sin recargos de temporada',
			'Learn More'                                                                                        => 'Conocer Más',
			// Promotional Banner
			'Seasonal Highlight'                                                                                => 'Destacado de Temporada',
			'Explore Featured Bundles and Seasonal Picks'                                                       => 'Explora Packs Destacados y Selección de Temporada',
			'Highlight your current campaign, seasonal edit, or store promotion directly in the visual editor.' => 'Destaca tu campaña actual, edición de temporada o promoción directamente en el editor visual.',
			'Explore Now'                                                                                       => 'Explorar Ahora',
			// Call to Action
			'Ready to Explore?'                                                                                 => '¿Listo para Explorar?',
			'Find Your Next Favorite Essential'                                                                 => 'Encuentra tu Próximo Esencial Favorito',
			'Browse our full collection of curated products or reach out to our team for personalized recommendations.' => 'Explora nuestra colección completa o escríbenos para recibir recomendaciones personalizadas.',
			'Browse Collection'                                                                                 => 'Explorar Colección',
			'Contact Us'                                                                                        => 'Contáctanos',
			// Templates & Navigation UI
			'Return to Shop'                                                                                    => 'Volver a la Tienda',
			'Page not found'                                                                                    => 'Página no encontrada',
			'Back to Home'                                                                                      => 'Volver al Inicio',
			'Search'                                                                                            => 'Buscar',
			'Search products...'                                                                                => 'Buscar productos...',
			'Search the store...'                                                                               => 'Buscar en la tienda...',
			'All rights reserved.'                                                                              => 'Todos los derechos reservados.',
		),
		'zh' => array(
			// Hero Banner
			'New Season Collection'                                                                             => '当季新品系列',
			'Everyday Essentials Designed to Last'                                                              => '经久耐用的日常好物',
			'Discover thoughtfully crafted products built for daily comfort, reliable quality, and effortless living.' => '精选兼顾实用质感与日常舒适的品质好物，让每一天的生活更轻松惬意。',
			'Shop Now'                                                                                          => '立即选购',
			'Explore Bestsellers'                                                                               => '探索热销单品',
			// Category Grid & Collections
			'Browse Departments'                                                                                => '按分类浏览',
			'Shop by Category'                                                                                  => '分类选购',
			'View All Products'                                                                                 => '查看全部商品',
			'Customer Favorites'                                                                                => '人气精选',
			'Featured Products'                                                                                 => '精选推荐',
			'Shop All'                                                                                          => '浏览全部',
			'Just Landed'                                                                                       => '全新上架',
			'New Arrivals'                                                                                      => '新品推荐',
			'See What Is New'                                                                                   => '查看新品',
			// Product Benefits
			'Why Shop With Us'                                                                                  => '为什么选择我们',
			'Built Around Quality and Care'                                                                     => '品质与服务双重保障',
			'Tracked Delivery'                                                                                  => '全程追踪配送',
			'Clear delivery updates and shipping options tailored to your store regions.'                       => '清晰的物流状态更新与适配您配送区域的运送选项。',
			'Clear Return Guidelines'                                                                           => '透明退换指引',
			'Straightforward return and exchange instructions outlined in your store policy.'                   => '在店铺政策中清晰说明退换流程与售后支持步骤。',
			'Quality Checked Materials'                                                                         => '严选品质材质',
			'Every item is carefully inspected and securely packed before leaving our warehouse.'               => '每件商品出库前均经过仔细质检与防损加固包装。',
			'Responsive Support'                                                                                => '贴心客服响应',
			'Dedicated customer care ready to help with sizing, gifting, and order questions.'                  => '专属客服团队随时协助解答规格、赠礼与订单疑问。',
			// Image & Text
			'Thoughtful Craftsmanship'                                                                          => '匠心细节设计',
			'Designed for Everyday Reliability'                                                                 => '为日常可靠体验而生',
			'We focus on clean silhouettes, practical details, and durable materials so every piece integrates effortlessly into your routine.' => '专注简洁线条、实用细节与耐用材质，让每件单品自然融入你的日常生活。',
			'Carefully selected materials built for repeated daily use'                                         => '严选经得起日常高频使用的耐用材质',
			'Protective gift-ready packaging on every order'                                                    => '每笔订单均配备精致防损包装，自用送礼皆宜',
			'Transparent pricing without seasonal markups'                                                      => '透明合理定价，拒绝虚高溢价',
			'Learn More'                                                                                        => '了解更多',
			// Promotional Banner
			'Seasonal Highlight'                                                                                => '当季精选推荐',
			'Explore Featured Bundles and Seasonal Picks'                                                       => '探索精选组合与当季推荐',
			'Highlight your current campaign, seasonal edit, or store promotion directly in the visual editor.' => '在可视化编辑器中自由展示当前活动、当季企划或店铺专题。',
			'Explore Now'                                                                                       => '立即探索',
			// Call to Action
			'Ready to Explore?'                                                                                 => '开启精选之旅',
			'Find Your Next Favorite Essential'                                                                 => '发现你的下一件心仪好物',
			'Browse our full collection of curated products or reach out to our team for personalized recommendations.' => '浏览全店精选系列，或联系我们获取专属搭配建议。',
			'Browse Collection'                                                                                 => '浏览全系列',
			'Contact Us'                                                                                        => '联系我们',
			// Templates & Navigation UI
			'Return to Shop'                                                                                    => '返回商店',
			'Page not found'                                                                                    => '页面未找到',
			'Back to Home'                                                                                      => '返回首页',
			'Search'                                                                                            => '搜索',
			'Search products...'                                                                                => '搜索商品...',
			'Search the store...'                                                                               => '搜索全站...',
			'All rights reserved.'                                                                              => '保留所有权利。',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_base_register_multilang_phrases', 10, 2 );
