<?php
/**
 * Title: Hidden No Results
 * Slug: commerce-base/hidden-no-results
 * Inserter: no
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"className":"cp-empty-state","style":{"spacing":{"padding":{"top":"var:preset|spacing|60","right":"var:preset|spacing|50","bottom":"var:preset|spacing|60","left":"var:preset|spacing|50"}}},"layout":{"type":"constrained","contentSize":"560px"}} -->
<div class="wp-block-group cp-empty-state" style="padding-top:var(--wp--preset--spacing--60);padding-right:var(--wp--preset--spacing--50);padding-bottom:var(--wp--preset--spacing--60);padding-left:var(--wp--preset--spacing--50)">
	<!-- wp:paragraph {"align":"center","textColor":"muted"} -->
	<p class="has-text-align-center has-muted-color has-text-color"><?php echo esc_html__( 'No content matched your criteria. Please try another search or browse our latest updates.', 'commerce-base' ); ?></p>
	<!-- /wp:paragraph -->
</div>
<!-- /wp:group -->
