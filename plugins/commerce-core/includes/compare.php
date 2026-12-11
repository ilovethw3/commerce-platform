<?php
/**
 * Commerce Core — Product Comparison Module (P2-05)
 *
 * Provides REST API endpoint `/wp-json/commerce-core/v1/compare`, floating
 * compare bar (rendered cleanly when >= 1 product is queued), and `[cp_compare]`
 * side-by-side comparison table shortcode.
 *
 * @package CommerceCore
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register Product Comparison REST route.
 */
function cp_core_register_compare_rest_routes(): void {
	if ( ! cp_core_is_woocommerce_active() ) {
		return;
	}

	register_rest_route(
		'commerce-core/v1',
		'/compare',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
			'callback'            => function ( WP_REST_Request $request ) {
				$param_ids = $request->get_param( 'ids' );
				$ids       = array();
				if ( is_string( $param_ids ) && '' !== trim( $param_ids ) ) {
					$ids = array_map( 'absint', explode( ',', $param_ids ) );
				} elseif ( is_array( $param_ids ) ) {
					$ids = array_map( 'absint', $param_ids );
				}
				$ids = array_slice( array_values( array_unique( array_filter( $ids ) ) ), 0, 4 );

				return rest_ensure_response(
					array(
						'ids'   => $ids,
						'items' => cp_core_format_product_summaries( $ids ),
					)
				);
			},
		)
	);
}
add_action( 'rest_api_init', 'cp_core_register_compare_rest_routes' );

/**
 * Shortcode [cp_compare]: renders side-by-side comparison table container.
 */
function cp_core_compare_shortcode(): string {
	if ( ! cp_core_is_woocommerce_active() ) {
		return '';
	}

	ob_start();
	?>
	<div class="cp-core-compare-app" data-cp-compare-app="1">
		<p class="cp-core-empty-message"><?php echo esc_html__( 'Select products to compare side by side.', 'commerce-core' ); ?></p>
	</div>
	<?php
	return (string) ob_get_clean();
}
add_shortcode( 'cp_compare', 'cp_core_compare_shortcode' );

/**
 * Render hidden floating compare tray container in footer (revealed by JS only when items > 0).
 */
function cp_core_render_compare_tray(): void {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return;
	}
	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return;
	}
	?>
	<div class="cp-core-compare-tray" id="cp-core-compare-tray" hidden aria-live="polite">
		<div class="cp-core-compare-tray__inner">
			<span class="cp-core-compare-tray__count"></span>
			<div class="cp-core-compare-tray__actions">
				<button type="button" class="cp-core-btn cp-core-compare-clear"><?php echo esc_html__( 'Clear All', 'commerce-core' ); ?></button>
				<a class="cp-core-btn cp-core-btn--primary cp-core-compare-go" href="#"><?php echo esc_html__( 'View Comparison', 'commerce-core' ); ?></a>
			</div>
		</div>
	</div>
	<?php
}
add_action( 'wp_footer', 'cp_core_render_compare_tray', 40 );
