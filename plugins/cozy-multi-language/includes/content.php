<?php
/**
 * Cozy Multi-Language — Page, Post, Document Title & Block Translation Dispatch (Layer 2)
 *
 * Handles document title localization, page translation mode resolution,
 * `the_title`, `the_content` (independent block page swap & field/dictionary translation),
 * and leaf-focused `render_block` HTML translation.
 *
 * Unidirectional dependencies: Layers 0–2 (`translations`, `context`, `visibility`, `dictionary`, `block-pages`, `woocommerce`).
 *
 * @package CozyMultiLanguage
 * @since   3.4.0
 */

if (!defined('ABSPATH')) {
    exit;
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

    // If on a singular product/page/post, respect visibility guard before translating title.
    $orig_post_title       = '';
    $translated_post_title = '';
    if (is_singular(array('product', 'page', 'post'))) {
        $qid = get_queried_object_id();
        if ($qid > 0) {
            if (!cindynow_ml_can_render_translation($qid, $lang)) {
                return $title;
            }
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
 * Resolve page translation mode: 'field-translation', 'block-dictionary', or 'block-independent'.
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

    $post_obj = get_post($post_id);
    if (!($post_obj instanceof WP_Post) || !cindynow_ml_can_render_translation($post_obj, $lang)) {
        return $title;
    }

    $post_type = $post_obj->post_type;
    if ($post_type === 'product') {
        $translated = cindynow_ml_get_product_field($post_id, 'name', $lang);
        return $translated !== '' ? $translated : $title;
    }
    if ($post_type === 'product_variation') {
        $parent_id  = wp_get_post_parent_id($post_id);
        if (!cindynow_ml_can_render_translation($parent_id, $lang)) {
            return $title;
        }
        $translated = cindynow_ml_get_product_field($parent_id, 'name', $lang);
        return $translated !== '' ? $translated : $title;
    }

    if ($post_type === 'page' || $post_type === 'post') {
        if ($post_type === 'page' && !cindynow_ml_is_protected_functional_page($post_id) && cindynow_ml_get_page_translation_mode($post_id) === 'block-independent') {
            $linked_id = cindynow_ml_get_linked_block_page_id($post_id, $lang);
            if ($linked_id > 0 && cindynow_ml_can_render_linked_block_page($post_obj, $linked_id, $lang)) {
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
    if (!cindynow_ml_can_render_translation($post, $lang)) {
        return $content;
    }
    if (cindynow_ml_is_protected_functional_page($post->ID)) {
        return $content;
    }
    if (cindynow_ml_get_page_translation_mode($post->ID) !== 'block-independent') {
        return $content;
    }
    $linked_id = cindynow_ml_get_linked_block_page_id($post->ID, $lang);
    if ($linked_id > 0 && cindynow_ml_can_render_linked_block_page($post, $linked_id, $lang)) {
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
    if (!($post instanceof WP_Post)) {
        return $content;
    }

    // Strict visibility & password gate: never replace or leak translated body when access is denied.
    if (!cindynow_ml_can_render_translation($post, $lang)) {
        return $content;
    }

    if ($post->post_type === 'product') {
        $translated = cindynow_ml_get_product_field($post->ID, 'desc', $lang);
        return $translated !== '' ? $translated : $content;
    }

    if ($post->post_type === 'page' || $post->post_type === 'post') {
        // Hard runtime protection: NEVER replace protected functional page body content
        // (preserves Cart, Checkout, My Account, Shop, Wishlist, Compare even if historical meta exists).
        if ($post->post_type === 'page' && cindynow_ml_is_protected_functional_page($post->ID)) {
            return $content;
        }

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
