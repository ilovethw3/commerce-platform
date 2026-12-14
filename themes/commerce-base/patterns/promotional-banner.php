<?php
/**
 * Title: Promotional Banner
 * Slug: commerce-base/promotional-banner
 * Categories: commerce-base-sections
 * Description: High-contrast seasonal promotion banner with sale badge, headline, supporting copy, and action button.
 * Keywords: promo, promotion, sale, banner, offer, discount
 * Viewport Width: 1280
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url = cp_base_get_shop_url();
?>
<!-- wp:group {"align":"full","className":"cp-promotional-banner","style":{"spacing":{"padding":{"top":"var:preset|spacing|50","bottom":"var:preset|spacing|50"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-promotional-banner" style="padding-top:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--50)">
	<!-- wp:group {"align":"wide","backgroundColor":"accent","textColor":"base","style":{"border":{"radius":"var(--wp--custom--radius--lg)"},"spacing":{"padding":{"top":"var:preset|spacing|60","right":"var:preset|spacing|60","bottom":"var:preset|spacing|60","left":"var:preset|spacing|60"}}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"center"}} -->
	<div class="wp-block-group alignwide has-base-color has-accent-background-color has-text-color has-background" style="border-radius:var(--wp--custom--radius--lg);padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--60);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--60)">
		<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}},"layout":{"type":"constrained","contentSize":"640px"}} -->
		<div class="wp-block-group">
			<!-- wp:paragraph {"className":"cp-pill-badge","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|20"}}}} -->
			<p class="cp-pill-badge" style="margin-bottom:var(--wp--preset--spacing--20)"><?php echo esc_html__( 'Seasonal Highlight', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:heading {"level":2,"textColor":"base","style":{"spacing":{"margin":{"top":"0"}}}} -->
			<h2 class="wp-block-heading has-base-color has-text-color" style="margin-top:0"><?php echo esc_html__( 'Explore Featured Bundles and Seasonal Picks', 'commerce-base' ); ?></h2>
			<!-- /wp:heading -->

			<!-- wp:paragraph {"textColor":"surface-alt","fontSize":"md"} -->
			<p class="has-surface-alt-color has-text-color has-md-font-size"><?php echo esc_html__( 'Highlight your current campaign, seasonal edit, or store promotion directly in the visual editor.', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->
		</div>
		<!-- /wp:group -->

		<!-- wp:buttons -->
		<div class="wp-block-buttons">
			<!-- wp:button {"backgroundColor":"base","textColor":"contrast","style":{"border":{"color":"var:preset|color|base"}}} -->
			<div class="wp-block-button"><a class="wp-block-button__link has-contrast-color has-base-background-color has-text-color has-background has-border-color wp-element-button" href="<?php echo esc_url( $cp_shop_url ); ?>" style="border-color:var(--wp--preset--color--base)"><?php echo esc_html__( 'Explore Now', 'commerce-base' ); ?></a></div>
			<!-- /wp:button -->
		</div>
		<!-- /wp:buttons -->
	</div>
	<!-- /wp:group -->
</div>
<!-- /wp:group -->
