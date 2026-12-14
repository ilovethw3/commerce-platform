<?php
/**
 * Cozy Multi-Language — Request Language Context & Locale Resolution (Layer 0)
 *
 * Single-request language resolution (?lang= > URL prefix > 30-day Cookie > 'en'),
 * wp-admin / REST frontend-prefix detection (`cozy_ml_frontend_rest_prefixes`),
 * cache-isolation headers (`Vary: Cookie`, `X-Cozy-Lang`), and frontend locale switching.
 *
 * Unidirectional dependencies: WordPress Core + plugin constants only.
 *
 * @package CozyMultiLanguage
 * @since   3.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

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

/**
 * Expose active storefront language via a decoupled filter for themes and companion plugins.
 */
add_filter('cozy_ml_current_lang', function () {
    return cindynow_ml_get_lang();
});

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
