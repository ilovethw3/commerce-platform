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
			<p class="has-text-align-center cp-brand-strip__stat has-2-xl-font-size" style="margin-bottom:var(--wp--preset--spacing--10)"><?php echo esc_html__( 'Curated Selection', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"align":"center","textColor":"muted","fontSize":"sm"} -->
			<p class="has-text-align-center has-muted-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Thoughtfully chosen everyday essentials balanced for comfort, utility, and durability.', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:paragraph {"align":"center","className":"cp-brand-strip__stat","fontSize":"2xl","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|10"}}}} -->
			<p class="has-text-align-center cp-brand-strip__stat has-2-xl-font-size" style="margin-bottom:var(--wp--preset--spacing--10)"><?php echo esc_html__( 'Careful Fulfillment', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"align":"center","textColor":"muted","fontSize":"sm"} -->
			<p class="has-text-align-center has-muted-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Order preparation with protective packaging and transparent delivery updates.', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->

		<!-- wp:column -->
		<div class="wp-block-column">
			<!-- wp:paragraph {"align":"center","className":"cp-brand-strip__stat","fontSize":"2xl","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|10"}}}} -->
			<p class="has-text-align-center cp-brand-strip__stat has-2-xl-font-size" style="margin-bottom:var(--wp--preset--spacing--10)"><?php echo esc_html__( 'Customer-First Care', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:paragraph {"align":"center","textColor":"muted","fontSize":"sm"} -->
			<p class="has-text-align-center has-muted-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Clear store policies, attentive support, and dependable post-purchase care.', 'commerce-general' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:column -->
	</div>
	<!-- /wp:columns -->
</div>
<!-- /wp:group -->
