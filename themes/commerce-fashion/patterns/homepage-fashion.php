<?php
/**
 * Title: Homepage — Commerce Fashion
 * Slug: commerce-fashion/homepage-fashion
 * Categories: commerce-fashion, commerce-base-pages
 * Post Types: page
 * Description: Editorial fashion storefront homepage composed from Commerce Base patterns and Commerce Fashion lookbook & size guide sections.
 * Keywords: homepage, fashion, storefront, lookbook, landing
 * Viewport Width: 1280
 *
 * @package CommerceFashion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_wc_active = function_exists( 'cp_base_is_woocommerce_active' ) && cp_base_is_woocommerce_active();
?>
<!-- wp:pattern {"slug":"commerce-base/hero-banner"} /-->
<!-- wp:pattern {"slug":"commerce-fashion/lookbook-grid"} /-->
<?php if ( $cp_wc_active ) : ?>
<!-- wp:pattern {"slug":"commerce-base/featured-products"} /-->
<!-- wp:pattern {"slug":"commerce-base/category-grid"} /-->
<!-- wp:pattern {"slug":"commerce-base/new-arrivals"} /-->
<?php endif; ?>
<!-- wp:pattern {"slug":"commerce-fashion/size-guide"} /-->
<!-- wp:pattern {"slug":"commerce-base/promotional-banner"} /-->
<!-- wp:pattern {"slug":"commerce-base/call-to-action"} /-->
