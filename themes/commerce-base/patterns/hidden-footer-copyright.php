<?php
/**
 * Title: Hidden Footer Copyright
 * Slug: commerce-base/hidden-footer-copyright
 * Inserter: no
 *
 * @package CommerceBase
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$cp_year      = date_i18n( 'Y' );
$cp_site_name = get_bloginfo( 'name' );
?>
<!-- wp:paragraph {"textColor":"muted","fontSize":"sm"} -->
<p class="has-muted-color has-text-color has-sm-font-size">
	<?php
	printf(
		/* translators: 1: Current year, 2: Site name. */
		esc_html__( '© %1$s %2$s. All rights reserved.', 'commerce-base' ),
		esc_html( $cp_year ),
		esc_html( $cp_site_name )
	);
	?>
</p>
<!-- /wp:paragraph -->
