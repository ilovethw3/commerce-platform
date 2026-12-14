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
    if (is_singular()) {
        $qid = get_queried_object_id();
        if ($qid > 0 && !cindynow_ml_is_indexable_content($qid)) {
            return false;
        }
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
 * Resolve localized meta description for current page/product/category across EN, ES, and ZH.
 */
function cindynow_ml_get_localized_meta_description($fallback = '', $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }

    // Never leak translated SEO/OpenGraph descriptions for draft, private, or password-protected content
    // (even when viewed by an authenticated administrator).
    if (is_singular()) {
        $qid = get_queried_object_id();
        if ($qid > 0 && !cindynow_ml_is_indexable_content($qid)) {
            return '';
        }
    }

    $fallback_clean = is_string($fallback) ? trim($fallback) : '';

    if ($lang === 'en') {
        if ($fallback_clean !== '') {
            return $fallback_clean;
        }
        if (is_singular('product')) {
            $pid     = get_queried_object_id();
            $product = function_exists('wc_get_product') ? wc_get_product($pid) : null;
            if ($product instanceof WC_Product) {
                $raw = $product->get_short_description();
                if (trim((string) $raw) === '') {
                    $raw = $product->get_description();
                }
                if (trim((string) $raw) !== '') {
                    return wp_trim_words(wp_strip_all_tags($raw), 28, '...');
                }
            }
        }
        if (is_tax('product_cat')) {
            $term = get_queried_object();
            if ($term instanceof WP_Term && trim((string) $term->description) !== '') {
                return wp_trim_words(wp_strip_all_tags($term->description), 28, '...');
            }
        }
        if (is_front_page() || (function_exists('is_shop') && is_shop())) {
            $tagline = trim((string) get_bloginfo('description'));
            if ($tagline !== '') {
                return $tagline;
            }
            return sprintf('Shop curated everyday essentials at %s.', (string) get_bloginfo('name'));
        }
        if (is_singular(array('page', 'post'))) {
            $post_obj = get_post(get_queried_object_id());
            if ($post_obj instanceof WP_Post) {
                $raw = trim((string) $post_obj->post_excerpt) !== '' ? $post_obj->post_excerpt : wp_strip_all_tags(strip_shortcodes($post_obj->post_content));
                if (trim((string) $raw) !== '') {
                    return wp_trim_words(trim((string) $raw), 28, '...');
                }
            }
        }
        $tagline = trim((string) get_bloginfo('description'));
        return $tagline !== '' ? $tagline : sprintf('Discover products and collections at %s.', (string) get_bloginfo('name'));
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
        $tagline = trim((string) get_bloginfo('description'));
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
        $post_obj = get_post($pid);
        if ($post_obj instanceof WP_Post) {
            $raw = trim((string) $post_obj->post_excerpt) !== '' ? $post_obj->post_excerpt : wp_strip_all_tags(strip_shortcodes($post_obj->post_content));
            if (trim((string) $raw) !== '') {
                return cindynow_ml_translate_text(wp_trim_words(trim((string) $raw), 28, '...'), $lang, $maps);
            }
        }
    }

    if (is_tax('product_cat')) {
        $term = get_queried_object();
        if ($term instanceof WP_Term && !empty($term->description)) {
            return wp_trim_words(wp_strip_all_tags($term->description), 28, '...');
        }
    }

    if ($fallback_clean !== '') {
        return cindynow_ml_translate_text($fallback_clean, $lang, $maps);
    }

    $tagline = trim((string) get_bloginfo('description'));
    if ($tagline !== '') {
        return cindynow_ml_translate_text($tagline, $lang, $maps);
    }

    return $fallback;
}

add_filter('wpseo_metadesc', function ($desc) {
    if (cindynow_ml_is_admin_screen()) {
        return $desc;
    }
    return cindynow_ml_get_localized_meta_description($desc);
}, 99);

add_filter('wpseo_opengraph_desc', function ($desc) {
    if (cindynow_ml_is_admin_screen()) {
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
    $pid = $product->is_type('variation') ? $product->get_parent_id() : $product->get_id();
    if (!cindynow_ml_is_indexable_content($pid)) {
        return array();
    }
    $lang = cindynow_ml_get_lang();
    if (cindynow_ml_is_prefix_mode() && !empty($markup['url'])) {
        $markup['url'] = cindynow_ml_localize_url($markup['url'], $lang, true);
    }
    if ($lang !== 'en') {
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
 * Helper: translate an individual breadcrumb label in the active language.
 */
function cindynow_ml_translate_breadcrumb_label($label, $lang, $maps, $is_last = false) {
    if (!is_string($label) || trim($label) === '' || $lang === 'en') {
        return $label;
    }

    if ($is_last) {
        if (is_singular('product')) {
            $tr = cindynow_ml_get_product_field(get_queried_object_id(), 'name', $lang);
            if ($tr !== '') {
                return $tr;
            }
        } elseif (is_singular(array('page', 'post'))) {
            $qid = get_queried_object_id();
            if ($qid > 0 && cindynow_ml_can_render_translation($qid, $lang)) {
                $tr = get_post_meta($qid, "_cindy_ml_{$lang}_title", true);
                if (is_string($tr) && trim($tr) !== '') {
                    return trim($tr);
                }
            }
        } elseif (is_tax() || is_category() || is_tag()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term && function_exists('cindynow_ml_get_term_field')) {
                $tr = cindynow_ml_get_term_field($term->term_id, 'name', $lang);
                if ($tr !== '') {
                    return $tr;
                }
            }
        }
    }

    return cindynow_ml_translate_text($label, $lang, $maps);
}

/**
 * Helper: localize page-scoped Yoast Schema @id URLs while keeping site-wide entity IDs
 * (#website, #organization, #/schema/...) stable so graph cross-references stay intact.
 */
function cindynow_ml_localize_schema_id($id, $lang) {
    if (!is_string($id) || $id === '') {
        return $id;
    }
    $fragment = (string) wp_parse_url($id, PHP_URL_FRAGMENT);
    if ($fragment !== '') {
        $lower_frag = strtolower($fragment);
        if (
            $lower_frag === 'website'
            || $lower_frag === 'organization'
            || $lower_frag === 'person'
            || strpos($lower_frag, '/schema/') === 0
        ) {
            return $id;
        }
    }
    return cindynow_ml_localize_url($id, $lang, true);
}

/**
 * Localize Yoast SEO JSON-LD Schema Graph URLs, page-level @id references, inLanguage,
 * WebPage/Product titles, ReadAction targets, and BreadcrumbList itemListElement names & URLs.
 */
add_filter('wpseo_schema_graph', function ($graph) {
    if (cindynow_ml_is_admin_screen() || !is_array($graph)) {
        return $graph;
    }
    if (is_singular()) {
        $qid = get_queried_object_id();
        if ($qid > 0 && !cindynow_ml_is_indexable_content($qid)) {
            return array();
        }
    }
    $lang        = cindynow_ml_get_lang();
    $hreflang    = cindynow_ml_hreflang_code($lang);
    $maps        = ($lang !== 'en') ? cindynow_ml_get_string_maps($lang) : array();
    $prefix_mode = cindynow_ml_is_prefix_mode();

    $id_ref_keys = array('breadcrumb', 'primaryImageOfPage', 'image', 'mainEntityOfPage', 'isPartOf');

    foreach ($graph as &$piece) {
        if (!is_array($piece)) {
            continue;
        }
        if (isset($piece['inLanguage'])) {
            $piece['inLanguage'] = $hreflang;
        }
        if ($prefix_mode) {
            if (!empty($piece['@id']) && is_string($piece['@id'])) {
                $piece['@id'] = cindynow_ml_localize_schema_id($piece['@id'], $lang);
            }
            if (!empty($piece['url']) && is_string($piece['url'])) {
                $piece['url'] = cindynow_ml_localize_url($piece['url'], $lang, true);
            }
            foreach ($id_ref_keys as $ref_key) {
                if (isset($piece[$ref_key]) && is_array($piece[$ref_key]) && !empty($piece[$ref_key]['@id']) && is_string($piece[$ref_key]['@id'])) {
                    $piece[$ref_key]['@id'] = cindynow_ml_localize_schema_id($piece[$ref_key]['@id'], $lang);
                }
            }
            if (!empty($piece['potentialAction']) && is_array($piece['potentialAction'])) {
                foreach ($piece['potentialAction'] as &$action) {
                    if (!is_array($action)) {
                        continue;
                    }
                    $action_types = isset($action['@type']) ? (array) $action['@type'] : array();
                    if (!in_array('ReadAction', $action_types, true) || !isset($action['target'])) {
                        continue;
                    }
                    if (is_array($action['target'])) {
                        foreach ($action['target'] as &$target_url) {
                            if (is_string($target_url) && $target_url !== '') {
                                $target_url = cindynow_ml_localize_url($target_url, $lang, true);
                            }
                        }
                        unset($target_url);
                    } elseif (is_string($action['target']) && $action['target'] !== '') {
                        $action['target'] = cindynow_ml_localize_url($action['target'], $lang, true);
                    }
                }
                unset($action);
            }
        }
        if ($lang !== 'en') {
            if (!empty($piece['name']) && is_string($piece['name'])) {
                $piece['name'] = cindynow_ml_translate_document_title_string($piece['name'], $lang);
            }
            if (!empty($piece['description']) && is_string($piece['description'])) {
                $piece['description'] = cindynow_ml_translate_text($piece['description'], $lang, $maps);
            }
        }

        // Localize BreadcrumbList items (both URLs and visible names).
        $types = isset($piece['@type']) ? (array) $piece['@type'] : array();
        if (in_array('BreadcrumbList', $types, true) && !empty($piece['itemListElement']) && is_array($piece['itemListElement'])) {
            $total = count($piece['itemListElement']);
            foreach ($piece['itemListElement'] as $idx => &$crumb) {
                if (!is_array($crumb)) {
                    continue;
                }
                $is_last = ($idx === $total - 1);
                if ($prefix_mode && isset($crumb['item'])) {
                    if (is_string($crumb['item']) && $crumb['item'] !== '') {
                        $crumb['item'] = cindynow_ml_localize_url($crumb['item'], $lang, true);
                    } elseif (is_array($crumb['item']) && !empty($crumb['item']['@id']) && is_string($crumb['item']['@id'])) {
                        $crumb['item']['@id'] = cindynow_ml_localize_url($crumb['item']['@id'], $lang, true);
                    }
                }
                if ($lang !== 'en') {
                    if (!empty($crumb['name']) && is_string($crumb['name'])) {
                        $crumb['name'] = cindynow_ml_translate_breadcrumb_label($crumb['name'], $lang, $maps, $is_last);
                    } elseif (isset($crumb['item']) && is_array($crumb['item']) && !empty($crumb['item']['name']) && is_string($crumb['item']['name'])) {
                        $crumb['item']['name'] = cindynow_ml_translate_breadcrumb_label($crumb['item']['name'], $lang, $maps, $is_last);
                    }
                }
            }
            unset($crumb);
        }
    }
    unset($piece);

    return $graph;
}, 99);

/**
 * Localize Yoast HTML breadcrumb links when rendered.
 */
add_filter('wpseo_breadcrumb_links', function ($links) {
    if (cindynow_ml_is_admin_screen() || !is_array($links)) {
        return $links;
    }
    $lang        = cindynow_ml_get_lang();
    $maps        = ($lang !== 'en') ? cindynow_ml_get_string_maps($lang) : array();
    $prefix_mode = cindynow_ml_is_prefix_mode();
    $total       = count($links);

    foreach ($links as $idx => &$link) {
        if (!is_array($link)) {
            continue;
        }
        if ($prefix_mode && !empty($link['url']) && is_string($link['url'])) {
            $link['url'] = cindynow_ml_localize_url($link['url'], $lang, true);
        }
        if ($lang !== 'en' && !empty($link['text']) && is_string($link['text'])) {
            $link['text'] = cindynow_ml_translate_breadcrumb_label($link['text'], $lang, $maps, $idx === $total - 1);
        }
    }
    unset($link);

    return $links;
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
        if (!cindynow_ml_is_indexable_content($p)) {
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
 * Register Cozy per-language sitemaps (/cozy-sitemap-en|es|zh.xml) directly inside Yoast SEO's
 * /sitemap_index.xml when prefix mode is active so search engines discover /es/ and /zh/ from
 * both /sitemap_index.xml and /cozy-sitemap.xml.
 */
add_filter('wpseo_sitemap_index', function ($sitemap_custom_items) {
    if (!cindynow_ml_is_prefix_mode()) {
        return $sitemap_custom_items;
    }
    $now   = gmdate('c');
    $extra = '';
    foreach (array_keys(cindynow_ml_languages()) as $code) {
        $loc = home_url("/cozy-sitemap-{$code}.xml");
        if (strpos((string) $sitemap_custom_items, $loc) !== false) {
            continue;
        }
        $extra .= "\t<sitemap>\n";
        $extra .= "\t\t<loc>" . esc_url($loc) . "</loc>\n";
        $extra .= "\t\t<lastmod>" . esc_html($now) . "</lastmod>\n";
        $extra .= "\t</sitemap>\n";
    }
    return (string) $sitemap_custom_items . $extra;
}, 20);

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
