<?php
/**
 * Cozy Multi-Language — Multilingual SEO, Paginated Canonical/hreflang & Sharded XML Sitemaps (Layer 2)
 *
 * Implements:
 *   - Google-compliant flat sharded multilingual XML Sitemaps (500 URLs/shard default,
 *     stable ID ASC DB-level pagination, zero nested sitemap indexes, real lastmod or omitted,
 *     transient caching + automatic invalidation on content/term/mode changes)
 *   - Paginated archive hreflang & single unique <link rel="canonical"> (/page/N/)
 *     across Shop, Product Category, Product Tag, and Post/Blog archives
 *   - Clean dual-mode closure: Prefix mode (3-language URLs + hreflang + multilingual sitemaps)
 *     vs Cookie mode (shared canonical URL, zero fake language URLs or sitemaps)
 *   - Clean Yoast SEO enabled & disabled dual-state operation (zero duplicate canonicals)
 *   - Strict integration with `cindynow_ml_is_indexable_content()` & `cindynow_ml_can_render_translation()`
 *
 * Unidirectional dependencies: Layers 0–2 (`context`, `visibility`, `dictionary`, `routing`, `taxonomy-meta`, `block-pages`, `woocommerce`, `content`).
 *
 * @package CozyMultiLanguage
 * @since   3.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('CINDYNOW_ML_SITEMAP_SHARD_SIZE')) {
    define('CINDYNOW_ML_SITEMAP_SHARD_SIZE', 500);
}
if (!defined('CINDYNOW_ML_SITEMAP_CACHE_VER_OPTION')) {
    define('CINDYNOW_ML_SITEMAP_CACHE_VER_OPTION', 'cindynow_ml_sitemap_cache_version');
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
 * (excludes 404, search, feeds, non-indexable singular posts, and cart/checkout/myaccount).
 * Note: WooCommerce Shop archive IS publicly indexable.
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
 * Helper: append `/page/N/` cleanly to an archive URL when `$paged > 1` without duplicating.
 */
function cindynow_ml_append_pagination_path($url, $paged) {
    $paged = (int) $paged;
    if ($paged <= 1 || !is_string($url) || $url === '') {
        return $url;
    }

    $parsed = wp_parse_url($url);
    $path   = isset($parsed['path']) ? (string) $parsed['path'] : '/';
    $path   = preg_replace('#/page/\d+/?$#i', '/', $path);
    $path   = rtrim($path, '/') . '/page/' . $paged . '/';
    if (function_exists('user_trailingslashit')) {
        $path = user_trailingslashit($path, 'paged');
    }
    return home_url($path);
}

/**
 * Resolve the current page's clean unprefixed canonical URL (without query strings),
 * preserving archive pagination (`/page/N/`) across Shop, Product Categories, Product Tags,
 * and Blog/Post Archives.
 */
function cindynow_ml_get_current_clean_url() {
    $paged = max(1, (int) get_query_var('paged'));

    if (is_front_page()) {
        $base = home_url('/');
        return ($paged > 1) ? cindynow_ml_append_pagination_path($base, $paged) : $base;
    }

    if (is_home()) {
        $posts_page_id = (int) get_option('page_for_posts', 0);
        if ($posts_page_id > 0) {
            $url    = get_permalink($posts_page_id);
            $parsed = wp_parse_url((string) $url);
            $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
            return cindynow_ml_append_pagination_path(home_url($path), $paged);
        }
        return cindynow_ml_append_pagination_path(home_url('/'), $paged);
    }

    if (is_singular()) {
        $url = get_permalink(get_queried_object_id());
        if (is_string($url) && $url !== '') {
            $parsed   = wp_parse_url($url);
            $path     = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
            $sub_page = max(1, (int) get_query_var('page'));
            if ($sub_page > 1) {
                $path = rtrim($path, '/') . '/' . $sub_page . '/';
            }
            return home_url($path);
        }
    }

    if (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_permalink')) {
        $url    = wc_get_page_permalink('shop');
        $parsed = wp_parse_url((string) $url);
        $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/shop/';
        return cindynow_ml_append_pagination_path(home_url($path), $paged);
    }

    if (is_tax() || is_category() || is_tag()) {
        $term = get_queried_object();
        if ($term instanceof WP_Term) {
            $url = get_term_link($term);
            if (!is_wp_error($url)) {
                $parsed = wp_parse_url((string) $url);
                $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
                return cindynow_ml_append_pagination_path(home_url($path), $paged);
            }
        }
    }

    if (is_post_type_archive()) {
        $pt_obj = get_queried_object();
        if ($pt_obj && !empty($pt_obj->name)) {
            $url = get_post_type_archive_link($pt_obj->name);
            if (is_string($url) && $url !== '') {
                $parsed = wp_parse_url($url);
                $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
                return cindynow_ml_append_pagination_path(home_url($path), $paged);
            }
        }
    }

    if (is_author()) {
        $author_id = (int) get_queried_object_id();
        if ($author_id > 0) {
            $url    = get_author_posts_url($author_id);
            $parsed = wp_parse_url((string) $url);
            $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
            return cindynow_ml_append_pagination_path(home_url($path), $paged);
        }
    }

    if (is_date()) {
        $year  = (int) get_query_var('year');
        $month = (int) get_query_var('monthnum');
        $day   = (int) get_query_var('day');
        $url   = is_day() ? get_day_link($year, $month, $day) : (is_month() ? get_month_link($year, $month) : get_year_link($year));
        if (is_string($url) && $url !== '') {
            $parsed = wp_parse_url($url);
            $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
            return cindynow_ml_append_pagination_path(home_url($path), $paged);
        }
    }

    $orig  = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : '/';
    $qpos  = strpos($orig, '?');
    $path  = ($qpos === false) ? $orig : substr($orig, 0, $qpos);
    $clean = cindynow_ml_strip_lang_prefix($path);
    return home_url($clean);
}

/**
 * Resolve the canonical URL for the current request according to active URL mode:
 *  - Prefix mode: `/{lang}/...` preserving `/page/N/`
 *  - Cookie mode: shared unprefixed URL preserving `/page/N/` (never fake `/{lang}/`)
 */
function cindynow_ml_get_effective_canonical_url() {
    $clean_url = cindynow_ml_get_current_clean_url();
    if (cindynow_ml_is_prefix_mode()) {
        return cindynow_ml_localize_url($clean_url, cindynow_ml_get_lang(), true);
    }
    return $clean_url;
}

/**
 * Output <link rel="alternate" hreflang="..."> tags in <head> ONLY in Prefix mode.
 * Cookie mode shares a single URL and MUST NOT emit fake three-language hreflang URLs.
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
 * Standalone archive/shop/paginated <link rel="canonical"> emitter when Yoast SEO is NOT active.
 * (WordPress Core `rel_canonical()` already covers `is_singular()`, filtered by `get_canonical_url`,
 * guaranteeing strictly ONE `<link rel="canonical">` per page with zero duplicates.)
 */
add_action('wp_head', function () {
    if (defined('WPSEO_VERSION') || is_singular() || !cindynow_ml_is_indexable_seo_page()) {
        return;
    }
    $canonical = cindynow_ml_get_effective_canonical_url();
    if (is_string($canonical) && $canonical !== '') {
        echo '<link rel="canonical" href="' . esc_url($canonical) . "\" />\n";
    }
}, 3);

/**
 * Self-referencing canonical URL for WordPress Core `rel_canonical()` (singular pages).
 * Handles both Prefix mode (`/{lang}/...`) and Cookie mode (clean unprefixed URL).
 */
add_filter('get_canonical_url', function ($canonical_url) {
    if (cindynow_ml_is_admin_screen() || empty($canonical_url)) {
        return $canonical_url;
    }
    if (cindynow_ml_is_prefix_mode()) {
        return cindynow_ml_localize_url($canonical_url, cindynow_ml_get_lang(), true);
    }
    $parsed = wp_parse_url((string) $canonical_url);
    $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
    return home_url($path);
}, 99);

/**
 * Yoast SEO canonical URL filter (Prefix + Cookie modes, preserving `/page/N/` pagination).
 */
add_filter('wpseo_canonical', function ($canonical) {
    if (cindynow_ml_is_admin_screen() || !cindynow_ml_is_indexable_seo_page()) {
        return $canonical;
    }
    return cindynow_ml_get_effective_canonical_url();
}, 99);

add_filter('wpseo_opengraph_url', function ($url) {
    if (cindynow_ml_is_admin_screen() || !cindynow_ml_is_indexable_seo_page()) {
        return $url;
    }
    return cindynow_ml_get_effective_canonical_url();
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

// ============================================================
// FLAT SHARDED MULTILINGUAL XML SITEMAPS (Google Protocol)
// ============================================================

/**
 * Effective shard capacity (defaults strictly to 500 URLs per shard).
 */
function cindynow_ml_get_sitemap_shard_size() {
    $size = (int) apply_filters('cozy_ml_sitemap_shard_size', CINDYNOW_ML_SITEMAP_SHARD_SIZE);
    return max(1, $size);
}

/**
 * Supported concrete sitemap shard content types.
 *
 * @return string[]
 */
function cindynow_ml_get_sitemap_types() {
    return array('core', 'product', 'page', 'post', 'product_cat', 'product_tag');
}

/**
 * Get current monotonic sitemap cache version.
 */
function cindynow_ml_get_sitemap_cache_version() {
    return max(1, (int) get_option(CINDYNOW_ML_SITEMAP_CACHE_VER_OPTION, 1));
}

/**
 * Invalidate all cached sitemap shards & manifests in O(1) by bumping cache version,
 * and flush Yoast sitemap cache when active.
 */
function cindynow_ml_invalidate_sitemap_cache() {
    $next = cindynow_ml_get_sitemap_cache_version() + 1;
    update_option(CINDYNOW_ML_SITEMAP_CACHE_VER_OPTION, $next, false);
    if (class_exists('WPSEO_Sitemaps_Cache') && method_exists('WPSEO_Sitemaps_Cache', 'clear')) {
        WPSEO_Sitemaps_Cache::clear();
    }
}

add_action('save_post', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('deleted_post', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('trashed_post', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('untrashed_post', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('transition_post_status', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('created_term', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('edited_term', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('delete_term', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('cozy_ml_url_mode_changed', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('update_option_' . CINDYNOW_ML_URL_MODE_OPTION, 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('cozy_ml_block_page_links_changed', 'cindynow_ml_invalidate_sitemap_cache', 99);
add_action('update_option_' . CINDYNOW_ML_CUSTOM_OPTION, 'cindynow_ml_invalidate_sitemap_cache', 99);

/**
 * Convert a MySQL GMT datetime string to ISO-8601 UTC (`YYYY-MM-DDTHH:MM:SS+00:00`),
 * returning empty string when missing/invalid (never fabricates current time).
 */
function cindynow_ml_format_gmt_iso8601($mysql_gmt) {
    if (!is_string($mysql_gmt) || $mysql_gmt === '' || strpos($mysql_gmt, '0000-00-00') === 0) {
        return '';
    }
    $ts = strtotime($mysql_gmt . ' UTC');
    if ($ts === false || $ts <= 0) {
        return '';
    }
    return gmdate('c', $ts);
}

/**
 * Compute real `lastmod` for a post considering source modified time, saved translation
 * metadata timestamp (`_cindy_ml_modified_gmt`), and linked `block-independent` variant
 * page modified time when applicable. Returns '' if unavailable (never fakes `gmdate('c')`).
 */
function cindynow_ml_compute_post_lastmod($post, $lang = 'en') {
    $post_obj = cindynow_ml_resolve_post($post);
    if (!$post_obj) {
        return '';
    }

    $candidates = array();
    $src_iso    = cindynow_ml_format_gmt_iso8601((string) $post_obj->post_modified_gmt);
    if ($src_iso !== '') {
        $candidates[] = strtotime($src_iso);
    }

    $meta_mod = get_post_meta($post_obj->ID, '_cindy_ml_modified_gmt', true);
    $meta_iso = cindynow_ml_format_gmt_iso8601(is_string($meta_mod) ? $meta_mod : '');
    if ($meta_iso !== '') {
        $candidates[] = strtotime($meta_iso);
    }

    // Include linked `block-independent` translated page modified timestamp when active & published.
    if ($post_obj->post_type === 'page' && ($lang === 'es' || $lang === 'zh') && cindynow_ml_get_page_translation_mode($post_obj->ID) === 'block-independent') {
        $linked_id = cindynow_ml_get_linked_block_page_id($post_obj->ID, $lang);
        if ($linked_id > 0) {
            $linked = get_post($linked_id);
            if ($linked instanceof WP_Post && $linked->post_status === 'publish' && (string) $linked->post_password === '') {
                $linked_iso = cindynow_ml_format_gmt_iso8601((string) $linked->post_modified_gmt);
                if ($linked_iso !== '') {
                    $candidates[] = strtotime($linked_iso);
                }
            }
        }
    }

    $candidates = array_filter($candidates, function ($t) {
        return is_int($t) && $t > 0;
    });
    if (empty($candidates)) {
        return '';
    }

    return gmdate('c', max($candidates));
}

/**
 * Return excluded post IDs for `page` sitemap queries (utility WC pages, front/shop covered in core,
 * and all internal/passively restricted variant pages).
 *
 * @return int[]
 */
function cindynow_ml_sitemap_excluded_page_ids() {
    $ids = array();
    $front_id = (int) get_option('page_on_front', 0);
    if ($front_id > 0) {
        $ids[] = $front_id;
    }
    if (function_exists('wc_get_page_id')) {
        foreach (array('cart', 'checkout', 'myaccount', 'shop') as $wc_pg) {
            $wid = (int) wc_get_page_id($wc_pg);
            if ($wid > 0) {
                $ids[] = $wid;
            }
        }
    }
    if (function_exists('cindynow_ml_get_non_public_variant_ids')) {
        $ids = array_merge($ids, cindynow_ml_get_non_public_variant_ids());
    }
    return array_values(array_unique(array_filter(array_map('intval', $ids))));
}

/**
 * Build deterministic DB-level paginated WP_Query args for a post-type sitemap shard
 * (stable `ID ASC` order, never loads entire catalog into memory).
 */
function cindynow_ml_sitemap_build_post_query_args($post_type, $shard_num, $per_page, $fields = 'all') {
    $args = array(
        'post_type'              => $post_type,
        'post_status'            => 'publish',
        'has_password'           => false,
        'orderby'                => 'ID',
        'order'                  => 'ASC',
        'posts_per_page'         => max(1, (int) $per_page),
        'paged'                  => max(1, (int) $shard_num),
        'fields'                 => $fields,
        'update_post_term_cache' => false,
        'meta_query'             => array(
            'relation' => 'OR',
            array(
                'key'     => '_yoast_wpseo_meta-robots-noindex',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_yoast_wpseo_meta-robots-noindex',
                'value'   => '1',
                'compare' => '!=',
            ),
        ),
    );

    if ($post_type === 'page') {
        $excluded = cindynow_ml_sitemap_excluded_page_ids();
        if (!empty($excluded)) {
            $args['post__not_in'] = $excluded;
        }
    } elseif ($post_type === 'product' && taxonomy_exists('product_visibility')) {
        $args['tax_query'] = array(
            array(
                'taxonomy' => 'product_visibility',
                'field'    => 'name',
                'terms'    => array('exclude-from-catalog', 'exclude-from-search'),
                'operator' => 'NOT IN',
            ),
        );
    }

    return $args;
}

/**
 * Count total indexable items for a concrete sitemap type using DB-level counting
 * (does NOT load all posts/terms into memory).
 */
function cindynow_ml_sitemap_count_type($type) {
    if ($type === 'core') {
        $count = 1; // Homepage
        if (function_exists('wc_get_page_id') && (int) wc_get_page_id('shop') > 0 && cindynow_ml_is_indexable_content((int) wc_get_page_id('shop'))) {
            $count++;
        }
        return $count;
    }

    if (in_array($type, array('product', 'page', 'post'), true)) {
        if (!post_type_exists($type)) {
            return 0;
        }
        $args                  = cindynow_ml_sitemap_build_post_query_args($type, 1, 1, 'ids');
        $args['no_found_rows'] = false;
        $q                     = new WP_Query($args);
        return (int) $q->found_posts;
    }

    if (in_array($type, array('product_cat', 'product_tag'), true)) {
        if (!taxonomy_exists($type)) {
            return 0;
        }
        $cnt = wp_count_terms(array(
            'taxonomy'   => $type,
            'hide_empty' => true,
        ));
        return is_wp_error($cnt) ? 0 : (int) $cnt;
    }

    return 0;
}

/**
 * Fetch concrete URL entries ONLY for the requested `(type, shard_num, lang)` slice
 * using DB-level pagination (`LIMIT`/`OFFSET` via `WP_Query` or `get_terms`).
 *
 * @return array<int, array{loc: string, lastmod: string}>
 */
function cindynow_ml_sitemap_get_shard_entries($type, $shard_num, $lang = 'en') {
    $shard_num  = max(1, (int) $shard_num);
    $shard_size = cindynow_ml_get_sitemap_shard_size();
    $entries    = array();
    $seen       = array();

    $add = function ($url, $lastmod = '') use (&$entries, &$seen) {
        $parsed = wp_parse_url((string) $url);
        $path   = isset($parsed['path']) ? cindynow_ml_strip_lang_prefix($parsed['path']) : '/';
        $clean  = home_url($path);
        if (isset($seen[$clean])) {
            return;
        }
        $seen[$clean] = true;
        $entries[]    = array(
            'loc'     => $clean,
            'lastmod' => is_string($lastmod) ? $lastmod : '',
        );
    };

    if ($type === 'core') {
        if ($shard_num > 1) {
            return array();
        }
        $front_id   = (int) get_option('page_on_front', 0);
        $front_last = $front_id > 0 ? cindynow_ml_compute_post_lastmod($front_id, $lang) : '';
        $add(home_url('/'), $front_last);

        if (function_exists('wc_get_page_id') && function_exists('wc_get_page_permalink')) {
            $shop_id = (int) wc_get_page_id('shop');
            if ($shop_id > 0 && cindynow_ml_is_indexable_content($shop_id)) {
                $shop_url = wc_get_page_permalink('shop');
                if (is_string($shop_url) && $shop_url !== '') {
                    $shop_last = cindynow_ml_compute_post_lastmod($shop_id, $lang);
                    $add($shop_url, $shop_last);
                }
            }
        }
        return $entries;
    }

    if (in_array($type, array('product', 'page', 'post'), true)) {
        if (!post_type_exists($type)) {
            return array();
        }
        $args                  = cindynow_ml_sitemap_build_post_query_args($type, $shard_num, $shard_size, 'all');
        $args['no_found_rows'] = true;
        $q                     = new WP_Query($args);
        foreach ($q->posts as $p) {
            if (!($p instanceof WP_Post) || !cindynow_ml_is_indexable_content($p)) {
                continue;
            }
            $permalink = get_permalink($p);
            if (is_string($permalink) && $permalink !== '') {
                $add($permalink, cindynow_ml_compute_post_lastmod($p, $lang));
            }
        }
        return $entries;
    }

    if (in_array($type, array('product_cat', 'product_tag'), true)) {
        if (!taxonomy_exists($type)) {
            return array();
        }
        $terms = get_terms(array(
            'taxonomy'   => $type,
            'hide_empty' => true,
            'orderby'    => 'term_id',
            'order'      => 'ASC',
            'number'     => $shard_size,
            'offset'     => ($shard_num - 1) * $shard_size,
        ));
        if (is_array($terms)) {
            foreach ($terms as $term) {
                if (!($term instanceof WP_Term)) {
                    continue;
                }
                $turl = get_term_link($term);
                if (!is_wp_error($turl) && is_string($turl)) {
                    $tmod = get_term_meta($term->term_id, '_cindy_ml_modified_gmt', true);
                    $add($turl, cindynow_ml_format_gmt_iso8601(is_string($tmod) ? $tmod : ''));
                }
            }
        }
        return $entries;
    }

    return array();
}

/**
 * Build the flat manifest of concrete leaf `<urlset>` shard descriptors.
 *
 * Strictly flat (NEVER references another sitemap index):
 *  - Prefix mode: `/cozy-sitemap-{en|es|zh}-{type}-{shard}.xml`
 *  - Cookie mode: `/cozy-sitemap-default-{type}-{shard}.xml` (zero fake language URLs)
 *
 * Cached via transient keyed by monotonic cache version + URL mode + shard size.
 *
 * @return array<int, array{loc: string, lang: string, type: string, shard: int, lastmod: string}>
 */
function cindynow_ml_get_sitemap_shard_manifest() {
    $prefix_mode = cindynow_ml_is_prefix_mode();
    $mode_key    = $prefix_mode ? 'prefix' : 'cookie';
    $shard_size  = cindynow_ml_get_sitemap_shard_size();
    $cache_ver   = cindynow_ml_get_sitemap_cache_version();
    $tkey        = "cozy_sm_manifest_v{$cache_ver}_{$mode_key}_{$shard_size}";

    $cached = get_transient($tkey);
    if (is_array($cached)) {
        return $cached;
    }

    $langs    = $prefix_mode ? array_keys(cindynow_ml_languages()) : array('default');
    $types    = cindynow_ml_get_sitemap_types();
    $manifest = array();

    // Compute per-type shard counts once (shared across all languages since all share one catalog).
    $type_shards = array();
    foreach ($types as $type) {
        $total = cindynow_ml_sitemap_count_type($type);
        if ($total > 0) {
            $type_shards[$type] = (int) ceil($total / $shard_size);
        }
    }

    foreach ($langs as $lang_code) {
        foreach ($type_shards as $type => $num_shards) {
            for ($s = 1; $s <= $num_shards; $s++) {
                $manifest[] = array(
                    'loc'     => home_url("/cozy-sitemap-{$lang_code}-{$type}-{$s}.xml"),
                    'lang'    => $lang_code,
                    'type'    => $type,
                    'shard'   => $s,
                    'lastmod' => '', // Omit unreliable fake lastmod at index level unless explicitly computed.
                );
            }
        }
    }

    set_transient($tkey, $manifest, HOUR_IN_SECONDS);
    return $manifest;
}

/**
 * Render a `<urlset>` XML string for a concrete shard `(lang, type, shard_num)`.
 * Cached via transient keyed by cache version + mode + shard size + coordinates.
 */
function cindynow_ml_render_sitemap_shard_xml($lang_code, $type, $shard_num) {
    $prefix_mode = cindynow_ml_is_prefix_mode();
    $mode_key    = $prefix_mode ? 'prefix' : 'cookie';
    $shard_size  = cindynow_ml_get_sitemap_shard_size();
    $cache_ver   = cindynow_ml_get_sitemap_cache_version();
    $tkey        = "cozy_sm_s_v{$cache_ver}_{$mode_key}_{$shard_size}_{$lang_code}_{$type}_{$shard_num}";

    $cached = get_transient($tkey);
    if (is_string($cached) && $cached !== '') {
        return $cached;
    }

    $effective_lang = ($lang_code === 'default') ? 'en' : $lang_code;
    $entries        = cindynow_ml_sitemap_get_shard_entries($type, $shard_num, $effective_lang);
    $langs          = array_keys(cindynow_ml_languages());

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    if ($prefix_mode) {
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
    } else {
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    }

    foreach ($entries as $item) {
        $loc = $prefix_mode ? cindynow_ml_localize_url($item['loc'], $effective_lang, true) : $item['loc'];
        $xml .= "  <url>\n";
        $xml .= '    <loc>' . esc_url($loc) . "</loc>\n";
        if (!empty($item['lastmod'])) {
            $xml .= '    <lastmod>' . esc_html($item['lastmod']) . "</lastmod>\n";
        }
        if ($prefix_mode) {
            foreach ($langs as $code) {
                $alt  = cindynow_ml_localize_url($item['loc'], $code, true);
                $xml .= '    <xhtml:link rel="alternate" hreflang="' . esc_attr(cindynow_ml_hreflang_code($code)) . '" href="' . esc_url($alt) . "\" />\n";
            }
            $xml .= '    <xhtml:link rel="alternate" hreflang="x-default" href="' . esc_url(cindynow_ml_localize_url($item['loc'], 'en', true)) . "\" />\n";
        }
        $xml .= "  </url>\n";
    }
    $xml .= "</urlset>\n";

    set_transient($tkey, $xml, HOUR_IN_SECONDS);
    return $xml;
}

/**
 * Backward-compatible helper returning entries from shard 1 across types (for legacy callers).
 *
 * @return array<int, array{loc: string, lastmod: string}>
 */
function cindynow_ml_collect_sitemap_entries() {
    $entries = array();
    $seen    = array();
    $size    = cindynow_ml_get_sitemap_shard_size();
    foreach (cindynow_ml_get_sitemap_types() as $type) {
        $total  = cindynow_ml_sitemap_count_type($type);
        $shards = ($total > 0) ? (int) ceil($total / $size) : 0;
        for ($s = 1; $s <= $shards; $s++) {
            foreach (cindynow_ml_sitemap_get_shard_entries($type, $s, 'en') as $item) {
                if (!isset($seen[$item['loc']])) {
                    $seen[$item['loc']] = true;
                    $entries[]          = $item;
                }
            }
        }
    }
    return $entries;
}

/**
 * Serve flat sharded XML Sitemap Index (`/cozy-sitemap.xml`), concrete shard URLsets
 * (`/cozy-sitemap-{lang}-{type}-{shard}.xml`), and standalone legacy compatibility
 * language URLsets (`/cozy-sitemap-{en|es|zh}.xml`, never nested inside any index).
 */
add_action('parse_request', function () {
    if (is_admin() || (defined('WP_CLI') && WP_CLI)) {
        return;
    }

    $orig = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : '';
    $qpos = strpos($orig, '?');
    $path = ($qpos === false) ? $orig : substr($orig, 0, $qpos);

    if (strpos($path, '/cozy-sitemap') !== 0) {
        return;
    }

    $prefix_mode = cindynow_ml_is_prefix_mode();

    // 1. Flat Sitemap Index: `/cozy-sitemap.xml` (lists ONLY concrete leaf shard URLsets).
    if ($path === '/cozy-sitemap.xml') {
        $manifest = cindynow_ml_get_sitemap_shard_manifest();
        status_header(200);
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, follow');

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($manifest as $shard) {
            echo "  <sitemap>\n";
            echo '    <loc>' . esc_url($shard['loc']) . "</loc>\n";
            if (!empty($shard['lastmod'])) {
                echo '    <lastmod>' . esc_html($shard['lastmod']) . "</lastmod>\n";
            }
            echo "  </sitemap>\n";
        }
        echo "</sitemapindex>\n";
        exit;
    }

    // 2. Concrete sharded leaf `<urlset>`: `/cozy-sitemap-{lang}-{type}-{shard}.xml`
    if (preg_match('#^/cozy-sitemap-(en|es|zh|default)-(core|product|page|post|product_cat|product_tag)-([1-9]\d*)\.xml$#i', $path, $m)) {
        $lang_code = strtolower($m[1]);
        $type      = strtolower($m[2]);
        $shard_num = (int) $m[3];

        // Enforce dual-mode validity: Cookie mode only serves `default`; Prefix mode only serves `en|es|zh`.
        if (($prefix_mode && $lang_code === 'default') || (!$prefix_mode && $lang_code !== 'default')) {
            status_header(404);
            exit;
        }

        $total      = cindynow_ml_sitemap_count_type($type);
        $max_shards = ($total > 0) ? (int) ceil($total / cindynow_ml_get_sitemap_shard_size()) : 0;
        if ($shard_num < 1 || $shard_num > $max_shards) {
            status_header(404);
            exit;
        }

        $xml = cindynow_ml_render_sitemap_shard_xml($lang_code, $type, $shard_num);
        status_header(200);
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, follow');
        echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML escaped during generation.
        exit;
    }

    // 3. Standalone backward-compatible per-language flat `<urlset>`: `/cozy-sitemap-{en|es|zh}.xml`
    //    (Preserved as an independent compatibility endpoint; NEVER nested inside `/cozy-sitemap.xml` or Yoast index.)
    if (preg_match('#^/cozy-sitemap-(en|es|zh)\.xml$#i', $path, $m)) {
        if (!$prefix_mode) {
            status_header(404);
            exit;
        }
        $target_lang = strtolower($m[1]);
        $langs       = array_keys(cindynow_ml_languages());
        $size        = cindynow_ml_get_sitemap_shard_size();

        status_header(200);
        header('Content-Type: application/xml; charset=UTF-8');
        header('X-Robots-Tag: noindex, follow');

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";

        $seen_locs = array();
        foreach (cindynow_ml_get_sitemap_types() as $type) {
            $total  = cindynow_ml_sitemap_count_type($type);
            $shards = ($total > 0) ? (int) ceil($total / $size) : 0;
            for ($s = 1; $s <= $shards; $s++) {
                foreach (cindynow_ml_sitemap_get_shard_entries($type, $s, $target_lang) as $item) {
                    if (isset($seen_locs[$item['loc']])) {
                        continue;
                    }
                    $seen_locs[$item['loc']] = true;
                    $loc                     = cindynow_ml_localize_url($item['loc'], $target_lang, true);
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
            }
        }
        echo "</urlset>\n";
        exit;
    }
}, 1);

/**
 * Register Cozy flat concrete shard sitemaps directly inside Yoast SEO's `/sitemap_index.xml`
 * ONLY when Prefix mode is active (zero nested sitemap indexes; zero fake language shards in Cookie mode).
 */
add_filter('wpseo_sitemap_index', function ($sitemap_custom_items) {
    if (!cindynow_ml_is_prefix_mode()) {
        return $sitemap_custom_items;
    }
    $manifest = cindynow_ml_get_sitemap_shard_manifest();
    $extra    = '';
    foreach ($manifest as $shard) {
        $loc = (string) $shard['loc'];
        if (strpos((string) $sitemap_custom_items, $loc) !== false) {
            continue;
        }
        $extra .= "\t<sitemap>\n";
        $extra .= "\t\t<loc>" . esc_url($loc) . "</loc>\n";
        if (!empty($shard['lastmod'])) {
            $extra .= "\t\t<lastmod>" . esc_html($shard['lastmod']) . "</lastmod>\n";
        }
        $extra .= "\t</sitemap>\n";
    }
    return (string) $sitemap_custom_items . $extra;
}, 20);

/**
 * Advertise multilingual sitemap index in virtual robots.txt ONLY in Prefix mode.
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
