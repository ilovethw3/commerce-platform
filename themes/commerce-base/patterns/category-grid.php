<?php
/**
 * Title: Category Grid
 * Slug: commerce-base/category-grid
 * Categories: commerce-base-shop, commerce-base-sections
 * Description: Dynamic WooCommerce product category showcase grid using native WooCommerce Product Categories block.
 * Keywords: categories, shop, woocommerce, grid
 * Viewport Width: 1280
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url = cp_base_get_shop_url();
?>
<!-- wp:group {"align":"full","className":"cp-category-grid","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-category-grid" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
	<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|50"}}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"bottom"}} -->
	<div class="wp-block-group alignwide" style="margin-bottom:var(--wp--preset--spacing--50)">
		<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}}} -->
		<div class="wp-block-group">
			<!-- wp:paragraph {"className":"cp-eyebrow","textColor":"muted","fontSize":"xs"} -->
			<p class="cp-eyebrow has-muted-color has-text-color has-xs-font-size"><?php echo esc_html__( 'Browse Departments', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:heading {"level":2} -->
			<h2 class="wp-block-heading"><?php echo esc_html__( 'Shop by Category', 'commerce-base' ); ?></h2>
			<!-- /wp:heading -->
		</div>
		<!-- /wp:group -->

		<!-- wp:paragraph {"fontSize":"sm"} -->
		<p class="has-sm-font-size"><a href="<?php echo esc_url( $cp_shop_url ); ?>"><?php echo esc_html__( 'View All Products', 'commerce-base' ); ?></a></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:woocommerce/product-categories {"hasCount":true,"hasImage":true,"hasEmpty":false,"isDropdown":false,"isHierarchical":false,"align":"wide"} /-->
</div>
<!-- /wp:group -->
