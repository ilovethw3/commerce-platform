<?php
/**
 * Title: Fashion Size Guide
 * Slug: commerce-fashion/size-guide
 * Categories: commerce-fashion, commerce-base-sections
 * Description: Accessible native Gutenberg size chart table for apparel and fashion product pages.
 * Keywords: size, guide, chart, fit, apparel, fashion
 * Viewport Width: 1280
 *
 * @package CommerceFashion
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<!-- wp:group {"align":"full","backgroundColor":"surface","className":"cp-size-guide","style":{"spacing":{"padding":{"top":"var:preset|spacing|70","bottom":"var:preset|spacing|70"}}},"layout":{"type":"constrained"}} -->
<div class="wp-block-group alignfull cp-size-guide has-surface-background-color has-background" style="padding-top:var(--wp--preset--spacing--70);padding-bottom:var(--wp--preset--spacing--70)">
	<!-- wp:group {"align":"wide","style":{"spacing":{"blockGap":"var:preset|spacing|20","margin":{"bottom":"var:preset|spacing|50"}}}} -->
	<div class="wp-block-group alignwide" style="margin-bottom:var(--wp--preset--spacing--50)">
		<!-- wp:paragraph {"className":"cp-eyebrow","textColor":"muted","fontSize":"xs"} -->
		<p class="cp-eyebrow has-muted-color has-text-color has-xs-font-size"><?php echo esc_html__( 'Size Guide', 'commerce-fashion' ); ?></p>
		<!-- /wp:paragraph -->

		<!-- wp:heading {"level":2} -->
		<h2 class="wp-block-heading"><?php echo esc_html__( 'Find Your Ideal Fit', 'commerce-fashion' ); ?></h2>
		<!-- /wp:heading -->

		<!-- wp:paragraph {"textColor":"muted","fontSize":"sm"} -->
		<p class="has-muted-color has-text-color has-sm-font-size"><?php echo esc_html__( 'Measurements are listed in inches. Between sizes? Size up for a relaxed tailored drape.', 'commerce-fashion' ); ?></p>
		<!-- /wp:paragraph -->
	</div>
	<!-- /wp:group -->

	<!-- wp:table {"align":"wide","hasFixedLayout":true} -->
	<figure class="wp-block-table alignwide"><table class="has-fixed-layout"><thead><tr><th><?php echo esc_html__( 'Size', 'commerce-fashion' ); ?></th><th><?php echo esc_html__( 'Chest', 'commerce-fashion' ); ?></th><th><?php echo esc_html__( 'Waist', 'commerce-fashion' ); ?></th><th><?php echo esc_html__( 'Hips', 'commerce-fashion' ); ?></th></tr></thead><tbody><tr><td>XS</td><td>32–34</td><td>25–27</td><td>35–37</td></tr><tr><td>S</td><td>34–36</td><td>27–29</td><td>37–39</td></tr><tr><td>M</td><td>36–38</td><td>29–31</td><td>39–41</td></tr><tr><td>L</td><td>39–41</td><td>32–34</td><td>42–44</td></tr><tr><td>XL</td><td>42–44</td><td>35–37</td><td>45–47</td></tr></tbody></table></figure>
	<!-- /wp:table -->
</div>
<!-- /wp:group -->
