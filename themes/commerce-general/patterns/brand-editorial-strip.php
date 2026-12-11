<?php
/**
 * Title: Brand Editorial Proof Strip
 * Slug: commerce-general/brand-editorial-strip
 * Categories: commerce-general, commerce-base-sections
 * Description: Three-column brand promise and store highlights band exclusive to Commerce General.
 * Keywords: brand, editorial, highlights, trust, stats
 * Viewport Width: 1280
 *
 * @package CommerceGeneral
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"align":"full","backgroundColor":"base","className":"cp-brand-strip","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","bottom":"var:preset|spacing|60"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-brand-strip has-base-background-color has-background" style="padding-top:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60)">
	<!-- wp:columns {"align":"wide","style":{"spacing":{"blockGap":{"top":"var:preset|spacing|40","left":"var:preset|spacing|50"}}}} -->
	<div class="wp-block-columns alignwide">
		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:paragraph {"align":"center","className":"cp-brand-strip__stat","fontSize":"2xl","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|10"}}}} -->
			<p class="has-text-align-center cp-brand-strip__stat has-2-xl-font-size" style="margin-bottom:var(--wp--preset--spacing--10)"><?php echo esc_html__( '100% Curated', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"align":"center","textColor":"muted","fontSize":"sm"} -->
			<p class="has-text-align-center has-muted-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Handpicked everyday essentials vetted for comfort, utility, and longevity.', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:paragraph {"align":"center","className":"cp-brand-strip__stat","fontSize":"2xl","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|10"}}}} -->
			<p class="has-text-align-center cp-brand-strip__stat has-2-xl-font-size" style="margin-bottom:var(--wp--preset--spacing--10)"><?php echo esc_html__( '48h Dispatch', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"align":"center","textColor":"muted","fontSize":"sm"} -->
			<p class="has-text-align-center has-muted-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Fast fulfillment with protective packaging and live carrier tracking.', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:paragraph {"align":"center","className":"cp-brand-strip__stat","fontSize":"2xl","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|10"}}}} -->
			<p class="has-text-align-center cp-brand-strip__stat has-2-xl-font-size" style="margin-bottom:var(--wp--preset--spacing--10)"><?php echo esc_html__( '30-Day Guarantee', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"align":"center","textColor":"muted","fontSize":"sm"} -->
			<p class="has-text-align-center has-muted-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Simple returns, responsive human care, and worry-free gifting.', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</div>
<!-- /wp:group -->
