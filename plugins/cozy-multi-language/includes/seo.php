<?php
/**
 * Cozy Multi-Language — Phase 2 Multilingual SEO & XML Sitemap Module (P2-02)
 *
 * Outputs:
 *   - <link rel="alternate" hreflang="en|es|zh-Hans|x-default" />
 *   - Language-specific self-referencing <link rel="canonical" /> (WP Core + Yoast SEO)
 *   - Multilingual <meta name="description"> (Yoast + standalone fallback)
 *   - Multilingual Product JSON-LD structured data (WooCommerce + Yoast schema graph)
 *   - Multilingual XML Sitemap (/cozy-sitemap.xml + /cozy-sitemap-{en|es|zh}.xml)
 *
 * @package CozyMultiLanguage
 * @since   3.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Map internal language codes to BCP-47 hreflang tags.
 */
function cindynow_ml_hreflang_code($lang) {
    $map = array(
        'en' => 'en',
        'es' => 'es',
        'zh' => 'zh-Hans',
    );
    return isset($map[$lang]) ? $map[$lang] : 'en';
}

/**
 * Determine whether the current frontend request is an indexable SEO page
 * (excludes 404, search, and WooCommerce cart/checkout/account utility pages).
 */
function cindynow_ml_is_indexable_seo_page() {
    if (cindynow_ml_is_admin_screen() || is_404() || is_search() || is_feed()) {
        return false;
    }
    if (function_exists('is_cart') && is_cart()) {
        return false;
    }
    if (function_exists('is_checkout') && is_checkout()) {
        return false;
    }
    if (function_exists('is_account_page') && is_account_page()) {
        return false;
    }
    return true;
}

/**
 * Resolve the current page's clean unprefixed canonical URL (without query strings).
 */
function cindynow_ml_get_current_clean_url() {
    if (is_front_page()) {
        return home_url('/');
    }
    if (is_singular()) {
        $url = get_permalink(get_queried_object_id());
        if (is_string($url) && $url !== '') {
            $parsed = wp_parse_url($url);
            $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
            return home_url($path);
        }
    }
    if (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_permalink')) {
        $url    = wc_get_page_permalink('shop');
        $parsed = wp_parse_url($url);
        $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/shop/';
        return home_url($path);
    }
    if (is_tax() || is_category() || is_tag()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $url = get_term_link($term);
            if (!is_wp_error($url)) {
                $parsed = wp_parse_url($url);
                $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
                return home_url($path);
            }
        }
    }

    $orig   = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : '/';
    $qpos   = strpos($orig, '?');
    $path   = ($qpos === false) ? $orig : substr($orig, 0, $qpos);
    $clean  = cindynow_ml_strip_lang_prefix($path);
    return home_url($clean);
}

/**
 * Output <link rel="alternate" hreflang="..."> tags in <head> when prefix mode is active.
 */
add_action('wp_head', function () {
    if (!cindynow_ml_is_prefix_mode() || !cindynow_ml_is_indexable_seo_page()) {
        return;
    }

    $clean_url = cindynow_ml_get_current_clean_url();
    $langs     = cindynow_ml_languages();

    echo "\n<!-- Cozy Multi-Language hreflang -->\n";
    foreach (array_keys($langs) as $code) {
        $href     = cindynow_ml_localize_url($clean_url, $code, true);
        $hreflang = cindynow_ml_hreflang_code($code);
        echo '<link rel="alternate" hreflang="' . esc_attr($hreflang) . '" href="' . esc_url($href) . "\" />\n";
    }
    $default_href = cindynow_ml_localize_url($clean_url, 'en', true);
    echo '<link rel="alternate" hreflang="x-default" href="' . esc_url($default_href) . "\" />\n";
}, 2);

/**
 * Self-referencing language-specific canonical URL (WordPress Core & Yoast SEO).
 */
add_filter('get_canonical_url', function ($canonical_url) {
    if (cindynow_ml_is_admin_screen() || !cindynow_ml_is_prefix_mode() || empty($canonical_url)) {
        return $canonical_url;
    }
    return cindynow_ml_localize_url($canonical_url, cindynow_ml_get_lang(), true);
}, 99);

add_filter('wpseo_canonical', function ($canonical) {
    if (cindynow_ml_is_admin_screen() || !cindynow_ml_is_prefix_mode() || empty($canonical)) {
        return $canonical;
    }
    return cindynow_ml_localize_url($canonical, cindynow_ml_get_lang(), true);
}, 99);

add_filter('wpseo_opengraph_url', function ($url) {
    if (cindynow_ml_is_admin_screen() || !cindynow_ml_is_prefix_mode() || empty($url)) {
        return $url;
    }
    return cindynow_ml_localize_url($url, cindynow_ml_get_lang(), true);
}, 99);

add_filter('wpseo_locale', function ($locale) {
    if (cindynow_ml_is_admin_screen()) {
        return $locale;
    }
    $lang  = cindynow_ml_get_lang();
    $langs = cindynow_ml_languages();
    return isset($langs[$lang]['locale']) ? $langs[$lang]['locale'] : $locale;
}, 99);

/**
 * Resolve localized meta description for current page/product/category.
 */
function cindynow_ml_get_localized_meta_description($fallback = '', $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($lang === 'en') {
        return $fallback;
    }

    $maps = cindynow_ml_get_string_maps($lang);

    if (is_singular('product')) {
        $pid   = get_queried_object_id();
        $short = cindynow_ml_get_product_field($pid, 'short', $lang);
        if ($short === '') {
            $short = cindynow_ml_get_product_field($pid, 'desc', $lang);
        }
        if ($short !== '') {
            return wp_trim_words(wp_strip_all_tags($short), 28, '...');
        }
    }

    if (is_front_page()) {
        $tagline = (string) get_bloginfo('description');
        if ($tagline !== '') {
            return cindynow_ml_translate_text($tagline, $lang, $maps);
        }
    }

    if (is_singular(array('page', 'post'))) {
        $pid     = get_queried_object_id();
        $content = get_post_meta($pid, "_cindy_ml_{$lang}_content", true);
        if (is_string($content) && trim($content) !== '') {
            return wp_trim_words(wp_strip_all_tags($content), 28, '...');
        }
    }

    if (is_tax('product_cat')) {
        $term = get_queried_object();
        if ($term instanceof WP_Term && !empty($term->description)) {
            return wp_trim_words(wp_strip_all_tags($term->description), 28, '...');
        }
    }

    if (is_string($fallback) && trim($fallback) !== '') {
        return cindynow_ml_translate_text($fallback, $lang, $maps);
    }

    return $fallback;
}

add_filter('wpseo_metadesc', function ($desc) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en') {
        return $desc;
    }
    return cindynow_ml_get_localized_meta_description($desc);
}, 99);

add_filter('wpseo_opengraph_desc', function ($desc) {
    if (cindynow_ml_is_admin_screen() || cindynow_ml_get_lang() === 'en') {
        return $desc;
    }
    return cindynow_ml_get_localized_meta_description($desc);
}, 99);

// Standalone meta description fallback when Yoast SEO is not installed.
add_action('wp_head', function () {
    if (defined('WPSEO_VERSION') || !cindynow_ml_is_indexable_seo_page()) {
        return;
    }
    $desc = cindynow_ml_get_localized_meta_description((string) get_bloginfo('description'));
    if (is_string($desc) && trim($desc) !== '') {
        echo '<meta name="description" content="' . esc_attr(trim($desc)) . "\" />\n";
    }
}, 5);

/**
 * Localize WooCommerce Product JSON-LD structured data (keeps SKU, price & inventory identical).
 */
add_filter('woocommerce_structured_data_product', function ($markup, $product) {
    if (cindynow_ml_is_admin_screen() || !is_array($markup) || !($product instanceof WC_Product)) {
        return $markup;
    }
    $lang = cindynow_ml_get_lang();
    if (cindynow_ml_is_prefix_mode() && !empty($markup['url'])) {
        $markup['url'] = cindynow_ml_localize_url($markup['url'], $lang, true);
    }
    if ($lang !== 'en') {
        $pid  = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
        $name = cindynow_ml_get_product_field($pid, 'name', $lang);
        $desc = cindynow_ml_get_product_field($pid, 'short', $lang);
        if ($desc === '') {
            $desc = cindynow_ml_get_product_field($pid, 'desc', $lang);
        }
        if ($name !== '') {
            $markup['name'] = $name;
        }
        if ($desc !== '') {
            $markup['description'] = wp_strip_all_tags($desc);
        }
    }
    return $markup;
}, 99, 2);

/**
 * Localize Yoast SEO JSON-LD Schema Graph URLs, inLanguage, and WebPage/Product titles.
 */
add_filter('wpseo_schema_graph', function ($graph) {
    if (cindynow_ml_is_admin_screen() || !is_array($graph)) {
        return $graph;
    }
    $lang     = cindynow_ml_get_lang();
    $hreflang = cindynow_ml_hreflang_code($lang);
    $maps     = ($lang !== 'en') ? cindynow_ml_get_string_maps($lang) : array();

    foreach ($graph as &$piece) {
        if (!is_array($piece)) {
            continue;
        }
        if (isset($piece['inLanguage'])) {
            $piece['inLanguage'] = $hreflang;
        }
        if (cindynow_ml_is_prefix_mode() && !empty($piece['url']) && is_string($piece['url'])) {
            $piece['url'] = cindynow_ml_localize_url($piece['url'], $lang, true);
        }
        if ($lang !== 'en') {
            if (!empty($piece['name']) && is_string($piece['name'])) {
                $piece['name'] = cindynow_ml_translate_document_title_string($piece['name'], $lang);
            }
            if (!empty($piece['description']) && is_string($piece['description'])) {
                $piece['description'] = cindynow_ml_translate_text($piece['description'], $lang, $maps);
            }
        }
    }
    unset($piece);

    return $graph;
}, 99);

/**
 * Collect indexable clean (unprefixed) URLs for the multilingual XML sitemap.
 *
 * @return array<int, array{loc: string, lastmod: string}>
 */
function cindynow_ml_collect_sitemap_entries() {
    $entries = array();
    $seen    = array();

    $add = function ($url, $lastmod = '') use (&$entries, &$seen) {
        $parsed = wp_parse_url($url);
        $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
        $clean  = home_url($path);
        if (isset($seen[$clean])) {
            return;
        }
        $seen[$clean] = true;
        $entries[]    = array(
            'loc'     => $clean,
            'lastmod' => $lastmod,
        );
    };

    // 1. Homepage & Shop archive
    $add(home_url('/'), gmdate('c'));
    if (function_exists('wc_get_page_permalink')) {
        $shop = wc_get_page_permalink('shop');
        if (is_string($shop) && $shop !== '') {
            $add($shop, gmdate('c'));
        }
    }

    // Utility WooCommerce page IDs excluded from SEO sitemap
    $exclude_ids = array();
    if (function_exists('wc_get_page_id')) {
        foreach (array('cart', 'checkout', 'myaccount') as $wc_pg) {
            $id = (int) wc_get_page_id($wc_pg);
            if ($id > 0) {
                $exclude_ids[] = $id;
            }
        }
    }

    // 2. Published Products, Pages & Posts
    $posts = get_posts(array(
        'post_type'      => array('product', 'page', 'post'),
        'post_status'    => 'publish',
        'posts_per_page' => 500,
        'post__not_in'   => $exclude_ids,
        'orderby'        => 'modified',
        'order'          => 'DESC',
        'no_found_rows'  => true,
    ));
    foreach ($posts as $p) {
        if (function_exists('cindynow_ml_is_variant_clone_page') && cindynow_ml_is_variant_clone_page($p->ID)) {
            continue;
        }
        $add(get_permalink($p), get_post_modified_time('c', true, $p));
    }

    // 3. Non-empty WooCommerce product categories
    if (taxonomy_exists('product_cat')) {
        $terms = get_terms(array(
            'taxonomy'   => 'product_cat',
            'hide_empty' => true,
        ));
        if (is_array($terms)) {
            foreach ($terms as $term) {
                $turl = get_term_link($term);
                if (!is_wp_error($turl)) {
                    $add($turl, gmdate('c'));
                }
            }
        }
    }

    return $entries;
}

/**
 * Serve multilingual XML Sitemap Index (/cozy-sitemap.xml) and per-language sitemaps
 * (/cozy-sitemap-en.xml, /cozy-sitemap-es.xml, /cozy-sitemap-zh.xml) with xhtml:link hreflang.
 */
add_action('parse_request', function () {
    if (is_admin() || (defined('WP_CLI') && WP_CLI)) {
        return;
    }

    $orig = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : '';
    $qpos = strpos($orig, '?');
    $path = ($qpos === false) ? $orig : substr($orig, 0, $qpos);

    if (!preg_match('#^/cozy-sitemap(?:-(en|es|zh))?\.xml$#i', $path, $m)) {
        return;
    }

    $target_lang = isset($m[1]) ? strtolower($m[1]) : '';
    $langs       = array_keys(cindynow_ml_languages());

    status_header(200);
    header('Content-Type: application/xml; charset=UTF-8');
    header('X-Robots-Tag: noindex, follow');

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";

    if ($target_lang === '') {
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        $now = gmdate('c');
        foreach ($langs as $code) {
            echo "  <sitemap>\n";
            echo '    <loc>' . esc_url(home_url("/cozy-sitemap-{$code}.xml")) . "</loc>\n";
            echo '    <lastmod>' . esc_html($now) . "</lastmod>\n";
            echo "  </sitemap>\n";
        }
        echo "</sitemapindex>\n";
        exit;
    }

    $entries = cindynow_ml_collect_sitemap_entries();
    echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    foreach ($entries as $item) {
        $loc = cindynow_ml_localize_url($item['loc'], $target_lang, true);
        echo "  <url>\n";
        echo '    <loc>' . esc_url($loc) . "</loc>\n";
        if (!empty($item['lastmod'])) {
            echo '    <lastmod>' . esc_html($item['lastmod']) . "</lastmod>\n";
        }
        foreach ($langs as $code) {
            $alt = cindynow_ml_localize_url($item['loc'], $code, true);
            echo '    <xhtml:link rel="alternate" hreflang="' . esc_attr(cindynow_ml_hreflang_code($code)) . '" href="' . esc_url($alt) . "\" />\n";
        }
        echo '    <xhtml:link rel="alternate" hreflang="x-default" href="' . esc_url(cindynow_ml_localize_url($item['loc'], 'en', true)) . "\" />\n";
        echo "  </url>\n";
    }
    echo "</urlset>\n";
    exit;
}, 1);

/**
 * Advertise multilingual sitemap index in virtual robots.txt when prefix mode is active.
 */
add_filter('robots_txt', function ($output) {
    if (!cindynow_ml_is_prefix_mode()) {
        return $output;
    }
    $line = 'Sitemap: ' . home_url('/cozy-sitemap.xml');
    if (strpos($output, $line) === false) {
        $output = rtrim($output) . "\n" . $line . "\n";
    }
    return $output;
}, 20);
