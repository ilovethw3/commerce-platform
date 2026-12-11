<?php
/**
 * Title: Image & Text Showcase
 * Slug: commerce-base/image-text
 * Categories: commerce-base-sections
 * Description: Two-column editorial image and story section using native Gutenberg blocks and WordPress Media Library.
 * Keywords: image, text, story, brand, editorial, split
 * Viewport Width: 1280
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url      = cp_base_get_shop_url();
$cp_feature_image = CP_BASE_URI . '/assets/images/feature-placeholder.png';
?>
<!-- wp:group {"align":"full","className":"cp-image-text","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-image-text" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
	<!-- wp:columns {"verticalAlignment":"center","align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|60","left":"var:preset|spacing|70"}}}} -->
	<div class="wp-block-columns alignwide are-vertically-aligned-center">
		<!-- wp:column {"verticalAlignment":"center","width":"50%"} -->
		<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:50%">
			<!-- wp:image {"sizeSlug":"large","linkDestination":"none","className":"cp-pattern-media"} -->
			<figure class="wp-block-image size-large cp-pattern-media"><img src="<?php echo esc_url( $cp_feature_image ); ?>" alt="<?php echo esc_attr__( 'Product craftsmanship detail', 'commerce-base' ); ?>"/></figure>
			<!-- /wp:image -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column {"verticalAlignment":"center","width":"50%"} -->
		<div class="wp-block-column is-vertically-aligned-center" style="flex-basis:50%">
			<!-- wp:paragraph {"className":"cp-eyebrow","textColor":"muted","fontSize":"xs","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|20"}}}} -->
			<p class="cp-eyebrow has-muted-color has-text-color has-xs-font-size" style="margin-bottom:var(--wp--preset--spacing--20)"><?php echo esc_html__( 'Thoughtful Craftsmanship', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:heading {"level":2,"style":{"spacing":{"margin":{"top":"0","bottom":"var:preset|spacing|40"}}}} -->
			<h2 class="wp-block-heading" style="margin-top:0;margin-bottom:var(--wp--preset--spacing--40)"><?php echo esc_html__( 'Designed for Everyday Reliability', 'commerce-base' ); ?></h2>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"textColor":"muted","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|40"}}}} -->
			<p class="has-muted-color has-text-color" style="margin-bottom:var(--wp--preset--spacing--40)"><?php echo esc_html__( 'We focus on clean silhouettes, practical details, and durable materials so every piece integrates effortlessly into your routine.', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:list {"textColor":"muted","fontSize":"sm","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|50"}}}} -->
			<ul class="wp-block-list has-muted-color has-text-color has-sm-font-size" style="margin-bottom:var(--wp--preset--spacing--50)">
				<!-- wp:list-item -->
				<li><?php echo esc_html__( 'Carefully selected materials built for repeated daily use', 'commerce-base' ); ?></li>
				<!-- /wp:list-item -->
				<!-- wp:list-item -->
				<li><?php echo esc_html__( 'Protective gift-ready packaging on every order', 'commerce-base' ); ?></li>
				<!-- /wp:list-item -->
				<!-- wp:list-item -->
				<li><?php echo esc_html__( 'Transparent pricing without seasonal markups', 'commerce-base' ); ?></li>
				<!-- /wp:list-item -->
			</ul>
			<!-- /wp:list -->

			<!-- wp:buttons -->
			<div class="wp-block-buttons">
				<!-- wp:button {"className":"is-style-outline"} -->
				<div class="wp-block-button is-style-outline"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $cp_shop_url ); ?>"><?php echo esc_html__( 'Learn More', 'commerce-base' ); ?></a></div>
				<!-- /wp:button -->
			</div>
			<!-- /wp:buttons -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</div>
<!-- /wp:group -->
