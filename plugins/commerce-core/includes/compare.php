<?php
/**
 * Commerce Core — Product Comparison Module (Isolated)
 *
 * Loaded ONLY when `cp_core_is_module_enabled( 'compare' )` is true.
 * Self-contained: manages its own REST API, frontend JS/CSS, single-product
 * button, footer link, floating compare tray, `[cp_compare]` shortcode, and phrases.
 *
 * @package CommerceCore
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueue Compare-only frontend CSS and JS when WooCommerce is active.
 */
function cp_core_compare_enqueue_assets(): void {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return;
	}

	wp_enqueue_style(
		'cp-core-compare',
		CP_CORE_URL . 'assets/css/compare.css',
		array(),
		CP_CORE_VERSION
	);

	wp_enqueue_script(
		'cp-core-compare',
		CP_CORE_URL . 'assets/js/compare.js',
		array(),
		CP_CORE_VERSION,
		true
	);

	$active_lang = (string) apply_filters( 'cozy_ml_current_lang', '' );

	wp_localize_script(
		'cp-core-compare',
		'cpCoreCompareConfig',
		array(
			'restUrl'    => esc_url_raw( rest_url( 'commerce-core/v1' ) ),
			'lang'       => sanitize_key( $active_lang ),
			'compareUrl' => cp_core_get_module_page_url( 'compare' ),
			'maxCompare' => 4,
			'i18n'       => array(
				'compareAdd'     => __( 'Compare', 'commerce-core' ),
				'compareAdded'   => __( 'Comparing', 'commerce-core' ),
				'compareMax'     => __( 'You can compare up to 4 products at a time.', 'commerce-core' ),
				'compareBarText' => __( 'Compare Products', 'commerce-core' ),
				'compareClear'   => __( 'Clear All', 'commerce-core' ),
				'compareView'    => __( 'View Comparison', 'commerce-core' ),
				'compareEmpty'   => __( 'Select products to compare side by side.', 'commerce-core' ),
				'product'        => __( 'Product', 'commerce-core' ),
				'price'          => __( 'Price', 'commerce-core' ),
				'sku'            => __( 'SKU', 'commerce-core' ),
				'availability'   => __( 'Availability', 'commerce-core' ),
				'inStock'        => __( 'In Stock', 'commerce-core' ),
				'outOfStock'     => __( 'Out of Stock', 'commerce-core' ),
				'rating'         => __( 'Rating', 'commerce-core' ),
				'action'         => __( 'Action', 'commerce-core' ),
				'remove'         => __( 'Remove', 'commerce-core' ),
				'viewProduct'    => __( 'View Product', 'commerce-core' ),
				'requestError'   => __( 'Unable to load comparison right now. Please try again.', 'commerce-core' ),
			),
		)
	);
}
add_action( 'wp_enqueue_scripts', 'cp_core_compare_enqueue_assets', 36 );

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
 * Contribute the Compare toggle button to the shared single-product action bar.
 *
 * @param string[]   $buttons Existing action buttons.
 * @param WC_Product $product Current WooCommerce product.
 * @return string[]
 */
function cp_core_compare_product_action_button( array $buttons, WC_Product $product ): array {
	$pid = $product->get_id();

	$buttons[] = sprintf(
		'<button type="button" class="cp-core-btn cp-core-compare-toggle" data-product-id="%1$s" aria-pressed="false">'
		. '<span class="cp-core-icon" aria-hidden="true">&#8644;</span>'
		. '<span class="cp-core-label">%2$s</span>'
		. '</button>',
		esc_attr( (string) $pid ),
		esc_html__( 'Compare', 'commerce-core' )
	);

	return $buttons;
}
add_filter( 'cp_core_single_product_action_buttons', 'cp_core_compare_product_action_button', 20, 2 );

/**
 * Contribute Compare footer utility link when a published Compare page is bound.
 *
 * @param array<int, array{url: string, label: string}> $links Existing footer utility links.
 * @return array<int, array{url: string, label: string}>
 */
function cp_core_compare_footer_link( array $links ): array {
	$url = cp_core_get_module_page_url( 'compare' );
	if ( '' !== $url ) {
		$links[] = array(
			'url'   => $url,
			'label' => __( 'Compare Products', 'commerce-core' ),
		);
	}
	return $links;
}
add_filter( 'cp_core_footer_utility_links', 'cp_core_compare_footer_link', 20 );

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
 * Degrades cleanly if no Compare page is bound (hides the "View Comparison" link).
 */
function cp_core_render_compare_tray(): void {
	if ( is_admin() || ! cp_core_is_woocommerce_active() ) {
		return;
	}
	if ( function_exists( 'is_checkout' ) && is_checkout() ) {
		return;
	}
	$compare_url = cp_core_get_module_page_url( 'compare' );
	?>
	<div class="cp-core-compare-tray" id="cp-core-compare-tray" hidden aria-live="polite">
		<div class="cp-core-compare-tray__inner">
			<span class="cp-core-compare-tray__count"></span>
			<div class="cp-core-compare-tray__actions">
				<button type="button" class="cp-core-btn cp-core-compare-clear"><?php echo esc_html__( 'Clear All', 'commerce-core' ); ?></button>
				<?php if ( '' !== $compare_url ) : ?>
					<a class="cp-core-btn cp-core-btn--primary cp-core-compare-go" href="<?php echo esc_url( $compare_url ); ?>"><?php echo esc_html__( 'View Comparison', 'commerce-core' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	</div>
	<?php
}
add_action( 'wp_footer', 'cp_core_render_compare_tray', 40 );

/**
 * Register Compare-specific storefront phrases via public Cozy dictionary filter.
 *
 * @param array<string, string> $phrases Existing phrases.
 * @param string                $lang    Active language ('es' or 'zh').
 * @return array<string, string>
 */
function cp_core_compare_register_phrases( array $phrases, string $lang ): array {
	$catalog = array(
		'es' => array(
			'Compare'                                    => 'Comparar',
			'Comparing'                                  => 'En Comparación',
			'You can compare up to 4 products at a time.' => 'Puedes comparar hasta 4 productos a la vez.',
			'Compare Products'                           => 'Comparar Productos',
			'Clear All'                                  => 'Limpiar Todo',
			'View Comparison'                            => 'Ver Comparativa',
			'Select products to compare side by side.'              => 'Selecciona productos para compararlos lado a lado.',
			'Unable to load comparison right now. Please try again.' => 'No se pudo cargar la comparativa en este momento. Inténtalo de nuevo.',
		),
		'zh' => array(
			'Compare'                                               => '加入对比',
			'Comparing'                                             => '已加入对比',
			'You can compare up to 4 products at a time.'           => '每次最多可同时对比 4 件商品。',
			'Compare Products'                                      => '商品对比',
			'Clear All'                                             => '清空全部',
			'View Comparison'                                       => '查看对比',
			'Select products to compare side by side.'              => '请选择商品进行参数并排对比。',
			'Unable to load comparison right now. Please try again.' => '暂时无法加载商品对比，请稍后重试。',
		),
	);

	if ( isset( $catalog[ $lang ] ) ) {
		return array_merge( $phrases, $catalog[ $lang ] );
	}

	return $phrases;
}
add_filter( 'cozy_ml_registered_phrases', 'cp_core_compare_register_phrases', 17, 2 );
