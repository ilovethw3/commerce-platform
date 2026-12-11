<?php
/**
 * Title: Hero Banner
 * Slug: commerce-base/hero-banner
 * Categories: commerce-base-sections
 * Description: Full-width split storefront hero with headline, value proposition, dual CTA buttons, and replaceable visual.
 * Keywords: hero, banner, header, storefront, cta
 * Viewport Width: 1280
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url   = cp_base_get_shop_url();
$cp_hero_image = CP_BASE_URI . '/assets/images/hero-placeholder.png';
?>
<!-- wp:group {"align":"full","backgroundColor":"surface","className":"cp-hero-banner","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-hero-banner has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
	<!-- wp:columns {"verticalAlignment":"center","align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|60","left":"var:preset|spacing|70"}}}} -->
	<div class="wp-block-columns alignwide are-vertically-aligned-center">
		<!-- wp:column {"verticalAlignment":"center","width":"52%"} -->
		<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:52%">
			<!-- wp:paragraph {"className":"cp-eyebrow","textColor":"muted","fontSize":"xs","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|30"}}}} -->
			<p class="cp-eyebrow has-muted-color has-text-color has-xs-font-size" style="margin-bottom:var(--wp--preset--spacing--30)"><?php echo esc_html__( 'New Season Collection', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:heading {"level":1,"fontSize":"4xl","style":{"spacing":{"margin":{"top":"0","bottom":"var:preset|spacing|40"}}}} -->
			<h1 class="wp-block-heading has-4-xl-font-size" style="margin-top:0;margin-bottom:var(--wp--preset--spacing--40)"><?php echo esc_html__( 'Everyday Essentials Designed to Last', 'commerce-base' ); ?></h1>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"textColor":"muted","fontSize":"lg","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|50"}}}} -->
			<p class="has-muted-color has-text-color has-lg-font-size" style="margin-bottom:var(--wp--preset--spacing--50)"><?php echo esc_html__( 'Discover thoughtfully crafted products built for daily comfort, reliable quality, and effortless living.', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:buttons {"style":{"spacing":{"blockGap":"var:preset|spacing|30"}}} -->
			<div class="wp-block-buttons">
				<!-- wp:button -->
				<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $cp_shop_url ); ?>"><?php echo esc_html__( 'Shop Now', 'commerce-base' ); ?></a></div>
				<!-- /wp:button -->

				<!-- wp:button {"className":"is-style-outline"} -->
				<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="#featured-products"><?php echo esc_html__( 'Explore Bestsellers', 'commerce-base' ); ?></a></div>
				<!-- /wp:button -->
			</div>
			<!-- /wp:buttons -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column {"verticalAlignment":"center","width":"48%"} -->
		<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:48%">
			<!-- wp:image {"sizeSlug":"large","linkDestination":"none","className":"cp-pattern-media"} -->
			<figure class="wp-block-image size-large cp-pattern-media"><img src="<?php echo esc_url( $cp_hero_image ); ?>" alt="<?php echo esc_attr__( 'Featured collection showcase', 'commerce-base' ); ?>"/></figure>
			<!-- /wp:image -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</div>
<!-- /wp:group -->
