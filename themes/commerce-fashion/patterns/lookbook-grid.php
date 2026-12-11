<?php
/**
 * Title: Fashion Editorial Lookbook
 * Slug: commerce-fashion/lookbook-grid
 * Categories: commerce-fashion, commerce-base-sections
 * Description: Asymmetric monochrome editorial lookbook showcase exclusive to Commerce Fashion.
 * Keywords: fashion, lookbook, editorial, runway, apparel
 * Viewport Width: 1280
 *
 * @package CommerceFashion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url = function_exists( 'cp_base_get_shop_url' ) ? cp_base_get_shop_url() : home_url( '/' );
?>
<!-- wp:group {"align":"full","className":"cp-fashion-lookbook","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-fashion-lookbook" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
	<!-- wp:columns {"align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|40","left":"var:preset|spacing|40"}}}} -->
	<div class="wp-block-columns alignwide">
		<!-- wp:column {"width":"62%"} -->
		<div class="wp-block-column" style="flex-basis:62%">
			<!-- wp:group {"backgroundColor":"surface","className":"cp-fashion-lookbook__panel","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","right":"var:preset|spacing|60","bottom":"var:preset|spacing|60","left":"var:preset|spacing|60"},"blockGap":"var:preset|spacing|30"}}} -->
			<div class="wp-block-group cp-fashion-lookbook__panel has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--60)">
				<!-- wp:paragraph {"className":"cp-eyebrow","textColor":"muted","fontSize":"xs"} -->
				<p class="cp-eyebrow has-muted-color has-text-color has-xs-font-size"><?php echo esc_html__( 'Runway Edit', 'commerce-fashion' ); ?></p>
				<!-- /wp:paragraph -->

				<!-- wp:heading {"level":2,"fontSize":"3xl"} -->
				<h2 class="wp-block-heading has-3-xl-font-size"><?php echo esc_html__( 'Autumn / Winter Lookbook', 'commerce-fashion' ); ?></h2>
				<!-- /wp:heading -->

				<!-- wp:paragraph {"textColor":"muted"} -->
				<p class="has-muted-color has-text-color"><?php echo esc_html__( 'Tailored silhouettes crafted in breathable natural fibers for day-to-evening versatility.', 'commerce-fashion' ); ?></p>
				<!-- /wp:paragraph -->

				<!-- wp:buttons {"style":{"spacing":{"margin":{"top":"var:preset|spacing|30"}}}} -->
				<div class="wp-block-buttons" style="margin-top:var(--wp--preset--spacing--30)">
					<!-- wp:button -->
					<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="<?php echo esc_url( $cp_shop_url ); ?>"><?php echo esc_html__( 'View Lookbook', 'commerce-fashion' ); ?></a></div>
					<!-- /wp:button -->
				</div>
				<!-- /wp:buttons -->
			</div>
			<!-- /wp:group -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column {"width":"38%"} -->
		<div class="wp-block-column" style="flex-basis:38%">
			<!-- wp:group {"backgroundColor":"accent","textColor":"base","className":"cp-fashion-lookbook__panel","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","right":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|50"},"blockGap":"var:preset|spacing|30"}}} -->
			<div class="wp-block-group cp-fashion-lookbook__panel has-base-color has-accent-background-color has-text-color has-background" style="padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--50)">
				<!-- wp:paragraph {"className":"cp-pill-badge"} -->
				<p class="cp-pill-badge"><?php echo esc_html__( 'New Season Collection', 'commerce-fashion' ); ?></p>
				<!-- /wp:paragraph -->

				<!-- wp:heading {"level":3,"textColor":"base","fontSize":"2xl"} -->
				<h3 class="wp-block-heading has-base-color has-text-color has-2-xl-font-size"><?php echo esc_html__( 'Capsule Wardrobe', 'commerce-fashion' ); ?></h3>
				<!-- /wp:heading -->

				<!-- wp:paragraph {"textColor":"surface-alt","fontSize":"sm"} -->
				<p class="has-surface-alt-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Effortless monochrome layers engineered for modern movement.', 'commerce-fashion' ); ?></p>
				<!-- /wp:paragraph -->
			</div>
			<!-- /wp:group -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</div>
<!-- /wp:group -->
