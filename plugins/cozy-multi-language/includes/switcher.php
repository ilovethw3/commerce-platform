<?php
/**
 * Cozy Multi-Language — Frontend Language Switcher & Assets Module (Layer 3)
 *
 * Enqueues switcher CSS/JS, renders `[cindynow_lang_switcher]`, injects the switcher
 * next to Mini-Cart or inside Checkout Header, and falls back to floating entry in `wp_footer`.
 *
 * Unidirectional dependencies: Layers 0–2 (`context`, `routing`, `seo`).
 *
 * @package CozyMultiLanguage
 * @since   3.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Enqueue lightweight switcher stylesheet and tiny toggle script on frontend.
 */
add_action('wp_enqueue_scripts', function () {
    wp_enqueue_style(
        'cindynow-multilang-switcher',
        CINDYNOW_ML_URL . 'assets/switcher.css',
        array(),
        CINDYNOW_ML_VERSION
    );

    $inline_js = <<<JS
document.addEventListener('click', function (e) {
  var btn = e.target.closest('.cindy-lang-trigger');
  var all = document.querySelectorAll('.cindy-lang-switcher.is-open');
  if (btn) {
    var wrap = btn.closest('.cindy-lang-switcher');
    var wasOpen = wrap.classList.contains('is-open');
    all.forEach(function (el) { el.classList.remove('is-open'); });
    if (!wasOpen) {
      wrap.classList.add('is-open');
      btn.setAttribute('aria-expanded', 'true');
    } else {
      btn.setAttribute('aria-expanded', 'false');
    }
    return;
  }
  if (!e.target.closest('.cindy-lang-switcher')) {
    all.forEach(function (el) {
      el.classList.remove('is-open');
      var t = el.querySelector('.cindy-lang-trigger');
      if (t) { t.setAttribute('aria-expanded', 'false'); }
    });
  }
});
JS;
    wp_register_script('cindynow-multilang-js', false, array(), CINDYNOW_ML_VERSION, true);
    wp_enqueue_script('cindynow-multilang-js');
    wp_add_inline_script('cindynow-multilang-js', $inline_js);
}, 30);

/**
 * Render the cozy pill language switcher HTML.
 */
function cindynow_ml_render_switcher($extra_class = '') {
    $current  = cindynow_ml_get_lang();
    $langs    = cindynow_ml_languages();
    $cur_info = isset($langs[$current]) ? $langs[$current] : $langs['en'];

    $req_uri     = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : (isset($_SERVER['REQUEST_URI']) ? wp_unslash($_SERVER['REQUEST_URI']) : '/');
    $base_url    = remove_query_arg('lang', $req_uri);
    $prefix_mode = function_exists('cindynow_ml_is_prefix_mode') && cindynow_ml_is_prefix_mode();

    ob_start();
    ?>
    <div class="cindy-lang-switcher <?php echo esc_attr($extra_class); ?>">
        <button type="button" class="cindy-lang-trigger" aria-haspopup="true" aria-expanded="false" aria-label="Change language">
            <svg class="cindy-lang-globe" viewBox="0 0 24 24" fill="none" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9"></circle>
                <path d="M3 12h18"></path>
                <path d="M12 3a13.5 13.5 0 0 1 0 18"></path>
                <path d="M12 3a13.5 13.5 0 0 0 0 18"></path>
            </svg>
            <span><?php echo esc_html($cur_info['short']); ?></span>
            <svg class="cindy-lang-caret" viewBox="0 0 24 24" fill="none" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <polyline points="6 9 12 15 18 9"></polyline>
            </svg>
        </button>
        <ul class="cindy-lang-menu" role="menu">
            <?php foreach ($langs as $code => $info) :
                $url      = $prefix_mode ? cindynow_ml_localize_url(home_url($base_url), $code, true) : add_query_arg('lang', $code, $base_url);
                $active   = ($code === $current) ? 'is-active' : '';
                $hreflang = function_exists('cindynow_ml_hreflang_code') ? cindynow_ml_hreflang_code($code) : $code;
            ?>
                <li role="none">
                    <a role="menuitem" class="<?php echo esc_attr($active); ?>" href="<?php echo esc_url($url); ?>" hreflang="<?php echo esc_attr($hreflang); ?>">
                        <span><?php echo esc_html($info['label']); ?></span>
                        <span class="cindy-lang-code"><?php echo esc_html($info['short']); ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
    return ob_get_clean();
}

add_shortcode('cindynow_lang_switcher', function () {
    $GLOBALS['cindynow_ml_switcher_injected'] = true;
    return cindynow_ml_render_switcher();
});

/**
 * Automatically inject language switcher right next to WooCommerce Mini-Cart in the header
 * (theme-independent: falls back to a floating switcher on themes without a mini-cart block).
 */
$GLOBALS['cindynow_ml_switcher_injected'] = false;

add_filter('render_block_woocommerce/mini-cart', function ($block_content) {
    if (is_admin()) {
        return $block_content;
    }
    $GLOBALS['cindynow_ml_switcher_injected'] = true;
    return cindynow_ml_render_switcher() . $block_content;
}, 20);

/**
 * On minimal checkout headers (which omit Mini-Cart), dock the language switcher neatly
 * inside the Checkout Header next to the Return link so a floating button never overlaps
 * mobile checkout form inputs.
 */
add_filter('render_block_core/template-part', function ($block_content, $block) {
    if (is_admin() || !empty($GLOBALS['cindynow_ml_switcher_injected'])) {
        return $block_content;
    }
    $slug = isset($block['attrs']['slug']) ? $block['attrs']['slug'] : '';
    if ($slug !== 'checkout-header') {
        return $block_content;
    }
    if (strpos($block_content, 'cp-checkout-return') !== false) {
        $GLOBALS['cindynow_ml_switcher_injected'] = true;
        $docked = '<div class="cindy-checkout-actions">' . cindynow_ml_render_switcher('cindy-lang-in-checkout') . '$0</div>';
        return preg_replace('/<p[^>]*class="[^"]*cp-checkout-return[^"]*"[^>]*>.*?<\/p>/is', $docked, $block_content, 1);
    }
    return $block_content;
}, 20, 2);

add_action('wp_footer', function () {
    if (is_admin() || !empty($GLOBALS['cindynow_ml_switcher_injected'])) {
        return;
    }
    echo cindynow_ml_render_switcher('cindy-lang-floating');
}, 50);
