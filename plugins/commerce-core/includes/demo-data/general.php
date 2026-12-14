<?php
/**
 * Commerce Core — Built-in Demo Preset Data: Commerce General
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
 * Register the Commerce General demo preset.
 *
 * @param array<string, array<string, mixed>> $presets Registered presets.
 * @return array<string, array<string, mixed>>
 */
function cp_core_register_demo_preset_general( array $presets ): array {
	$presets['general'] = array(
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
	);

	return $presets;
}
add_filter( 'cp_core_demo_presets', 'cp_core_register_demo_preset_general', 10 );
