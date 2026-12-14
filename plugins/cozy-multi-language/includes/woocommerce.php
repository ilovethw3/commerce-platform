<?php
/**
 * Cozy Multi-Language — WooCommerce Product, Taxonomy, Shipping & Payment Module (Layer 2)
 *
 * Handles product/variation/cart/excerpt/description translation via `_cindy_ml_*` post meta,
 * term/attribute translation, shipping rate labels, and payment gateway/COD labels.
 *
 * Unidirectional dependencies: Layers 0–1 (`translations`, `context`, `visibility`, `dictionary`, `taxonomy-meta`).
 *
 * @package CozyMultiLanguage
 * @since   3.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Helper: lookup product translation strictly from post meta (_cindy_ml_*).
 * Falls back to empty string (WooCommerce original text) when absent.
 */
function cindynow_ml_get_product_field($product_id, $field, $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($lang === 'en' || !$product_id) {
        return '';
    }
    if (!cindynow_ml_can_render_translation($product_id, $lang)) {
        return '';
    }

    $meta_key = "_cindy_ml_{$lang}_{$field}";
    $manual   = get_post_meta($product_id, $meta_key, true);
    if (is_string($manual) && trim($manual) !== '') {
        return $manual;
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
