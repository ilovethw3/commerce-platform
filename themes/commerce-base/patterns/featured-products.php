<?php
/**
 * Title: Featured Products
 * Slug: commerce-base/featured-products
 * Categories: commerce-base-shop, commerce-base-sections
 * Description: Dynamic grid of featured WooCommerce products powered by the native Product Collection block.
 * Keywords: featured, products, woocommerce, collection, shop
 * Viewport Width: 1280
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url = cp_base_get_shop_url();
?>
<!-- wp:group {"align":"full","anchor":"featured-products","backgroundColor":"surface","className":"cp-product-collection","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-product-collection has-surface-background-color has-background" id="featured-products" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
	<!-- wp:group {"align":"wide","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|50"}}},"layout":{"type":"flex","flexWrap":"wrap","justifyContent":"space-between","verticalAlignment":"bottom"}} -->
	<div class="wp-block-group alignwide" style="margin-bottom:var(--wp--preset--spacing--50)">
		<!-- wp:group {"style":{"spacing":{"blockGap":"var:preset|spacing|20"}}} -->
		<div class="wp-block-group">
			<!-- wp:paragraph {"className":"cp-eyebrow","textColor":"muted","fontSize":"xs"} -->
			<p class="cp-eyebrow has-muted-color has-text-color has-xs-font-size"><?php echo esc_html__( 'Customer Favorites', 'commerce-base' ); ?></p>
			<!-- /wp:paragraph -->

			<!-- wp:heading {"level":2} -->
			<h2 class="wp-block-heading"><?php echo esc_html__( 'Featured Products', 'commerce-base' ); ?></h2>
			<!-- /wp:heading -->
		</div>
		<!-- /wp:group -->

		<!-- wp:paragraph {"fontSize":"sm"} -->
		<p class="has-sm-font-size"><a href="<?php echo esc_url( $cp_shop_url ); ?>"><?php echo esc_html__( 'Shop All', 'commerce-base' ); ?></a></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:woocommerce/product-collection {"queryId":101,"query":{"woocommerceAttributes":[],"woocommerceStockStatus":["instock","onbackorder"],"taxQuery":{},"isProductCollectionBlock":true,"perPage":4,"pages":1,"offset":0,"postType":"product","order":"desc","orderBy":"date","author":"","search":"","exclude":[],"sticky":"","inherit":false,"featured":true},"tagName":"div","displayLayout":{"type":"flex","columns":4,"shrinkColumns":true},"collection":"woocommerce/product-collection/featured","queryContextIncludes":["collection"],"align":"wide"} -->
	<div class="wp-block-woocommerce-product-collection alignwide">
		<!-- wp:woocommerce/product-template -->
			<!-- wp:woocommerce/product-image {"showSaleBadge":false,"imageSizing":"thumbnail","style":{"border":{"radius":"var(--wp--custom--radius--sm)"}}} -->
				<!-- wp:woocommerce/product-sale-badge {"align":"right"} /-->
			<!-- /wp:woocommerce/product-image -->
			<!-- wp:post-title {"textAlign":"left","level":3,"isLink":true,"fontSize":"md","__woocommerceNamespace":"woocommerce/product-collection/product-title","style":{"typography":{"lineHeight":"1.35"},"spacing":{"margin":{"top":"var:preset|spacing|30","bottom":"var:preset|spacing|10"}}}} /-->
			<!-- wp:woocommerce/product-price {"textAlign":"left","fontSize":"sm","style":{"spacing":{"margin":{"bottom":"var:preset|spacing|30"}}}} /-->
			<!-- wp:woocommerce/product-button {"textAlign":"left","fontSize":"sm"} /-->
		<!-- /wp:woocommerce/product-template -->
	</div>
	<!-- /wp:woocommerce/product-collection -->
</div>
<!-- /wp:group -->
