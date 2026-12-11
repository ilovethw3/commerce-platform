<?php
/**
 * Title: Call to Action
 * Slug: commerce-base/call-to-action
 * Categories: commerce-base-sections
 * Description: Centered conversion call-to-action band encouraging shoppers to explore the catalog or get in touch.
 * Keywords: cta, call to action, conversion, shop, contact
 * Viewport Width: 1280
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url    = cp_base_get_shop_url();
$cp_contact_url = cp_base_get_contact_url();
?>
<!-- wp:group {"align":"full","backgroundColor":"surface","className":"cp-call-to-action","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained","contentSize":"680px"}} -->
<div class="wp-block-group alignfull cp-call-to-action has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
	<!-- wp:paragraph {"align":"center","className":"cp-eyebrow","textColor":"muted","fontSize":"xs"} -->
	<p class="has-text-align-center cp-eyebrow has-muted-color has-text-color has-xs-font-size"><?php echo esc_html__( 'Ready to Explore?', 'commerce-base' ); ?></p>
	<!-- /wp:paragraph -->

	<!-- wp:heading {"textAlign":"center","level":2} -->
	<h2 class="wp-block-heading has-text-align-center"><?php echo esc_html__( 'Find Your Next Favorite Essential', 'commerce-base' ); ?></h2>
	<!-- /wp:heading -->

	<!-- wp:paragraph {"align":"center","textColor":"muted"} -->
	<p class="has-text-align-center has-muted-color has-text-color"><?php echo esc_html__( 'Browse our full collection of curated products or reach out to our team for personalized recommendations.', 'commerce-base' ); ?></p>
	<!-- /wp:paragraph -->

	<!-- wp:buttons {"layout":{"type":"flex","justifyContent":"center"},"style":{"spacing":{"margin":{"top":"var:preset|spacing|40"},"blockGap":"var:preset|spacing|30"}}} -->
	<div class="wp-block-buttons" style="margin-top:var(--wp--preset--spacing--40)">
		<!-- wp:button -->
		<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $cp_shop_url ); ?>"><?php echo esc_html__( 'Browse Collection', 'commerce-base' ); ?></a></div>
		<!-- /wp:button -->

		<!-- wp:button {"className":"is-style-outline"} -->
		<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $cp_contact_url ); ?>"><?php echo esc_html__( 'Contact Us', 'commerce-base' ); ?></a></div>
		<!-- /wp:button -->
	</div>
	<!-- /wp:buttons -->
</div>
<!-- /wp:group -->
