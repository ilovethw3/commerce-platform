<?php
/**
 * Title: Homepage — Commerce General
 * Slug: commerce-general/homepage-general
 * Categories: commerce-general, commerce-base-pages
 * Post Types: page
 * Description: Complete modern B2C storefront homepage composed from Commerce Base universal patterns and Commerce General brand highlights.
 * Keywords: homepage, front page, storefront, landing, general
 * Viewport Width: 1280
 *
 * @package CommerceGeneral
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_wc_active = function_exists( 'cp_base_is_woocommerce_active' ) && cp_base_is_woocommerce_active();
?>
<!-- wp:pattern {"slug":"commerce-base/hero-banner"} /-->
<?php if ( $cp_wc_active ) : ?>
<!-- wp:pattern {"slug":"commerce-base/category-grid"} /-->
<!-- wp:pattern {"slug":"commerce-base/featured-products"} /-->
<?php endif; ?>
<!-- wp:pattern {"slug":"commerce-general/brand-editorial-strip"} /-->
<?php if ( $cp_wc_active ) : ?>
<!-- wp:pattern {"slug":"commerce-base/new-arrivals"} /-->
<?php endif; ?>
<!-- wp:pattern {"slug":"commerce-base/product-benefits"} /-->
<!-- wp:pattern {"slug":"commerce-base/promotional-banner"} /-->
<!-- wp:pattern {"slug":"commerce-base/image-text"} /-->
<!-- wp:pattern {"slug":"commerce-base/call-to-action"} /-->
