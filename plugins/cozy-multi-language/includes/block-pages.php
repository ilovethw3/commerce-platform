<?php
/**
 * Cozy Multi-Language — Phase 2 Independent Gutenberg Block Page Mode (P2-04)
 *
 * Adds a third page translation mode `block-independent` alongside existing
 * `field-translation` and `block-dictionary` modes:
 *   - Operators can bind a dedicated native WordPress Gutenberg Page per language
 *     (`_cindy_ml_linked_page_es`, `_cindy_ml_linked_page_zh`) and edit each
 *     language version visually in the full Gutenberg Block Editor.
 *   - Includes a one-click "Clone to ES/ZH Gutenberg Page" admin action so operators
 *     never touch raw HTML or block comments.
 *   - Front-end rendering seamlessly swaps title & rendered Gutenberg blocks
 *     from the linked translated page while keeping the same canonical language URL
 *     (`/es/my-landing/`, `/zh/my-landing/`) and preventing double dictionary rewrites.
 *
 * @package CozyMultiLanguage
 * @since   3.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Return the linked translated Page ID for a source page in `block-independent` mode.
 */
function cindynow_ml_get_linked_block_page_id($post_id, $lang = null) {
    $post_id = (int) $post_id;
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($post_id <= 0 || ($lang !== 'es' && $lang !== 'zh')) {
        return 0;
    }

    $linked_id = (int) get_post_meta($post_id, "_cindy_ml_linked_page_{$lang}", true);
    if ($linked_id <= 0 || $linked_id === $post_id) {
        return 0;
    }

    $linked = get_post($linked_id);
    if (!($linked instanceof WP_Post) || $linked->post_status === 'trash') {
        return 0;
    }

    return $linked_id;
}

/**
 * Render the linked Gutenberg page selector and one-click clone controls inside the
 * page metabox for `block-independent` mode.
 */
function cindynow_ml_render_block_independent_controls($post) {
    if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
        return;
    }

    $pages = get_pages(array(
        'post_status' => array('publish', 'draft', 'private'),
        'exclude'     => array($post->ID),
        'sort_column' => 'post_title',
        'sort_order'  => 'ASC',
    ));

    echo '<div style="background:#f0f6fc;border:1px solid #c3d9ef;border-radius:8px;padding:12px;margin:0 0 14px;">';
    echo '<h4 style="margin:0 0 6px;">独立多语言 Gutenberg 区块页面关联（仅在 <code>block-independent</code> 模式生效）</h4>';
    echo '<p style="margin:0 0 10px;color:#50575e;">为西班牙语或简体中文绑定独立原生区块页面，点击“可视化编辑”即可在完整 Gutenberg 编辑器中分别排版、换图和改文案。</p>';
    echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">';

    foreach (array('es' => '西班牙语（ES）区块页面', 'zh' => '简体中文（中文）区块页面') as $code => $label) {
        $meta_key  = "_cindy_ml_linked_page_{$code}";
        $linked_id = (int) get_post_meta($post->ID, $meta_key, true);
        $clone_url = wp_nonce_url(
            admin_url('admin-post.php?action=cindynow_ml_clone_block_page&source_id=' . (int) $post->ID . '&lang=' . $code),
            'cindynow_ml_clone_' . (int) $post->ID . '_' . $code
        );

        echo '<div>';
        echo '<label style="display:block;font-weight:600;margin-bottom:4px;">' . esc_html($label) . '</label>';
        echo '<select name="' . esc_attr($meta_key) . '" style="width:100%;margin-bottom:6px;">';
        echo '<option value="0">— 未绑定（回退原文/词典）—</option>';
        foreach ($pages as $pg) {
            echo '<option value="' . (int) $pg->ID . '"' . selected($linked_id, (int) $pg->ID, false) . '>'
                . esc_html($pg->post_title . ' (#' . $pg->ID . ')') . '</option>';
        }
        echo '</select>';

        if ($linked_id > 0 && get_post($linked_id)) {
            $edit_link = get_edit_post_link($linked_id);
            if ($edit_link) {
                echo '<a class="button button-small" href="' . esc_url($edit_link) . '" target="_blank" rel="noopener">在 Gutenberg 中可视化编辑 &rarr;</a>';
            }
        } else {
            echo '<a class="button button-small" href="' . esc_url($clone_url) . '">+ 一键克隆为' . ($code === 'es' ? '西语' : '中文') . '独立区块页</a>';
        }
        echo '</div>';
    }

    echo '</div></div>';
}

/**
 * Save linked Gutenberg block page IDs from the page metabox.
 */
function cindynow_ml_save_block_independent_meta($post_id) {
    foreach (array('es', 'zh') as $code) {
        $key = "_cindy_ml_linked_page_{$code}";
        if (isset($_POST[$key])) {
            $linked_id = absint($_POST[$key]);
            if ($linked_id > 0 && $linked_id !== (int) $post_id && get_post_type($linked_id) === 'page') {
                update_post_meta($post_id, $key, $linked_id);
                update_post_meta($linked_id, '_cindy_ml_is_variant_of', (int) $post_id);
                update_post_meta($linked_id, '_cindy_ml_variant_lang', $code);
            } else {
                delete_post_meta($post_id, $key);
            }
        }
    }
}

/**
 * Admin action: one-click clone a page's Gutenberg blocks into a linked ES/ZH translation page.
 */
add_action('admin_post_cindynow_ml_clone_block_page', function () {
    $source_id = isset($_GET['source_id']) ? absint($_GET['source_id']) : 0;
    $lang      = isset($_GET['lang']) ? sanitize_key(wp_unslash($_GET['lang'])) : '';

    if ($source_id <= 0 || ($lang !== 'es' && $lang !== 'zh')) {
        wp_die('Invalid clone parameters.');
    }
    check_admin_referer('cindynow_ml_clone_' . $source_id . '_' . $lang);

    if (!current_user_can('edit_post', $source_id) || !current_user_can('publish_pages')) {
        wp_die('Insufficient permissions.');
    }

    $source = get_post($source_id);
    if (!($source instanceof WP_Post) || $source->post_type !== 'page') {
        wp_die('Source page not found.');
    }

    $suffix  = strtoupper($lang);
    $new_id  = wp_insert_post(array(
        'post_type'    => 'page',
        'post_status'  => 'publish',
        'post_title'   => $source->post_title . ' (' . $suffix . ')',
        'post_name'    => $source->post_name . '-' . $lang,
        'post_content' => wp_slash($source->post_content),
    ), true);

    if (is_wp_error($new_id)) {
        wp_die(esc_html($new_id->get_error_message()));
    }

    $tpl = get_post_meta($source_id, '_wp_page_template', true);
    if (is_string($tpl) && $tpl !== '') {
        update_post_meta($new_id, '_wp_page_template', $tpl);
    }

    update_post_meta($source_id, '_cindy_ml_translation_mode', 'block-independent');
    update_post_meta($source_id, "_cindy_ml_linked_page_{$lang}", (int) $new_id);
    update_post_meta($new_id, '_cindy_ml_is_variant_of', $source_id);
    update_post_meta($new_id, '_cindy_ml_variant_lang', $lang);

    wp_safe_redirect(get_edit_post_link($new_id, 'raw'));
    exit;
});

/**
 * Helper: exclude internal language-variant clone pages from XML sitemap duplicates.
 */
function cindynow_ml_is_variant_clone_page($post_id) {
    return (int) get_post_meta((int) $post_id, '_cindy_ml_is_variant_of', true) > 0;
}
