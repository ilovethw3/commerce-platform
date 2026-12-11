<?php
/**
 * Title: Hidden Checkout Return Link
 * Slug: commerce-base/hidden-checkout-return-link
 * Inserter: no
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_shop_url = cp_base_get_shop_url();
?>
<!-- wp:paragraph {"className":"cp-checkout-return","fontSize":"sm"} -->
<p class="cp-checkout-return has-sm-font-size"><a href="<?php echo esc_url( $cp_shop_url ); ?>">&larr; <?php echo esc_html__( 'Return to Shop', 'commerce-base' ); ?></a></p>
<!-- /wp:paragraph -->
