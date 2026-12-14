<?php
/**
 * Plugin Name: Cozy Multi-Language (EN / ES / 中文)
 * Description: Lightweight standalone multi-language plugin supporting English, Spanish, and Simplified Chinese across any WordPress theme and WooCommerce storefront (products, cart, checkout, and custom phrases) without affecting wp-admin language or inventory sync.
 * Version: 3.3.2
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Author: Cindynow Studio / Commerce Platform
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cindynow-multilang
 */

if (!defined('ABSPATH')) {
    exit;
}

define('CINDYNOW_ML_VERSION', '3.3.2');
define('CINDYNOW_ML_COOKIE', 'cindynow_lang');
define('CINDYNOW_ML_CUSTOM_OPTION', 'cindynow_ml_custom_phrases');
define('CINDYNOW_ML_DIR', plugin_dir_path(__FILE__));
define('CINDYNOW_ML_URL', plugin_dir_url(__FILE__));

require_once CINDYNOW_ML_DIR . 'includes/translations.php';

/**
 * Supported storefront languages.
 */
function cindynow_ml_languages() {
    return array(
        'en' => array(
            'code'   => 'en',
            'short'  => 'EN',
            'label'  => 'English',
            'locale' => 'en_US',
        ),
        'es' => array(
            'code'   => 'es',
            'short'  => 'ES',
            'label'  => 'Español',
            'locale' => 'es_ES',
        ),
        'zh' => array(
            'code'   => 'zh',
            'short'  => '中文',
            'label'  => '简体中文',
            'locale' => 'zh_CN',
        ),
    );
}

/**
 * Detect whether the current request is a wp-admin screen (excluding frontend AJAX / Store REST API).
 */
function cindynow_ml_is_admin_screen() {
    if (is_admin() && !wp_doing_ajax()) {
        return true;
    }
    if (defined('REST_REQUEST') && REST_REQUEST) {
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
        $frontend_rest = apply_filters(
            'cozy_ml_frontend_rest_prefixes',
            array('/wc/store/', '/wc/blocks/', '/commerce-core/')
        );
        foreach ((array) $frontend_rest as $prefix) {
            if (is_string($prefix) && $prefix !== '' && strpos($uri, $prefix) !== false) {
                return false;
            }
        }
        return true;
    }
    return false;
}

/**
 * Resolve active storefront language ('en', 'es', or 'zh').
 *
 * Priority: ?lang= query > /en|es|zh/ URL prefix > 30-day cookie > default 'en'.
 */
function cindynow_ml_get_lang() {
    static $lang = null;
    if ($lang !== null) {
        return $lang;
    }

    $allowed = cindynow_ml_languages();

    if (isset($_GET['lang'])) {
        $q = strtolower(sanitize_key(wp_unslash($_GET['lang'])));
        if (isset($allowed[$q])) {
            $lang = $q;
            return $lang;
        }
    }

    if (!empty($GLOBALS['cindynow_ml_url_lang'])) {
        $u = strtolower((string) $GLOBALS['cindynow_ml_url_lang']);
        if (isset($allowed[$u])) {
            $lang = $u;
            return $lang;
        }
    }

    if (isset($_COOKIE[CINDYNOW_ML_COOKIE])) {
        $c = strtolower(sanitize_key(wp_unslash($_COOKIE[CINDYNOW_ML_COOKIE])));
        if (isset($allowed[$c])) {
            $lang = $c;
            return $lang;
        }
    }

    $lang = 'en';
    return $lang;
}

require_once CINDYNOW_ML_DIR . 'includes/routing.php';
require_once CINDYNOW_ML_DIR . 'includes/seo.php';
require_once CINDYNOW_ML_DIR . 'includes/taxonomy-meta.php';
require_once CINDYNOW_ML_DIR . 'includes/block-pages.php';

/**
 * Expose active storefront language via a decoupled filter for themes and companion plugins.
 */
add_filter('cozy_ml_current_lang', function () {
    return cindynow_ml_get_lang();
});

/**
 * Translate registered companion-plugin and theme gettext UI strings (e.g. Commerce Core)
 * via Cozy's exact phrase dictionary on frontend & storefront REST requests.
 */
foreach (array('commerce-core', 'commerce-base', 'commerce-general', 'commerce-fashion') as $cindy_domain) {
    add_filter('gettext_' . $cindy_domain, function ($translation, $text) {
        static $in_gettext = false;
        if ($in_gettext || cindynow_ml_is_admin_screen()) {
            return $translation;
        }
        $lang = cindynow_ml_get_lang();
        if ($lang === 'en') {
            return $translation;
        }
        // Respect compiled .mo translation if WordPress already translated the string.
        if ($translation !== $text) {
            return $translation;
        }
        $in_gettext = true;
        $maps       = cindynow_ml_get_string_maps($lang);
        $in_gettext = false;

        $key = trim((string) $text);
        if ($key !== '' && isset($maps['exact'][$key])) {
            return $maps['exact'][$key];
        }
        return $translation;
    }, 20, 2);
}

/**
 * Emit cache-isolation headers on frontend responses so proxies / CDNs vary by language cookie.
 */
add_action('send_headers', function () {
    if (cindynow_ml_is_admin_screen() || headers_sent()) {
        return;
    }
    header('Vary: Cookie', false);
    header('X-Cozy-Lang: ' . cindynow_ml_get_lang());
}, 20);

/**
 * Dynamically switch WordPress & WooCommerce storefront locale (leaves wp-admin locale untouched).
 */
add_filter('determine_locale', function ($locale) {
    if (cindynow_ml_is_admin_screen()) {
        return $locale;
    }
    $lang = cindynow_ml_get_lang();
    $langs = cindynow_ml_languages();
    if (isset($langs[$lang]['locale'])) {
        return $langs[$lang]['locale'];
    }
    return $locale;
}, 99);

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

/**
 * Helper: normalize dictionary keys (strip legacy >...< wrappers used in raw-HTML maps)
 * and report whether the key should only match an entire text node (exact-only).
 */
function cindynow_ml_normalize_phrase_pair($src, $dst) {
    $src        = (string) $src;
    $dst        = (string) $dst;
    $exact_only = false;

    if (strlen($src) >= 3 && $src[0] === '>' && substr($src, -1) === '<'
        && strlen($dst) >= 3 && $dst[0] === '>' && substr($dst, -1) === '<') {
        $src        = substr($src, 1, -1);
        $dst        = substr($dst, 1, -1);
        $exact_only = true;
    }

    $src = trim($src);
    $dst = trim($dst);

    // Prevent short labels (1-2 words, e.g. "Home", "Shop", "About") from doing unsafe
    // partial substring replacements inside unrelated sentences.
    if (!$exact_only && $src !== '') {
        $words = preg_split('/\s+/', $src);
        if (count($words) <= 2 && strlen($src) < 18) {
            $exact_only = true;
        }
    }

    return array($src, $dst, $exact_only);
}

/**
 * Helper: build separated exact-match and substring-safe phrase maps for a language.
 *
 * Priority (highest wins):
 *   1. Admin custom phrases (`cindynow_ml_custom_phrases` option)
 *   2. Theme / child-theme registered phrases (`cozy_ml_registered_phrases` filter)
 *   3. Built-in plugin dictionary (`includes/translations.php`)
 *
 * @return array{exact: array<string,string>, partial: array<string,string>}
 */
function cindynow_ml_get_string_maps($lang, $force_refresh = false) {
    static $cache = array();
    if (!$force_refresh && isset($cache[$lang])) {
        return $cache[$lang];
    }

    $dict    = cindynow_ml_get_translations();
    $raw     = isset($dict['strings'][$lang]) && is_array($dict['strings'][$lang]) ? $dict['strings'][$lang] : array();
    $exact   = array();
    $partial = array();

    $add_pair = function ($src, $dst) use (&$exact, &$partial) {
        list($k, $v, $exact_only) = cindynow_ml_normalize_phrase_pair($src, $dst);
        if ($k === '' || $v === '') {
            return;
        }
        $exact[$k] = $v;
        if (!$exact_only) {
            $partial[$k] = $v;
        }
        $decoded_k = html_entity_decode($k, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded_v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($decoded_k !== $k) {
            $exact[$decoded_k] = $decoded_v;
            if (!$exact_only) {
                $partial[$decoded_k] = $decoded_v;
            }
        }
    };

    foreach ($raw as $src => $dst) {
        $add_pair($src, $dst);
    }

    /**
     * Allow parent themes and industry child themes to register domain-specific
     * phrase translations without coupling theme code to Cozy internals.
     *
     * @param array<string, string> $phrases Map of English source phrase => translated phrase.
     * @param string                $lang    Active target language code ('es' or 'zh').
     */
    $theme_phrases = apply_filters('cozy_ml_registered_phrases', array(), $lang);
    if (is_array($theme_phrases)) {
        foreach ($theme_phrases as $src => $dst) {
            $add_pair($src, $dst);
        }
    }

    // Merge user-defined phrases saved in Settings -> 多语言翻译 (highest priority).
    $custom = get_option(CINDYNOW_ML_CUSTOM_OPTION, array());
    if (is_array($custom)) {
        foreach ($custom as $row) {
            if (!is_array($row)) {
                continue;
            }
            $src = isset($row['en']) ? trim((string) $row['en']) : '';
            $dst = isset($row[$lang]) ? trim((string) $row[$lang]) : '';
            if ($src !== '' && $dst !== '') {
                $add_pair($src, $dst);
            }
        }
    }

    // Sort longest phrases first so longer sentences match before shorter ones.
    $len_sort = function ($a, $b) {
        return strlen($b) - strlen($a);
    };
    uksort($exact, $len_sort);
    uksort($partial, $len_sort);

    $cache[$lang] = array(
        'exact'   => $exact,
        'partial' => $partial,
    );
    return $cache[$lang];
}

/**
 * Backward-compatible helper returning the merged phrase map (exact + partial).
 */
function cindynow_ml_get_string_map($lang, $force_refresh = false) {
    $maps = cindynow_ml_get_string_maps($lang, $force_refresh);
    return $maps['exact'];
}

/**
 * Helper: translate a plain text string (no HTML tags) using exact-first, then
 * substring-safe multi-word phrases (never corrupting partial words like "Home").
 */
function cindynow_ml_translate_text($text, $lang, $maps) {
    if (!is_string($text) || trim($text) === '') {
        return $text;
    }

    // Support callers passing either ['exact'=>..,'partial'=>..] or a flat legacy map.
    $exact   = isset($maps['exact']) && is_array($maps['exact']) ? $maps['exact'] : $maps;
    $partial = isset($maps['partial']) && is_array($maps['partial']) ? $maps['partial'] : array();

    // Skip pure numbers, currency amounts, and SKU-like tokens.
    $trimmed = trim($text);
    if (preg_match('/^[\s\d\p{Sc}.,:%+\-\/()#]+$/u', $trimmed)) {
        return $text;
    }

    // 1. Exact full-text-node match (safe for short labels like "Home", "Shop", "Search").
    if (isset($exact[$trimmed])) {
        return str_replace($trimmed, $exact[$trimmed], $text);
    }

    $decoded = html_entity_decode($trimmed, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($decoded !== $trimmed && isset($exact[$decoded])) {
        return str_replace($trimmed, esc_html($exact[$decoded]), $text);
    }

    // 2. Partial match ONLY with safe multi-word phrases (excludes bare single words like "Home").
    $translated = !empty($partial) ? strtr($text, $partial) : $text;

    // 3. Dynamic site-name pattern inside visible text nodes only.
    if ($lang === 'es') {
        $translated = preg_replace('/Why Shop With ([^\n]+)/', 'Por Qué Elegir $1', $translated);
    } elseif ($lang === 'zh') {
        $translated = preg_replace('/Why Shop With ([^\n]+)/', '为什么选择 $1', $translated);
    }

    return $translated;
}

/**
 * Helper: HTML-safe text-node & safe-attribute translation.
 *
 * Never mutates <script>, <style>, URLs (href/src), CSS classes, IDs, or data-* JSON attributes.
 */
function cindynow_ml_translate_html($html, $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($lang === 'en' || !is_string($html) || $html === '') {
        return $html;
    }

    $maps = cindynow_ml_get_string_maps($lang);
    if (empty($maps['exact'])) {
        return $html;
    }

    // Plain string without HTML tags.
    if (strpos($html, '<') === false) {
        return cindynow_ml_translate_text($html, $lang, $maps);
    }

    $tokens = preg_split('/(<(?:script|style)\b[^>]*>.*?<\/(?:script|style)>|<[^>]+>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($tokens)) {
        return $html;
    }

    $out = '';
    foreach ($tokens as $token) {
        if ($token === '') {
            continue;
        }
        if ($token[0] === '<') {
            // Skip script/style blocks and closing/comment tags entirely.
            if (preg_match('/^<(?:script|style|\/|!)/i', $token)) {
                $out .= $token;
                continue;
            }
            // Only translate whitelisted visible text attributes (placeholder, aria-label).
            $token = preg_replace_callback(
                '/\b(placeholder|aria-label)=(["\'])([^"\']+)\2/i',
                function ($m) use ($lang, $maps) {
                    $attr_val = cindynow_ml_translate_text($m[3], $lang, $maps);
                    return $m[1] . '=' . $m[2] . esc_attr($attr_val) . $m[2];
                },
                $token
            );
            $out .= $token;
        } else {
            $out .= cindynow_ml_translate_text($token, $lang, $maps);
        }
    }

    return $out;
}

/**
 * Translate a full browser document <title> string segment-by-segment, preserving
 * the store brand name while translating page/product/category titles and taglines.
 */
function cindynow_ml_translate_document_title_string($title, $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if (cindynow_ml_is_admin_screen() || $lang === 'en' || !is_string($title) || trim($title) === '') {
        return $title;
    }

    $site_name = (string) get_bloginfo('name');
    $maps      = cindynow_ml_get_string_maps($lang);

    // Split by common SEO title separators while preserving exact separators.
    $parts = preg_split('/(\s+[\-\|–—·]\s+)/u', $title, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($parts)) {
        return $title;
    }

    // If on a singular product/page/post, resolve its translated title for exact segment matching.
    $orig_post_title       = '';
    $translated_post_title = '';
    if (is_singular(array('product', 'page', 'post'))) {
        $qid = get_queried_object_id();
        if ($qid > 0) {
            $raw_post = get_post($qid);
            if ($raw_post) {
                $orig_post_title       = html_entity_decode((string) $raw_post->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $translated_post_title = html_entity_decode((string) get_the_title($qid), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            }
        }
    }

    $out = '';
    foreach ($parts as $i => $seg) {
        // Odd indices are separator delimiters.
        if ($i % 2 === 1) {
            $out .= $seg;
            continue;
        }
        $clean = trim(html_entity_decode($seg, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($clean === '' || ($site_name !== '' && strcasecmp($clean, $site_name) === 0)) {
            $out .= $seg;
            continue;
        }
        if ($orig_post_title !== '' && $translated_post_title !== '' && $translated_post_title !== $orig_post_title && $clean === $orig_post_title) {
            $out .= $translated_post_title;
            continue;
        }
        $out .= cindynow_ml_translate_text($seg, $lang, $maps);
    }

    return $out;
}

add_filter('document_title_parts', function ($parts) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en' || !is_array($parts)) {
        return $parts;
    }
    $lang = cindynow_ml_get_lang();
    $maps = cindynow_ml_get_string_maps($lang);
    if (!empty($parts['title'])) {
        $parts['title'] = cindynow_ml_translate_document_title_string($parts['title'], $lang);
    }
    if (!empty($parts['tagline'])) {
        $parts['tagline'] = cindynow_ml_translate_text($parts['tagline'], $lang, $maps);
    }
    return $parts;
}, 99);

add_filter('pre_get_document_title', function ($title) {
    if ($title === '' || cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en') {
        return $title;
    }
    return cindynow_ml_translate_document_title_string($title);
}, 99);

// Yoast SEO compatibility: translate rendered <title> cleanly when Yoast is active.
add_filter('wpseo_title', function ($title) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en') {
        return $title;
    }
    return cindynow_ml_translate_document_title_string($title);
}, 99);

/**
 * Resolve page translation mode: 'field-translation' or 'block-dictionary'.
 *
 * Defaults to 'block-dictionary' for the static front page and 'field-translation'
 * for ordinary pages/posts, while allowing explicit per-page override via
 * `_cindy_ml_translation_mode` post meta.
 */
function cindynow_ml_get_page_translation_mode($post_id) {
    $post_id = (int) $post_id;
    if ($post_id <= 0) {
        return 'field-translation';
    }

    $saved = get_post_meta($post_id, '_cindy_ml_translation_mode', true);
    if ($saved === 'block-dictionary' || $saved === 'field-translation' || $saved === 'block-independent') {
        return $saved;
    }

    $front_id = (int) get_option('page_on_front');
    if ($front_id > 0 && $post_id === $front_id) {
        return 'block-dictionary';
    }

    return 'field-translation';
}

/**
 * Helper: lookup product translation (manual post meta overrides dictionary).
 */
function cindynow_ml_get_product_field($product_id, $field, $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($lang === 'en' || !$product_id) {
        return '';
    }

    // 1. Manual override saved in wp-admin metabox.
    $meta_key = "_cindy_ml_{$lang}_{$field}";
    $manual   = get_post_meta($product_id, $meta_key, true);
    if (is_string($manual) && trim($manual) !== '') {
        return $manual;
    }

    // 2. Fallback to curated SKU dictionary.
    $sku = get_post_meta($product_id, '_sku', true);
    if (!$sku) {
        return '';
    }
    $dict = cindynow_ml_get_translations();
    if (isset($dict['products'][$sku][$lang][$field])) {
        return $dict['products'][$sku][$lang][$field];
    }
    return '';
}

// ============================================================
// PRODUCT FILTERS (Name, Short Description, Full Description)
// ============================================================
add_filter('woocommerce_product_get_name', function ($name, $product) {
    if (cindynow_ml_is_admin_screen()) {
        return $name;
    }
    $pid = $product->get_id();
    if ($product->is_type('variation')) {
        $pid = $product->get_parent_id();
    }
    $translated = cindynow_ml_get_product_field($pid, 'name');
    return $translated !== '' ? $translated : $name;
}, 20, 2);

add_filter('woocommerce_product_variation_get_name', function ($name, $product) {
    if (cindynow_ml_is_admin_screen()) {
        return $name;
    }
    $translated = cindynow_ml_get_product_field($product->get_parent_id(), 'name');
    return $translated !== '' ? $translated : $name;
}, 20, 2);

add_filter('woocommerce_product_title', function ($title, $product) {
    if (cindynow_ml_is_admin_screen() || !($product instanceof WC_Product)) {
        return $title;
    }
    $pid        = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    $translated = cindynow_ml_get_product_field($pid, 'name');
    return $translated !== '' ? $translated : $title;
}, 20, 2);

add_filter('woocommerce_cart_item_name', function ($name, $cart_item) {
    if (cindynow_ml_is_admin_screen() || empty($cart_item['data']) || !($cart_item['data'] instanceof WC_Product)) {
        return $name;
    }
    $product    = $cart_item['data'];
    $pid        = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    $translated = cindynow_ml_get_product_field($pid, 'name');
    if ($translated === '') {
        return $name;
    }
    if (strpos($name, '<a') !== false) {
        return preg_replace('/>([^<]+)<\/a>/', '>' . esc_html($translated) . '</a>', $name);
    }
    return $translated;
}, 20, 2);

add_filter('get_the_excerpt', function ($excerpt, $post = null) {
    if (cindynow_ml_is_admin_screen()) {
        return $excerpt;
    }
    $post = get_post($post);
    if ($post && $post->post_type === 'product') {
        $translated = cindynow_ml_get_product_field($post->ID, 'short');
        if ($translated !== '') {
            return $translated;
        }
    }
    return $excerpt;
}, 20, 2);

add_filter('woocommerce_product_get_short_description', function ($desc, $product) {
    if (cindynow_ml_is_admin_screen()) {
        return $desc;
    }
    $translated = cindynow_ml_get_product_field($product->get_id(), 'short');
    return $translated !== '' ? $translated : $desc;
}, 20, 2);

add_filter('woocommerce_short_description', function ($desc) {
    if (cindynow_ml_is_admin_screen()) {
        return $desc;
    }
    global $post;
    if ($post && $post->post_type === 'product') {
        $translated = cindynow_ml_get_product_field($post->ID, 'short');
        if ($translated !== '') {
            return wpautop($translated);
        }
    }
    return $desc;
}, 20);

add_filter('woocommerce_product_get_description', function ($desc, $product) {
    if (cindynow_ml_is_admin_screen()) {
        return $desc;
    }
    $translated = cindynow_ml_get_product_field($product->get_id(), 'desc');
    return $translated !== '' ? $translated : $desc;
}, 20, 2);

add_filter('woocommerce_product_single_add_to_cart_text', function ($text) {
    if (cindynow_ml_is_admin_screen()) {
        return $text;
    }
    $lang = cindynow_ml_get_lang();
    if ($lang === 'es') {
        return 'Añadir al carrito';
    }
    if ($lang === 'zh') {
        return '加入购物车';
    }
    return $text;
}, 50);

// ============================================================
// PAGE & POST TITLE / CONTENT FILTERS
// ============================================================
add_filter('the_title', function ($title, $post_id = 0) {
    if (cindynow_ml_is_admin_screen() || !$post_id) {
        return $title;
    }
    $lang = cindynow_ml_get_lang();
    if ($lang === 'en') {
        return $title;
    }

    $post_type = get_post_type($post_id);
    if ($post_type === 'product') {
        $translated = cindynow_ml_get_product_field($post_id, 'name', $lang);
        return $translated !== '' ? $translated : $title;
    }
    if ($post_type === 'product_variation') {
        $parent_id  = wp_get_post_parent_id($post_id);
        $translated = cindynow_ml_get_product_field($parent_id, 'name', $lang);
        return $translated !== '' ? $translated : $title;
    }

    if ($post_type === 'page' || $post_type === 'post') {
        if ($post_type === 'page' && cindynow_ml_get_page_translation_mode($post_id) === 'block-independent') {
            $linked_id = cindynow_ml_get_linked_block_page_id($post_id, $lang);
            if ($linked_id > 0) {
                $linked_title = get_post_field('post_title', $linked_id);
                if (is_string($linked_title) && trim($linked_title) !== '') {
                    return $linked_title;
                }
            }
        }
        $manual = get_post_meta($post_id, "_cindy_ml_{$lang}_title", true);
        if (is_string($manual) && trim($manual) !== '') {
            return $manual;
        }
        if ($post_type === 'page') {
            $slug = get_post_field('post_name', $post_id);
            $dict = cindynow_ml_get_translations();
            if (isset($dict['pages'][$slug][$lang]['title'])) {
                return $dict['pages'][$slug][$lang]['title'];
            }
            static $in_title_fallback = false;
            if (!$in_title_fallback) {
                $in_title_fallback = true;
                $maps              = cindynow_ml_get_string_maps($lang);
                $in_title_fallback = false;
                return cindynow_ml_translate_text($title, $lang, $maps);
            }
        }
    }

    return $title;
}, 20, 2);

// Phase 2 (P2-04): Swap raw Gutenberg block markup BEFORE do_blocks() (priority 9) for `block-independent` pages.
add_filter('the_content', function ($content) {
    if (cindynow_ml_is_admin_screen()) {
        return $content;
    }
    $lang = cindynow_ml_get_lang();
    if ($lang === 'en') {
        return $content;
    }
    global $post;
    if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
        return $content;
    }
    if (cindynow_ml_get_page_translation_mode($post->ID) !== 'block-independent') {
        return $content;
    }
    $linked_id = cindynow_ml_get_linked_block_page_id($post->ID, $lang);
    if ($linked_id > 0) {
        $linked_content = get_post_field('post_content', $linked_id);
        if (is_string($linked_content) && trim($linked_content) !== '') {
            $GLOBALS['cindynow_ml_in_independent_page'] = true;
            return $linked_content;
        }
    }
    return $content;
}, 5);

add_filter('the_content', function ($content) {
    if (!empty($GLOBALS['cindynow_ml_in_independent_page'])) {
        $GLOBALS['cindynow_ml_in_independent_page'] = false;
        return $content;
    }
    if (cindynow_ml_is_admin_screen()) {
        return $content;
    }
    $lang = cindynow_ml_get_lang();
    if ($lang === 'en') {
        return $content;
    }

    global $post;
    if (!$post) {
        return $content;
    }

    if ($post->post_type === 'product') {
        $translated = cindynow_ml_get_product_field($post->ID, 'desc', $lang);
        return $translated !== '' ? $translated : $content;
    }

    if ($post->post_type === 'page' || $post->post_type === 'post') {
        $mode = cindynow_ml_get_page_translation_mode($post->ID);
        if ($mode === 'block-dictionary') {
            return cindynow_ml_translate_html($content, $lang);
        }

        $manual = get_post_meta($post->ID, "_cindy_ml_{$lang}_content", true);
        if (is_string($manual) && trim($manual) !== '') {
            return $manual;
        }
        if ($post->post_type === 'page') {
            $slug = $post->post_name;
            $dict = cindynow_ml_get_translations();
            if (isset($dict['pages'][$slug][$lang]['content'])) {
                return $dict['pages'][$slug][$lang]['content'];
            }
            if (isset($dict['pages'][$slug][$lang]['replacements'])) {
                return strtr($content, $dict['pages'][$slug][$lang]['replacements']);
            }
        }
    }

    return cindynow_ml_translate_html($content, $lang);
}, 25);

// ============================================================
// BLOCK TEMPLATE PARTS, NAVIGATION, PATTERNS AND THEME PERKS
// ============================================================
add_filter('render_block', function ($block_content, $block) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en' || !empty($GLOBALS['cindynow_ml_in_independent_page'])) {
        return $block_content;
    }
    $name    = isset($block['blockName']) ? $block['blockName'] : '';
    // Leaf-focused block targets prevent redundant multi-pass scanning of nested container blocks.
    $targets = array(
        'core/navigation-link',
        'core/navigation-submenu',
        'core/paragraph',
        'core/heading',
        'core/list',
        'core/list-item',
        'core/button',
        'core/search',
        'core/html',
        'core/shortcode',
        'core/query-title',
        'core/post-excerpt',
        'core/post-terms',
        'core/site-tagline',
        'woocommerce/add-to-cart-form',
        'woocommerce/product-meta',
        'woocommerce/product-button',
        'woocommerce/product-sale-badge',
        'woocommerce/breadcrumbs',
        'woocommerce/product-categories',
    );
    if (in_array($name, $targets, true)) {
        return cindynow_ml_translate_html($block_content);
    }
    return $block_content;
}, 25, 2);

// Translate the single product perks box added by the theme via output buffering around that hook.
add_action('woocommerce_after_add_to_cart_form', function () {
    if (!cindynow_ml_is_admin_screen() && cindynow_ml_get_lang() !== 'en') {
        ob_start();
    }
}, 20);

add_action('woocommerce_after_add_to_cart_form', function () {
    if (!cindynow_ml_is_admin_screen() && cindynow_ml_get_lang() !== 'en') {
        $html = ob_get_clean();
        echo cindynow_ml_translate_html($html);
    }
}, 30);

// ============================================================
// CATEGORIES, ATTRIBUTES, VARIATION LABELS, SHIPPING & PAYMENT
// ============================================================
add_filter('get_term', function ($term, $taxonomy) {
    if (cindynow_ml_is_admin_screen() || !($term instanceof WP_Term)) {
        return $term;
    }
    $lang = cindynow_ml_get_lang();
    if ($lang === 'en') {
        return $term;
    }

    if ($taxonomy === 'product_cat' || $taxonomy === 'product_tag') {
        $manual_name = cindynow_ml_get_term_meta_translation($term->term_id, 'name', $lang);
        $manual_desc = cindynow_ml_get_term_meta_translation($term->term_id, 'desc', $lang);
        $dict        = cindynow_ml_get_translations();
        $dict_cat    = ($taxonomy === 'product_cat' && isset($dict['categories'][$term->slug][$lang])) ? $dict['categories'][$term->slug][$lang] : null;

        $final_name = $manual_name;
        if ($final_name === '' && $dict_cat && !empty($dict_cat['name'])) {
            $final_name = $dict_cat['name'];
        }
        if ($final_name === '') {
            $map = cindynow_ml_get_string_map($lang);
            $cand = cindynow_ml_translate_text($term->name, $lang, $map);
            if ($cand !== $term->name) {
                $final_name = $cand;
            }
        }

        $final_desc = $manual_desc;
        if ($final_desc === '' && $dict_cat && isset($dict_cat['desc'])) {
            $final_desc = $dict_cat['desc'];
        }

        if ($final_name !== '' || $final_desc !== '') {
            $clone = clone $term;
            if ($final_name !== '') {
                $clone->name = $final_name;
            }
            if ($final_desc !== '') {
                $clone->description = $final_desc;
            }
            return $clone;
        }
    }

    if (strpos((string) $taxonomy, 'pa_') === 0) {
        $manual_attr = cindynow_ml_get_term_meta_translation($term->term_id, 'name', $lang);
        $translated_attr = ($manual_attr !== '') ? $manual_attr : cindynow_ml_translate_attribute_value($term->name, $lang);
        if ($translated_attr !== $term->name) {
            $clone       = clone $term;
            $clone->name = $translated_attr;
            return $clone;
        }
    }

    return $term;
}, 20, 2);

function cindynow_ml_translate_attribute_value($label, $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($lang === 'en' || !is_string($label) || $label === '') {
        return $label;
    }
    $dict = cindynow_ml_get_translations();
    if (isset($dict['attributes'][$label][$lang])) {
        return $dict['attributes'][$label][$lang];
    }
    if (preg_match('/^Art Design (\d+)$/i', $label, $m)) {
        if ($lang === 'es') {
            return 'Diseño Artístico ' . $m[1];
        }
        if ($lang === 'zh') {
            return '艺术画芯 ' . $m[1];
        }
    }
    $map = cindynow_ml_get_string_map($lang);
    if (isset($map[$label])) {
        return $map[$label];
    }
    return $label;
}

add_filter('woocommerce_attribute_label', function ($label, $name = '', $product = null) {
    if (cindynow_ml_is_admin_screen()) {
        return $label;
    }
    $saved = cindynow_ml_get_saved_attribute_label($name !== '' ? $name : $label);
    if ($saved !== '') {
        return $saved;
    }
    return cindynow_ml_translate_attribute_value($label);
}, 20, 3);

add_filter('woocommerce_variation_option_name', function ($name, $term = null, $attribute = '', $product = null) {
    if (cindynow_ml_is_admin_screen()) {
        return $name;
    }
    if ($term instanceof WP_Term) {
        $manual = cindynow_ml_get_term_meta_translation($term->term_id, 'name');
        if ($manual !== '') {
            return $manual;
        }
    } elseif (is_string($attribute) && strpos($attribute, 'pa_') === 0 && taxonomy_exists($attribute)) {
        $found = get_term_by('name', $name, $attribute);
        if (!$found) {
            $found = get_term_by('slug', $name, $attribute);
        }
        if ($found instanceof WP_Term) {
            $manual = cindynow_ml_get_term_meta_translation($found->term_id, 'name');
            if ($manual !== '') {
                return $manual;
            }
        }
    }
    return cindynow_ml_translate_attribute_value($name);
}, 20, 4);

add_filter('woocommerce_package_rates', function ($rates) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en') {
        return $rates;
    }
    foreach ($rates as $rate) {
        if (method_exists($rate, 'get_label') && method_exists($rate, 'set_label')) {
            $rate->set_label(cindynow_ml_translate_html($rate->get_label()));
        }
    }
    return $rates;
}, 20);

add_filter('woocommerce_gateway_title', function ($title) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en') {
        return $title;
    }
    return cindynow_ml_translate_html($title);
}, 20);

add_filter('woocommerce_gateway_description', function ($desc) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en') {
        return $desc;
    }
    return cindynow_ml_translate_html($desc);
}, 20);

add_filter('option_woocommerce_cod_settings', function ($value) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en' || !is_array($value)) {
        return $value;
    }
    foreach (array('title', 'description', 'instructions') as $k) {
        if (!empty($value[$k]) && is_string($value[$k])) {
            $value[$k] = cindynow_ml_translate_html($value[$k]);
        }
    }
    return $value;
}, 20);

// ============================================================
// ADMIN METABOX: Easy manual override for ES & ZH on Products, Pages & Posts
// ============================================================
add_action('add_meta_boxes', function () {
    add_meta_box(
        'cindynow_ml_metabox',
        '多语言翻译（西班牙语 / 简体中文）',
        'cindynow_ml_render_metabox',
        array('product', 'page', 'post'),
        'normal',
        'default'
    );
});

function cindynow_ml_render_metabox($post) {
    wp_nonce_field('cindynow_ml_save_meta', 'cindynow_ml_nonce');
    $is_product = ($post->post_type === 'product');

    $fields = array(
        'es' => array('label' => '西班牙语（Español）'),
        'zh' => array('label' => '简体中文（中文）'),
    );

    echo '<p style="color:#666;margin-top:0;">如留空，系统会自动使用内置翻译或默认英文；填写后将优先显示你在这里保存的翻译内容。</p>';
    if (!$is_product) {
        $mode_val = get_post_meta($post->ID, '_cindy_ml_translation_mode', true);
        echo '<p style="margin:0 0 12px;"><label style="font-weight:600;margin-right:8px;">页面翻译模式：</label>';
        echo '<select name="_cindy_ml_translation_mode">';
        echo '<option value=""' . selected($mode_val, '', false) . '>自动（首页走词典实时翻译，普通页走独立字段）</option>';
        echo '<option value="field-translation"' . selected($mode_val, 'field-translation', false) . '>独立三语字段（field-translation）</option>';
        echo '<option value="block-dictionary"' . selected($mode_val, 'block-dictionary', false) . '>单套区块 + 词典实时翻译（block-dictionary）</option>';
        if ($post->post_type === 'page') {
            echo '<option value="block-independent"' . selected($mode_val, 'block-independent', false) . '>独立多语言 Gutenberg 区块页面（block-independent）</option>';
        }
        echo '</select></p>';
        if ($post->post_type === 'page' && function_exists('cindynow_ml_render_block_independent_controls')) {
            cindynow_ml_render_block_independent_controls($post);
        }
    }
    echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">';

    foreach ($fields as $code => $cfg) {
        $title_key = $is_product ? "_cindy_ml_{$code}_name" : "_cindy_ml_{$code}_title";
        $short_key = "_cindy_ml_{$code}_short";
        $desc_key  = $is_product ? "_cindy_ml_{$code}_desc" : "_cindy_ml_{$code}_content";

        $t_val = get_post_meta($post->ID, $title_key, true);
        $s_val = get_post_meta($post->ID, $short_key, true);
        $d_val = get_post_meta($post->ID, $desc_key, true);

        echo '<div style="background:#fafafa;border:1px solid #e2e2e2;border-radius:8px;padding:12px;">';
        echo '<h4 style="margin:0 0 10px;">' . esc_html($cfg['label']) . '</h4>';

        echo '<p style="margin:0 0 8px;"><label style="display:block;font-weight:600;margin-bottom:4px;">标题</label>';
        echo '<input type="text" name="' . esc_attr($title_key) . '" value="' . esc_attr($t_val) . '" style="width:100%;" /></p>';

        if ($is_product) {
            echo '<p style="margin:0 0 8px;"><label style="display:block;font-weight:600;margin-bottom:4px;">简短介绍</label>';
            echo '<textarea name="' . esc_attr($short_key) . '" rows="3" style="width:100%;">' . esc_textarea($s_val) . '</textarea></p>';
        }

        echo '<p style="margin:0;"><label style="display:block;font-weight:600;margin-bottom:4px;">详细内容（支持 HTML）</label>';
        echo '<textarea name="' . esc_attr($desc_key) . '" rows="5" style="width:100%;">' . esc_textarea($d_val) . '</textarea></p>';

        echo '</div>';
    }
    echo '</div>';
}

add_action('save_post', function ($post_id) {
    if (!isset($_POST['cindynow_ml_nonce']) || !wp_verify_nonce(wp_unslash($_POST['cindynow_ml_nonce']), 'cindynow_ml_save_meta')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $keys = array(
        '_cindy_ml_es_name', '_cindy_ml_es_title', '_cindy_ml_es_short', '_cindy_ml_es_desc', '_cindy_ml_es_content',
        '_cindy_ml_zh_name', '_cindy_ml_zh_title', '_cindy_ml_zh_short', '_cindy_ml_zh_desc', '_cindy_ml_zh_content',
    );
    foreach ($keys as $k) {
        if (isset($_POST[$k])) {
            $val = wp_kses_post(wp_unslash($_POST[$k]));
            if (trim($val) === '') {
                delete_post_meta($post_id, $k);
            } else {
                update_post_meta($post_id, $k, $val);
            }
        }
    }

    if (isset($_POST['_cindy_ml_translation_mode'])) {
        $mode = sanitize_key(wp_unslash($_POST['_cindy_ml_translation_mode']));
        if ($mode === 'field-translation' || $mode === 'block-dictionary' || $mode === 'block-independent') {
            update_post_meta($post_id, '_cindy_ml_translation_mode', $mode);
        } else {
            delete_post_meta($post_id, '_cindy_ml_translation_mode');
        }
    }

    if (function_exists('cindynow_ml_save_block_independent_meta')) {
        cindynow_ml_save_block_independent_meta($post_id);
    }
});

// ============================================================
// ADMIN SETTINGS PAGE: Custom Phrase Dictionary (Works on Any Theme)
// ============================================================
add_action('admin_menu', function () {
    add_options_page(
        '多语言翻译设置',
        '多语言翻译',
        'manage_options',
        'cindynow-multilang-settings',
        'cindynow_ml_render_settings_page'
    );
});

function cindynow_ml_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $saved = false;
    if (isset($_POST['cindynow_ml_settings_nonce']) && wp_verify_nonce(wp_unslash($_POST['cindynow_ml_settings_nonce']), 'cindynow_ml_save_settings')) {
        $ens  = isset($_POST['phrase_en']) && is_array($_POST['phrase_en']) ? wp_unslash($_POST['phrase_en']) : array();
        $ess  = isset($_POST['phrase_es']) && is_array($_POST['phrase_es']) ? wp_unslash($_POST['phrase_es']) : array();
        $zhs  = isset($_POST['phrase_zh']) && is_array($_POST['phrase_zh']) ? wp_unslash($_POST['phrase_zh']) : array();
        $rows = array();

        $count = count($ens);
        for ($i = 0; $i < $count; $i++) {
            $en = isset($ens[$i]) ? sanitize_text_field($ens[$i]) : '';
            $es = isset($ess[$i]) ? sanitize_text_field($ess[$i]) : '';
            $zh = isset($zhs[$i]) ? sanitize_text_field($zhs[$i]) : '';
            if (trim($en) !== '' && (trim($es) !== '' || trim($zh) !== '')) {
                $rows[] = array(
                    'en' => $en,
                    'es' => $es,
                    'zh' => $zh,
                );
            }
        }

        update_option(CINDYNOW_ML_CUSTOM_OPTION, $rows);

        if (isset($_POST['cindynow_ml_url_mode'])) {
            $url_mode = sanitize_key(wp_unslash($_POST['cindynow_ml_url_mode']));
            if ($url_mode === 'prefix' || $url_mode === 'cookie') {
                update_option(CINDYNOW_ML_URL_MODE_OPTION, $url_mode);
            }
        }
        if (function_exists('cindynow_ml_save_attribute_labels_from_post')) {
            cindynow_ml_save_attribute_labels_from_post();
        }
        $saved = true;
    }

    $current_url_mode = function_exists('cindynow_ml_get_url_mode') ? cindynow_ml_get_url_mode() : 'prefix';
    $phrases = get_option(CINDYNOW_ML_CUSTOM_OPTION, array());
    if (!is_array($phrases) || empty($phrases)) {
        $phrases = array(
            array('en' => '', 'es' => '', 'zh' => ''),
        );
    }
    ?>
    <div class="wrap">
        <h1>多语言翻译设置（英文 / 西班牙语 / 简体中文）</h1>
        <?php if ($saved) : ?>
            <div class="notice notice-success is-dismissible"><p>自定义短语翻译已保存，前台切换语言即可立即生效！</p></div>
        <?php endif; ?>

        <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:16px 0;max-width:960px;">
            <h3 style="margin-top:0;">快速使用说明</h3>
            <ul style="list-style:disc;margin-left:20px;line-height:1.8;">
                <li><strong>语言切换按钮位置</strong>：插件会自动在 WooCommerce 迷你购物车旁显示地球仪切换按钮；若当前主题没有迷你购物车，会自动在页面右下角显示悬浮地球仪。也可以用短代码 <code>[cindynow_lang_switcher]</code> 插入到任意位置。</li>
                <li><strong>商品 / 页面 / 文章翻译</strong>：直接编辑任意商品、页面或文章，滚动到编辑器下方的“<strong>多语言翻译（西班牙语 / 简体中文）</strong>”输入框填写即可。</li>
                <li><strong>自定义短语翻译（下方表格）</strong>：适合翻译你自己在顶部公告栏、页脚、导航或任意第三方主题里修改过的短语，优先级高于内置词典。</li>
            </ul>
        </div>

        <form method="post" style="max-width:960px;">
            <?php wp_nonce_field('cindynow_ml_save_settings', 'cindynow_ml_settings_nonce'); ?>

            <h2>URL 路由与多语言 SEO 模式</h2>
            <table class="form-table" role="presentation" style="margin-bottom:20px;">
                <tr>
                    <th scope="row"><label for="cindynow_ml_url_mode">前台 URL 模式</label></th>
                    <td>
                        <select name="cindynow_ml_url_mode" id="cindynow_ml_url_mode">
                            <option value="prefix" <?php selected($current_url_mode, 'prefix'); ?>>多语言路径前缀模式（/en/、/es/、/zh/ + hreflang + Canonical + Sitemap，推荐）</option>
                            <option value="cookie" <?php selected($current_url_mode, 'cookie'); ?>>经典 Cookie 模式（无路径前缀，仅通过 Cookie 记忆语言）</option>
                        </select>
                        <p class="description">
                            多语言 XML Sitemap 索引地址：<a href="<?php echo esc_url(home_url('/cozy-sitemap.xml')); ?>" target="_blank" rel="noopener"><?php echo esc_html(home_url('/cozy-sitemap.xml')); ?></a>（三语始终共用同一 WooCommerce 商品 ID、SKU、库存与订单体系）。
                        </p>
                    </td>
                </tr>
            </table>

            <?php
            if (function_exists('cindynow_ml_render_attribute_labels_table')) {
                cindynow_ml_render_attribute_labels_table();
            }
            ?>

            <h2>自定义短语对照表</h2>
            <table class="widefat striped" id="cindy-ml-phrase-table" style="margin-bottom:14px;">
                <thead>
                    <tr>
                        <th style="width:32%;">英文原文（需与前台文字一致）</th>
                        <th style="width:30%;">西班牙语（Español）</th>
                        <th style="width:30%;">简体中文</th>
                        <th style="width:8%;">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($phrases as $row) : ?>
                        <tr>
                            <td><input type="text" name="phrase_en[]" value="<?php echo esc_attr(isset($row['en']) ? $row['en'] : ''); ?>" class="regular-text" style="width:100%;" placeholder="例如：Free Shipping Worldwide" /></td>
                            <td><input type="text" name="phrase_es[]" value="<?php echo esc_attr(isset($row['es']) ? $row['es'] : ''); ?>" class="regular-text" style="width:100%;" placeholder="Envío gratis a todo el mundo" /></td>
                            <td><input type="text" name="phrase_zh[]" value="<?php echo esc_attr(isset($row['zh']) ? $row['zh'] : ''); ?>" class="regular-text" style="width:100%;" placeholder="全球免费配送" /></td>
                            <td><button type="button" class="button cindy-ml-remove-row">删除</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <p>
                <button type="button" class="button" id="cindy-ml-add-row">+ 添加一条短语</button>
                &nbsp;
                <button type="submit" class="button button-primary">保存全部翻译</button>
            </p>
        </form>
    </div>

    <script>
    (function () {
        var tbody = document.querySelector('#cindy-ml-phrase-table tbody');
        var addBtn = document.getElementById('cindy-ml-add-row');
        if (!tbody || !addBtn) return;

        addBtn.addEventListener('click', function () {
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="text" name="phrase_en[]" value="" class="regular-text" style="width:100%;" placeholder="英文原文" /></td>' +
                '<td><input type="text" name="phrase_es[]" value="" class="regular-text" style="width:100%;" placeholder="西班牙语" /></td>' +
                '<td><input type="text" name="phrase_zh[]" value="" class="regular-text" style="width:100%;" placeholder="简体中文" /></td>' +
                '<td><button type="button" class="button cindy-ml-remove-row">删除</button></td>';
            tbody.appendChild(tr);
        });

        tbody.addEventListener('click', function (e) {
            if (e.target.classList.contains('cindy-ml-remove-row')) {
                var rows = tbody.querySelectorAll('tr');
                if (rows.length > 1) {
                    e.target.closest('tr').remove();
                } else {
                    rows[0].querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
                }
            }
        });
    })();
    </script>
    <?php
}
