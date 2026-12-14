<?php
/**
 * Cozy Multi-Language — Phase 2 URL Prefix Routing Module (P2-01)
 *
 * Provides clean /en/, /es/, /zh/ URL prefixes with full WooCommerce & Cookie
 * compatibility while keeping a single shared product ID, SKU, inventory, and
 * order system across all languages.
 *
 * @package CozyMultiLanguage
 * @since   3.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('CINDYNOW_ML_URL_MODE_OPTION')) {
    define('CINDYNOW_ML_URL_MODE_OPTION', 'cindynow_ml_url_mode');
}

/**
 * Return active URL routing mode: 'prefix' (/en/, /es/, /zh/) or 'cookie' (legacy clean URLs).
 */
function cindynow_ml_get_url_mode() {
    $mode = get_option(CINDYNOW_ML_URL_MODE_OPTION, 'prefix');
    return ($mode === 'cookie') ? 'cookie' : 'prefix';
}

/**
 * Whether language URL prefix routing (/en/, /es/, /zh/) is enabled.
 */
function cindynow_ml_is_prefix_mode() {
    return cindynow_ml_get_url_mode() === 'prefix';
}

/**
 * Check whether a URL path belongs to a system/API/static route that must never be prefixed.
 */
function cindynow_ml_is_excluded_path($path) {
    $path = '/' . ltrim((string) $path, '/');

    $excluded_prefixes = array(
        '/wp-admin',
        '/wp-login.php',
        '/wp-content',
        '/wp-includes',
        '/wp-json',
        '/wp-cron.php',
        '/wp-signup.php',
        '/wp-activate.php',
        '/xmlrpc.php',
        '/robots.txt',
        '/favicon.ico',
        '/sitemap',
        '/cozy-sitemap',
        '/wp-sitemap',
        '/feed',
    );
    foreach ($excluded_prefixes as $prefix) {
        if (stripos($path, $prefix) === 0) {
            return true;
        }
    }

    // Never prefix static file extensions or XML sitemaps.
    if (preg_match('/\.(?:css|js|mjs|map|png|jpe?g|gif|webp|avif|svg|ico|woff2?|ttf|eot|pdf|zip|gz|xml|txt|json|php)$/i', $path)) {
        return true;
    }

    return false;
}

/**
 * Strip leading /en, /es, or /zh prefix from a URL path.
 */
function cindynow_ml_strip_lang_prefix($path) {
    $path = '/' . ltrim((string) $path, '/');
    if (preg_match('#^/(en|es|zh)(?:/(.*)|$)#i', $path, $m)) {
        $rest = isset($m[2]) ? $m[2] : '';
        return '/' . ltrim($rest, '/');
    }
    return $path;
}

/**
 * Convert a same-site frontend URL or relative path into a language-prefixed URL.
 * Returns untouched URL for admin, REST API, static assets, external domains, or cookie mode.
 */
function cindynow_ml_localize_url($url, $lang = null, $force_prefix = false) {
    if (!is_string($url) || $url === '') {
        return $url;
    }
    if (!$force_prefix && !cindynow_ml_is_prefix_mode()) {
        return $url;
    }

    $allowed = cindynow_ml_languages();
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if (!isset($allowed[$lang])) {
        $lang = 'en';
    }

    // Skip fragment-only, mailto, tel, javascript, protocol-relative URLs.
    if (preg_match('/^(?:#|mailto:|tel:|javascript:|data:|\/\/)/i', $url)) {
        return $url;
    }

    $is_relative = ($url[0] === '/');
    $parsed      = wp_parse_url($url);
    if (!is_array($parsed)) {
        return $url;
    }

    if (!$is_relative) {
        $home_host = wp_parse_url(home_url('/'), PHP_URL_HOST);
        $url_host  = isset($parsed['host']) ? $parsed['host'] : '';
        if ($url_host === '' || strcasecmp($url_host, (string) $home_host) !== 0) {
            return $url;
        }
    }

    $path = isset($parsed['path']) ? $parsed['path'] : '/';
    if (cindynow_ml_is_excluded_path($path)) {
        return $url;
    }

    // Do not prefix explicit REST / AJAX query links.
    if (!empty($parsed['query']) && preg_match('/(?:^|&)(?:wc-ajax|rest_route)=/i', $parsed['query'])) {
        return $url;
    }

    $clean_path = cindynow_ml_strip_lang_prefix($path);
    $new_path   = '/' . $lang . ($clean_path === '/' ? '/' : $clean_path);

    $rebuilt = '';
    if (!$is_relative) {
        $scheme  = isset($parsed['scheme']) ? $parsed['scheme'] : (is_ssl() ? 'https' : 'http');
        $rebuilt = $scheme . '://' . $parsed['host'];
        if (!empty($parsed['port'])) {
            $rebuilt .= ':' . $parsed['port'];
        }
    }
    $rebuilt .= $new_path;
    if (isset($parsed['query']) && $parsed['query'] !== '') {
        $rebuilt .= '?' . $parsed['query'];
    }
    if (isset($parsed['fragment']) && $parsed['fragment'] !== '') {
        $rebuilt .= '#' . $parsed['fragment'];
    }

    return $rebuilt;
}

/**
 * Rewrite same-site frontend <a href="..."> links inside rendered HTML to preserve /{lang}/.
 */
function cindynow_ml_localize_html_links($html, $lang = null) {
    if (!is_string($html) || $html === '' || !cindynow_ml_is_prefix_mode() || cindynow_ml_is_admin_screen()) {
        return $html;
    }
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }

    return preg_replace_callback(
        '/(<a\b[^>]*\bhref=)(["\'])([^"\']+)\2/i',
        function ($m) use ($lang) {
            $href = $m[3];
            // Never alter language switcher links (they intentionally point to other languages).
            if (strpos($href, '?lang=') !== false || strpos($href, '&lang=') !== false) {
                return $m[0];
            }
            $localized = cindynow_ml_localize_url($href, $lang);
            return $m[1] . $m[2] . esc_url($localized) . $m[2];
        },
        $html
    );
}

/**
 * Early bootstrap: detect leading /en/, /es/, /zh/ prefix on REQUEST_URI, record active URL
 * language, and strip the prefix transparently before WP::parse_request() runs so every
 * WordPress and WooCommerce endpoint resolves natively without fragile duplicate rewrite rules.
 */
function cindynow_ml_bootstrap_url_routing() {
    if (defined('WP_CLI') && WP_CLI) {
        return;
    }
    if (!isset($_SERVER['REQUEST_URI'])) {
        return;
    }

    $raw_uri = (string) $_SERVER['REQUEST_URI'];
    $GLOBALS['cindynow_ml_original_request_uri'] = $raw_uri;

    $qpos  = strpos($raw_uri, '?');
    $path  = ($qpos === false) ? $raw_uri : substr($raw_uri, 0, $qpos);
    $query = ($qpos === false) ? '' : substr($raw_uri, $qpos);

    if (cindynow_ml_is_excluded_path($path)) {
        return;
    }

    if (preg_match('#^/(en|es|zh)(?:/(.*)|$)#i', $path, $m)) {
        $url_lang = strtolower($m[1]);
        $rest     = isset($m[2]) ? $m[2] : '';

        // Never strip if the inner path is an excluded system endpoint (e.g. /en/wp-admin).
        if ($rest !== '' && cindynow_ml_is_excluded_path('/' . $rest)) {
            return;
        }

        $GLOBALS['cindynow_ml_url_lang'] = $url_lang;

        // Track bare /en, /es, /zh (missing trailing slash) so wp_loaded can canonicalize to /xx/.
        if ($path === '/' . $url_lang) {
            $GLOBALS['cindynow_ml_needs_trailing_slash'] = true;
        }

        $stripped = '/' . ltrim($rest, '/');
        $_SERVER['REQUEST_URI'] = $stripped . $query;
    }
}
cindynow_ml_bootstrap_url_routing();

/**
 * Helper: clear WooCommerce cached shipping labels when active language changes.
 */
function cindynow_ml_clear_wc_shipping_cache() {
    if (!function_exists('WC')) {
        return;
    }
    if (method_exists(WC(), 'initialize_session') && !WC()->session) {
        WC()->initialize_session();
    }
    if (WC()->session && method_exists(WC()->session, 'get_session_data')) {
        foreach (array_keys((array) WC()->session->get_session_data()) as $sk) {
            if (strpos($sk, 'shipping_for_package_') === 0) {
                WC()->session->__unset($sk);
            }
        }
    }
}

/**
 * Helper: persist language choice to the 30-day cindynow_lang cookie.
 */
function cindynow_ml_set_lang_cookie($lang) {
    if (!headers_sent()) {
        setcookie(
            CINDYNOW_ML_COOKIE,
            $lang,
            time() + 30 * DAY_IN_SECONDS,
            COOKIEPATH ? COOKIEPATH : '/',
            COOKIE_DOMAIN,
            is_ssl(),
            false
        );
    }
    $_COOKIE[CINDYNOW_ML_COOKIE] = $lang;
}

/**
 * Handle ?lang=xx switches, cookie synchronization on /en/ /es/ /zh/ visits, and clean 302
 * redirects from bare unprefixed frontend GET URLs to /{lang}/... when prefix mode is active.
 */
add_action('wp_loaded', function () {
    if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST) || (defined('WP_CLI') && WP_CLI)) {
        return;
    }

    // REST_REQUEST is defined later during parse_request; skip excluded API/system paths early
    // so REST calls with ?lang=es|zh (e.g. /wp-json/commerce-core/v1/*) never receive a 302 redirect.
    $early_uri  = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : (isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/');
    $early_qpos = strpos($early_uri, '?');
    $early_path = ($early_qpos === false) ? $early_uri : substr($early_uri, 0, $early_qpos);
    if (cindynow_ml_is_excluded_path($early_path) || isset($_GET['rest_route'])) {
        return;
    }

    $allowed     = cindynow_ml_languages();
    $is_get      = isset($_SERVER['REQUEST_METHOD']) && strtoupper($_SERVER['REQUEST_METHOD']) === 'GET';
    $prefix_mode = cindynow_ml_is_prefix_mode();

    // 1. Explicit ?lang=xx switch request (works seamlessly in both prefix and cookie modes).
    if (isset($_GET['lang'])) {
        $q = strtolower(sanitize_key(wp_unslash($_GET['lang'])));
        if (isset($allowed[$q])) {
            cindynow_ml_set_lang_cookie($q);
            cindynow_ml_clear_wc_shipping_cache();

            if ($is_get && !headers_sent()) {
                nocache_headers();
                header('Cache-Control: private, no-store, no-cache, must-revalidate');
                header('Vary: Cookie', false);

                $clean_url = remove_query_arg('lang');
                if ($prefix_mode) {
                    $clean_url = cindynow_ml_localize_url($clean_url, $q, true);
                }
                wp_safe_redirect($clean_url, 302);
                exit;
            }
        }
    }

    // 2. If request arrived with a valid URL prefix (/en/, /es/, /zh/), sync cookie + shipping cache.
    if (!empty($GLOBALS['cindynow_ml_url_lang']) && isset($allowed[$GLOBALS['cindynow_ml_url_lang']])) {
        $url_lang    = $GLOBALS['cindynow_ml_url_lang'];
        $cookie_lang = isset($_COOKIE[CINDYNOW_ML_COOKIE]) ? strtolower(sanitize_key(wp_unslash($_COOKIE[CINDYNOW_ML_COOKIE]))) : '';
        if ($cookie_lang !== $url_lang) {
            cindynow_ml_set_lang_cookie($url_lang);
            cindynow_ml_clear_wc_shipping_cache();
        }

        // Canonicalize bare /en, /es, /zh (no trailing slash) -> /en/, /es/, /zh/.
        if ($is_get && !empty($GLOBALS['cindynow_ml_needs_trailing_slash']) && !headers_sent()) {
            $orig   = isset($GLOBALS['cindynow_ml_original_request_uri']) ? $GLOBALS['cindynow_ml_original_request_uri'] : '/' . $url_lang;
            $qpos   = strpos($orig, '?');
            $query  = ($qpos === false) ? '' : substr($orig, $qpos);
            $target = home_url('/' . $url_lang . '/') . $query;
            wp_safe_redirect($target, 301);
            exit;
        }
        return;
    }

    // 3. In prefix mode, redirect bare unprefixed frontend GET URLs (e.g. / or /shop/) to /{lang}/...
    if (!$prefix_mode || !$is_get || headers_sent()) {
        return;
    }

    $raw_uri = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : '/';
    $qpos    = strpos($raw_uri, '?');
    $path    = ($qpos === false) ? $raw_uri : substr($raw_uri, 0, $qpos);

    if (cindynow_ml_is_excluded_path($path)) {
        return;
    }

    // Never redirect WooCommerce transactional query actions or WP preview/REST endpoints.
    $skip_query_keys = array('wc-ajax', 'add-to-cart', 'remove_item', 'undo_item', 'preview', 'rest_route', 'customize_changeset_uuid', 'cozy_sitemap');
    foreach ($skip_query_keys as $qk) {
        if (isset($_GET[$qk])) {
            return;
        }
    }

    $target_lang = cindynow_ml_get_lang();
    $target_url  = cindynow_ml_localize_url(home_url($raw_uri), $target_lang, true);
    if ($target_url !== home_url($raw_uri)) {
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Vary: Cookie', false);
        wp_safe_redirect($target_url, 302);
        exit;
    }
}, 20);

/**
 * Prevent WordPress redirect_canonical from stripping /{lang}/ prefixes or causing loops.
 */
add_filter('redirect_canonical', function ($redirect_url, $requested_url) {
    if (!cindynow_ml_is_prefix_mode() || empty($redirect_url) || cindynow_ml_is_admin_screen()) {
        return $redirect_url;
    }

    $lang      = cindynow_ml_get_lang();
    $localized = cindynow_ml_localize_url($redirect_url, $lang, true);

    $orig_uri      = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : '';
    $orig_full_url = home_url($orig_uri);

    if ($orig_uri !== '' && untrailingslashit($localized) === untrailingslashit($orig_full_url)) {
        return false;
    }

    return $localized;
}, 99, 2);

/**
 * Localize generated WordPress & WooCommerce frontend permalinks in prefix mode.
 */
foreach (array(
    'post_link',
    'page_link',
    'post_type_link',
    'term_link',
    'post_type_archive_link',
    'author_link',
    'woocommerce_get_cart_url',
    'woocommerce_get_checkout_url',
    'woocommerce_get_return_url',
    'woocommerce_get_endpoint_url',
    'woocommerce_breadcrumb_home_url',
) as $cindy_url_hook) {
    add_filter($cindy_url_hook, function ($url) {
        if (cindynow_ml_is_admin_screen() || !cindynow_ml_is_prefix_mode()) {
            return $url;
        }
        return cindynow_ml_localize_url($url);
    }, 20);
}

/**
 * Localize same-site links inside key frontend navigation/branding/CTA blocks in prefix mode.
 */
foreach (array(
    'core/site-title',
    'core/site-logo',
    'core/navigation-link',
    'core/navigation-submenu',
    'core/button',
    'core/paragraph',
    'woocommerce/breadcrumbs',
    'woocommerce/product-categories',
) as $cindy_link_block) {
    add_filter('render_block_' . $cindy_link_block, function ($block_content) {
        if (cindynow_ml_is_admin_screen() || !cindynow_ml_is_prefix_mode()) {
            return $block_content;
        }
        return cindynow_ml_localize_html_links($block_content);
    }, 30);
}
