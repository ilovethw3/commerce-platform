<?php
/**
 * Cozy Multi-Language — Content Visibility, Indexability & Functional Page Guard (Layer 0)
 *
 * Three strictly independent guard contracts used consistently by content rendering,
 * titles, excerpts, SEO meta/OpenGraph, JSON-LD, and XML Sitemaps:
 *   1. `cindynow_ml_can_render_translation($post, $lang)` — visitor/password/editor access control
 *   2. `cindynow_ml_is_indexable_content($post)`          — strict public SEO indexability (admin-independent)
 *   3. `cindynow_ml_is_protected_functional_page($post_id)` — slug-independent functional page body lock
 *
 * Note: Shop page is protected from body replacement (`is_protected_functional_page === true`)
 * while remaining publicly indexable (`is_indexable_content === true`).
 *
 * Unidirectional dependencies: WordPress/WooCommerce Core + Layer 0 (`context.php`) only.
 *
 * @package CozyMultiLanguage
 * @since   3.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resolve a WP_Post instance from either a WP_Post object or post ID.
 *
 * @param WP_Post|int|null $post Post object or ID.
 * @return WP_Post|null
 */
function cindynow_ml_resolve_post($post) {
    if ($post instanceof WP_Post) {
        return $post;
    }
    $id = (int) $post;
    if ($id <= 0) {
        return null;
    }
    $resolved = get_post($id);
    return ($resolved instanceof WP_Post) ? $resolved : null;
}

/**
 * Guard 1: Determine whether translated content/title/excerpt may be rendered
 * for the current visitor on `$post`.
 *
 * Accurately distinguishes:
 *  - Unauthenticated guest vs password-verified guest (`post_password_required()`)
 *  - Logged-in administrator / authorized editor preview
 *  - Non-public statuses (`draft`, `pending`, `future`, `private`, `trash`)
 *
 * Never leaks translated content for a password-protected post while the password
 * has not been verified (preserving WordPress's native password prompt intact).
 *
 * @param WP_Post|int|null $post Post object or ID.
 * @param string|null      $lang Optional target language code.
 * @return bool
 */
function cindynow_ml_can_render_translation($post, $lang = null) {
    $post_obj = cindynow_ml_resolve_post($post);
    if (!$post_obj) {
        return false;
    }

    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }

    $status = (string) $post_obj->post_status;

    // Trashed or auto-draft content must never render translations.
    if ($status === 'trash' || $status === 'auto-draft') {
        return false;
    }

    // Enforce WordPress password gate strictly: when password is still required,
    // never leak translated title/content/excerpt/SEO before password entry.
    if ((string) $post_obj->post_password !== '' && post_password_required($post_obj)) {
        return false;
    }

    if ($status === 'publish') {
        return (bool) apply_filters('cozy_ml_can_render_translation', true, $post_obj, $lang);
    }

    if ($status === 'private') {
        $allowed = is_user_logged_in() && (current_user_can('read_post', $post_obj->ID) || current_user_can('edit_post', $post_obj->ID));
        return (bool) apply_filters('cozy_ml_can_render_translation', $allowed, $post_obj, $lang);
    }

    // Draft / pending / future: only allowed for authorized editors/previews.
    $allowed = is_user_logged_in() && current_user_can('edit_post', $post_obj->ID);
    return (bool) apply_filters('cozy_ml_can_render_translation', $allowed, $post_obj, $lang);
}

/**
 * Guard 1b: Determine whether a `block-independent` linked translation page may be
 * rendered in place of `$source_post` for the current request.
 *
 * Ordinary visitors ONLY see the linked translation page when:
 *  - `$source_post` passes `cindynow_ml_can_render_translation()`
 *  - `$linked_post` is a published `page` with NO password set
 *  - `$linked_post` is NOT passively restricted (`_cindy_ml_variant_restricted !== '1'`)
 *
 * @param WP_Post|int|null $source_post Source page object or ID.
 * @param WP_Post|int|null $linked_post Linked translation page object or ID.
 * @param string|null      $lang        Optional target language code.
 * @return bool
 */
function cindynow_ml_can_render_linked_block_page($source_post, $linked_post, $lang = null) {
    $source = cindynow_ml_resolve_post($source_post);
    $linked = cindynow_ml_resolve_post($linked_post);
    if (!$source || !$linked || $linked->post_type !== 'page') {
        return false;
    }

    if (!cindynow_ml_can_render_translation($source, $lang)) {
        return false;
    }

    if ($linked->post_status === 'trash' || $linked->post_status === 'auto-draft') {
        return false;
    }

    if ((string) get_post_meta($linked->ID, '_cindy_ml_variant_restricted', true) === '1') {
        return false;
    }

    // Ordinary visitors (and non-preview requests): linked page MUST be publish & password-free.
    if ($linked->post_status !== 'publish' || (string) $linked->post_password !== '') {
        if (is_user_logged_in() && is_preview() && current_user_can('edit_post', $linked->ID)) {
            return true;
        }
        return false;
    }

    return true;
}

/**
 * Guard 2: Strictly determine public SEO indexability for `$post`.
 *
 * Independent of current logged-in user/admin session: drafts, private posts,
 * password-protected posts, internal block-independent variant pages, passively
 * restricted variants, and WooCommerce transactional utility pages (cart/checkout/myaccount)
 * NEVER return true — even when viewed by a logged-in administrator.
 *
 * Note: The WooCommerce Shop page returns `true` (publicly indexable).
 *
 * @param WP_Post|int|null $post Post object or ID.
 * @return bool
 */
function cindynow_ml_is_indexable_content($post) {
    $post_obj = cindynow_ml_resolve_post($post);
    if (!$post_obj) {
        return false;
    }

    // Strictly publish-only and password-free regardless of who is logged in.
    if ($post_obj->post_status !== 'publish') {
        return false;
    }
    if ((string) $post_obj->post_password !== '') {
        return false;
    }

    // Internal block-independent variant clones & passively restricted variants are never indexable.
    if ((int) get_post_meta($post_obj->ID, '_cindy_ml_is_variant_of', true) > 0) {
        return false;
    }
    if ((string) get_post_meta($post_obj->ID, '_cindy_ml_variant_restricted', true) === '1') {
        return false;
    }

    // Transactional WooCommerce utility pages are not publicly indexable (Shop page IS indexable).
    if ($post_obj->post_type === 'page' && function_exists('wc_get_page_id')) {
        foreach (array('cart', 'checkout', 'myaccount') as $wc_key) {
            $wc_id = (int) wc_get_page_id($wc_key);
            if ($wc_id > 0 && (int) $post_obj->ID === $wc_id) {
                return false;
            }
        }
    }

    // Respect explicit Yoast noindex flag when present.
    if ((string) get_post_meta($post_obj->ID, '_yoast_wpseo_meta-robots-noindex', true) === '1') {
        return false;
    }

    // Respect hidden WooCommerce product catalog visibility.
    if ($post_obj->post_type === 'product' && function_exists('wc_get_product')) {
        $product = wc_get_product($post_obj->ID);
        if ($product instanceof WC_Product && $product->get_catalog_visibility() === 'hidden') {
            return false;
        }
    }

    return (bool) apply_filters('cozy_ml_is_indexable_content', true, $post_obj);
}

/**
 * Internal helper: inspect raw post_content and parsed blocks (including recursive
 * synced patterns `core/block`) for protected functional blocks or shortcodes.
 *
 * Includes cycle detection, maximum recursion depth guard, and conservative
 * exception protection. Does NOT rely on WooCommerce or Commerce Core being active.
 *
 * @param string    $content Raw post_content.
 * @param int       $depth   Current recursion depth.
 * @param array     $visited Map of visited wp_block post IDs.
 * @return bool
 */
function cindynow_ml_content_has_protected_markers($content, $depth = 0, $visited = array()) {
    $max_depth = 6;
    if ($depth > $max_depth) {
        // Conservative protection on excessive nesting depth.
        return true;
    }
    if (!is_string($content) || trim($content) === '') {
        return false;
    }

    // 1. Raw shortcode text matching (works regardless of whether plugins are currently active).
    if (preg_match('/\[\s*(?:woocommerce_cart|woocommerce_checkout|woocommerce_my_account|woocommerce_order_tracking|cp_wishlist|cp_compare)(?:\s|\]|=)/i', $content)) {
        return true;
    }

    // 2. Native functional Gutenberg block matching (raw comment quick check + parsed blocks).
    $protected_blocks = array(
        'woocommerce/cart',
        'woocommerce/checkout',
        'woocommerce/classic-shortcode',
        'woocommerce/my-account',
        'woocommerce/order-confirmation-status',
        'woocommerce/order-confirmation-summary',
        'woocommerce/order-confirmation-totals',
    );

    try {
        if (!function_exists('parse_blocks')) {
            return false;
        }
        $blocks = parse_blocks($content);
        if (!is_array($blocks)) {
            return false;
        }

        $stack = $blocks;
        while (!empty($stack)) {
            $block = array_shift($stack);
            if (!is_array($block)) {
                continue;
            }
            $bname = isset($block['blockName']) ? (string) $block['blockName'] : '';
            if ($bname !== '' && in_array($bname, $protected_blocks, true)) {
                return true;
            }

            // Recursive inspection of synced patterns (`core/block` with `ref` attribute).
            if ($bname === 'core/block' && !empty($block['attrs']['ref'])) {
                $ref_id = (int) $block['attrs']['ref'];
                if ($ref_id > 0) {
                    if (isset($visited[$ref_id])) {
                        // Cycle detected: fail conservatively by protecting the page.
                        return true;
                    }
                    $next_visited          = $visited;
                    $next_visited[$ref_id] = true;
                    $ref_post              = get_post($ref_id);
                    if ($ref_post instanceof WP_Post && $ref_post->post_type === 'wp_block') {
                        if (cindynow_ml_content_has_protected_markers((string) $ref_post->post_content, $depth + 1, $next_visited)) {
                            return true;
                        }
                    }
                }
            }

            if (!empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                foreach ($block['innerBlocks'] as $child) {
                    $stack[] = $child;
                }
            }
        }
    } catch (Throwable $e) {
        // Conservative protection on unexpected parsing error.
        return true;
    }

    return false;
}

/**
 * Guard 3: Determine whether `$post_id` is a protected functional page whose body
 * content MUST NOT be overwritten by field translation or block-independent binding.
 *
 * Strictly slug-independent — checks in exact priority order:
 *  1. WooCommerce official configured page IDs (`cart`, `checkout`, `myaccount`, `shop`)
 *  2. Native functional blocks & raw `post_content` shortcode text matching (plugin-active-independent)
 *  3. Recursive synced pattern (`core/block`) inspection with cycle, depth & exception guards
 *  4. Extension filter `cozy_ml_is_protected_functional_page`
 *
 * @param int|WP_Post $post_id Page ID or WP_Post object.
 * @return bool
 */
function cindynow_ml_is_protected_functional_page($post_id) {
    $post_obj = cindynow_ml_resolve_post($post_id);
    if (!$post_obj) {
        return false;
    }
    $pid = (int) $post_obj->ID;

    $is_protected = false;

    if ($post_obj->post_type === 'page') {
        // 1. WooCommerce official configured page IDs (never reliant on English slug).
        $wc_option_keys = array(
            'woocommerce_cart_page_id',
            'woocommerce_checkout_page_id',
            'woocommerce_myaccount_page_id',
            'woocommerce_shop_page_id',
        );
        foreach ($wc_option_keys as $opt_key) {
            $configured_id = (int) get_option($opt_key, 0);
            if ($configured_id > 0 && $configured_id === $pid) {
                $is_protected = true;
                break;
            }
        }
        if (!$is_protected && function_exists('wc_get_page_id')) {
            foreach (array('cart', 'checkout', 'myaccount', 'shop') as $wc_key) {
                $wc_id = (int) wc_get_page_id($wc_key);
                if ($wc_id > 0 && $wc_id === $pid) {
                    $is_protected = true;
                    break;
                }
            }
        }

        // 2 & 3. Native functional blocks, raw shortcode text, and recursive synced patterns (`core/block`).
        if (!$is_protected) {
            $is_protected = cindynow_ml_content_has_protected_markers((string) $post_obj->post_content, 0, array($pid => true));
        }
    }

    /**
     * Filter whether a post/page is a protected functional page whose body content
     * must not be replaced by translation fields or independent block pages.
     *
     * @param bool $is_protected Detection result.
     * @param int  $pid          Post ID.
     */
    return (bool) apply_filters('cozy_ml_is_protected_functional_page', $is_protected, $pid);
}
