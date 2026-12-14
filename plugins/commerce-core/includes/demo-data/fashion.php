<?php
/**
 * Commerce Core — Built-in Demo Preset Data: Commerce Fashion
 *
 * Registered via the public `cp_core_demo_presets` filter so future industry
 * presets can be added as independent extensions without modifying the engine.
 *
 * @package CommerceCore
 * @since   1.3.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the Commerce Fashion demo preset.
 *
 * @param array<string, array<string, mixed>> $presets Registered presets.
 * @return array<string, array<string, mixed>>
 */
function cp_core_register_demo_preset_fashion( array $presets ): array {
	$presets['fashion'] = array(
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
	);

	return $presets;
}
add_filter( 'cp_core_demo_presets', 'cp_core_register_demo_preset_fashion', 10 );
