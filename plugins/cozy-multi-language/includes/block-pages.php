<?php
/**
 * Cozy Multi-Language — Independent Gutenberg Block Page Mode & Lifecycle (Layer 1)
 *
 * Enforces:
 *  - Strict "1 source, 1 language, 1 variant" uniqueness & anti-cycle/multi-level guards
 *  - Protected functional page hard blocks (save, bind, clone)
 *  - Draft-by-default one-click clone with duplicate-submission lock
 *  - Bidirectional metadata maintenance on replace, unbind, mode switch, trash, untrash, delete
 *  - Access permission inheritance: variant public visibility NEVER exceeds source page;
 *    passive invalidation (source draft/private/password/trash/delete) stays conservatively
 *    restricted across direct visit, search, REST API, WP Sitemap, Cozy Sitemap & Yoast Sitemap
 *    until explicitly released by an administrator
 *  - Non-cacheable 302 redirect on direct public visit to active variant permalink (Prefix & Cookie modes)
 *  - Read-only historical anomaly diagnostic scanner
 *
 * Unidirectional dependencies: Layer 0 (`context.php`, `visibility.php`) + Layer 1 (`routing.php`).
 *
 * @package CozyMultiLanguage
 * @since   3.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Check whether a post ID is an active internal variant of some source page.
 */
function cindynow_ml_is_variant_clone_page($post_id) {
    return (int) get_post_meta((int) $post_id, '_cindy_ml_is_variant_of', true) > 0;
}

/**
 * Check whether a post ID is passively restricted due to source page status/deletion change.
 */
function cindynow_ml_is_variant_passively_restricted($post_id) {
    return (string) get_post_meta((int) $post_id, '_cindy_ml_variant_restricted', true) === '1';
}

/**
 * Return all page IDs that should be excluded from public search, public REST, and Sitemaps
 * (active internal variants + passively restricted variants).
 *
 * @return int[]
 */
function cindynow_ml_get_non_public_variant_ids() {
    if (isset($GLOBALS['cindynow_ml_non_public_variant_ids_cache']) && is_array($GLOBALS['cindynow_ml_non_public_variant_ids_cache'])) {
        return $GLOBALS['cindynow_ml_non_public_variant_ids_cache'];
    }

    $ids = get_posts(array(
        'post_type'      => 'page',
        'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'no_found_rows'  => true,
        'meta_query'     => array(
            'relation' => 'OR',
            array(
                'key'     => '_cindy_ml_is_variant_of',
                'value'   => 0,
                'compare' => '>',
                'type'    => 'NUMERIC',
            ),
            array(
                'key'   => '_cindy_ml_variant_restricted',
                'value' => '1',
            ),
        ),
    ));

    $GLOBALS['cindynow_ml_non_public_variant_ids_cache'] = array_values(array_unique(array_filter(array_map('intval', is_array($ids) ? $ids : array()))));
    return $GLOBALS['cindynow_ml_non_public_variant_ids_cache'];
}

/**
 * Flush in-memory variant cache when variant metadata mutates in the same request.
 */
function cindynow_ml_reset_variant_cache() {
    $GLOBALS['cindynow_ml_non_public_variant_ids_cache'] = null;
    do_action('cozy_ml_block_page_links_changed');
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

    if (cindynow_ml_is_protected_functional_page($post_id)) {
        return 0;
    }

    $linked_id = (int) get_post_meta($post_id, "_cindy_ml_linked_page_{$lang}", true);
    if ($linked_id <= 0 || $linked_id === $post_id) {
        return 0;
    }

    $linked = get_post($linked_id);
    if (!($linked instanceof WP_Post) || $linked->post_type !== 'page' || $linked->post_status === 'trash') {
        return 0;
    }

    return $linked_id;
}

/**
 * Find any active source page(s) pointing to `$variant_id` via `_cindy_ml_linked_page_{es|zh}`.
 *
 * @param int $variant_id Target variant page ID.
 * @param int $exclude_source_id Optional source ID to ignore.
 * @return array<int, array{source_id: int, lang: string}>
 */
function cindynow_ml_find_sources_referencing_variant($variant_id, $exclude_source_id = 0) {
    $variant_id        = (int) $variant_id;
    $exclude_source_id = (int) $exclude_source_id;
    $matches           = array();

    if ($variant_id <= 0) {
        return $matches;
    }

    foreach (array('es', 'zh') as $code) {
        $sources = get_posts(array(
            'post_type'      => 'page',
            'post_status'    => array('publish', 'draft', 'pending', 'private', 'future'),
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'meta_key'       => "_cindy_ml_linked_page_{$code}",
            'meta_value'     => (string) $variant_id,
        ));
        foreach ((array) $sources as $sid) {
            $sid = (int) $sid;
            if ($sid > 0 && $sid !== $exclude_source_id) {
                $matches[] = array(
                    'source_id' => $sid,
                    'lang'      => $code,
                );
            }
        }
    }

    return $matches;
}

/**
 * Safely clear reverse metadata (`_cindy_ml_is_variant_of`, `_cindy_ml_variant_lang`)
 * ONLY when it still belongs to `$expected_source_id` and is NOT actively referenced
 * by any other valid source page.
 */
function cindynow_ml_safe_clear_variant_reverse_meta($variant_id, $expected_source_id, $expected_lang = null) {
    $variant_id         = (int) $variant_id;
    $expected_source_id = (int) $expected_source_id;
    if ($variant_id <= 0) {
        return false;
    }

    $current_owner = (int) get_post_meta($variant_id, '_cindy_ml_is_variant_of', true);
    $current_lang  = (string) get_post_meta($variant_id, '_cindy_ml_variant_lang', true);

    // Do not wipe reverse meta that has already been reassigned to a different source.
    if ($current_owner > 0 && $expected_source_id > 0 && $current_owner !== $expected_source_id) {
        return false;
    }
    if ($expected_lang !== null && $current_lang !== '' && $current_lang !== $expected_lang) {
        return false;
    }

    // Double-check if another valid source still references this variant; if so, repair pointer instead of wiping.
    $other_refs = cindynow_ml_find_sources_referencing_variant($variant_id, $expected_source_id);
    if (!empty($other_refs)) {
        update_post_meta($variant_id, '_cindy_ml_is_variant_of', (int) $other_refs[0]['source_id']);
        update_post_meta($variant_id, '_cindy_ml_variant_lang', (string) $other_refs[0]['lang']);
        return false;
    }

    delete_post_meta($variant_id, '_cindy_ml_is_variant_of');
    delete_post_meta($variant_id, '_cindy_ml_variant_lang');
    cindynow_ml_reset_variant_cache();
    return true;
}

/**
 * Persist a one-time Chinese admin notice for the current user after save_post / lifecycle operations.
 */
function cindynow_ml_push_admin_notice($message, $type = 'warning') {
    $uid = get_current_user_id();
    if ($uid <= 0 || !is_string($message) || $message === '') {
        return;
    }
    $key     = 'cindynow_ml_admin_notices_' . $uid;
    $notices = get_transient($key);
    if (!is_array($notices)) {
        $notices = array();
    }
    $notices[] = array(
        'type'    => in_array($type, array('success', 'warning', 'error', 'info'), true) ? $type : 'info',
        'message' => $message,
    );
    set_transient($key, $notices, 120);
}

add_action('admin_notices', function () {
    $uid = get_current_user_id();
    if ($uid <= 0) {
        return;
    }
    $key     = 'cindynow_ml_admin_notices_' . $uid;
    $notices = get_transient($key);
    if (!is_array($notices) || empty($notices)) {
        return;
    }
    delete_transient($key);
    foreach ($notices as $n) {
        if (!is_array($n) || empty($n['message'])) {
            continue;
        }
        $type = isset($n['type']) ? sanitize_key($n['type']) : 'info';
        echo '<div class="notice notice-' . esc_attr($type) . ' is-dismissible"><p>' . esc_html((string) $n['message']) . '</p></div>';
    }
});

/**
 * Validate a proposed `block-independent` link under strict "1 source, 1 language, 1 variant" rules.
 *
 * @param int    $source_id       Source page ID.
 * @param int    $target_id       Candidate variant page ID.
 * @param string $lang            'es' or 'zh'.
 * @param array  $batch_targets   Other language target IDs submitted in the same save call.
 * @param bool   $check_caps      Whether to verify current_user_can('edit_post', ...).
 * @return true|WP_Error
 */
function cindynow_ml_validate_block_page_link($source_id, $target_id, $lang, $batch_targets = array(), $check_caps = true) {
    $source_id = (int) $source_id;
    $target_id = (int) $target_id;

    if ($lang !== 'es' && $lang !== 'zh') {
        return new WP_Error('invalid_lang', '无效的目标语言代码。');
    }

    $source = get_post($source_id);
    $target = get_post($target_id);

    if (!($source instanceof WP_Post) || $source->post_type !== 'page' || $source->post_status === 'trash') {
        return new WP_Error('invalid_source', '源页面不存在或不是有效页面。');
    }
    if (!($target instanceof WP_Post) || $target->post_type !== 'page' || $target->post_status === 'trash') {
        return new WP_Error('invalid_target', '目标译页不存在、已移入回收站或不是有效页面。');
    }

    if ($check_caps && (!current_user_can('edit_post', $source_id) || !current_user_can('edit_post', $target_id))) {
        return new WP_Error('forbidden', '当前用户缺少编辑源页面或目标译页的权限。');
    }

    // 1. No self-reference.
    if ($source_id === $target_id) {
        return new WP_Error('self_reference', '不能将页面自身关联为独立译页。');
    }

    // 2. Protected functional pages cannot be source OR target.
    if (cindynow_ml_is_protected_functional_page($source_id)) {
        return new WP_Error('protected_source', '受保护功能页面禁止绑定独立多语言译页。');
    }
    if (cindynow_ml_is_protected_functional_page($target_id)) {
        return new WP_Error('protected_target', sprintf('目标页面 #%d 为受保护功能页，禁止作为独立译页绑定。', $target_id));
    }

    // 3. No multi-level / chained association & no cycles.
    $source_parent = (int) get_post_meta($source_id, '_cindy_ml_is_variant_of', true);
    if ($source_parent > 0) {
        return new WP_Error('chained_source', sprintf('当前页面已是页面 #%d 的关联译页，禁止多层关联。', $source_parent));
    }

    $target_child_es = (int) get_post_meta($target_id, '_cindy_ml_linked_page_es', true);
    $target_child_zh = (int) get_post_meta($target_id, '_cindy_ml_linked_page_zh', true);
    if ($target_child_es > 0 || $target_child_zh > 0) {
        return new WP_Error('chained_target', sprintf('目标页面 #%d 已是其他语言的源页面，禁止循环或多层关联。', $target_id));
    }

    // 4. No cross-language reuse on the same source page.
    $other_lang = ($lang === 'es') ? 'zh' : 'es';
    $other_id   = isset($batch_targets[$other_lang])
        ? (int) $batch_targets[$other_lang]
        : (int) get_post_meta($source_id, "_cindy_ml_linked_page_{$other_lang}", true);
    if ($other_id > 0 && $other_id === $target_id) {
        return new WP_Error('cross_lang_reuse', sprintf('页面 #%d 不能同时绑定为同一源页的多个语种译页。', $target_id));
    }

    // 5. No multi-source sharing of the same variant page.
    $existing_owner = (int) get_post_meta($target_id, '_cindy_ml_is_variant_of', true);
    if ($existing_owner > 0 && $existing_owner !== $source_id) {
        $owner_post = get_post($existing_owner);
        if ($owner_post instanceof WP_Post && $owner_post->post_status !== 'trash') {
            $owner_es = (int) get_post_meta($existing_owner, '_cindy_ml_linked_page_es', true);
            $owner_zh = (int) get_post_meta($existing_owner, '_cindy_ml_linked_page_zh', true);
            if ($owner_es === $target_id || $owner_zh === $target_id) {
                return new WP_Error('multi_source', sprintf('页面 #%d 已被源页面 #%d 关联使用，严禁多个源页共用同一译页。', $target_id, $existing_owner));
            }
        }
    }
    $other_sources = cindynow_ml_find_sources_referencing_variant($target_id, $source_id);
    if (!empty($other_sources)) {
        return new WP_Error('multi_source', sprintf('页面 #%d 已被源页面 #%d 关联使用，严禁多个源页共用同一译页。', $target_id, (int) $other_sources[0]['source_id']));
    }

    return true;
}

/**
 * Unbind a single language variant explicitly triggered by an administrator.
 * Preserves the variant's original publish status, clears passive restrictions,
 * safely removes reverse meta, and optionally records a notice for the admin.
 */
function cindynow_ml_explicitly_unbind_variant($source_id, $lang, $notify = true) {
    $source_id = (int) $source_id;
    $key       = "_cindy_ml_linked_page_{$lang}";
    $old_id    = (int) get_post_meta($source_id, $key, true);

    delete_post_meta($source_id, $key);

    if ($old_id > 0) {
        cindynow_ml_safe_clear_variant_reverse_meta($old_id, $source_id, $lang);
        delete_post_meta($old_id, '_cindy_ml_variant_restricted');
        delete_post_meta($old_id, '_cindy_ml_variant_restricted_reason');
        delete_post_meta($old_id, '_cindy_ml_variant_former_source');
        cindynow_ml_reset_variant_cache();

        if ($notify) {
            $old_post = get_post($old_id);
            if ($old_post instanceof WP_Post) {
                $status_label = $old_post->post_status === 'publish' ? '已发布（publish）' : $old_post->post_status;
                cindynow_ml_push_admin_notice(
                    sprintf(
                        '已解除源页 #%d（%s）与译页 #%d（%s）的关联。原译页已保留其原有发布状态（%s），未被自动修改状态，请按需在页面列表中管理。',
                        $source_id,
                        strtoupper($lang),
                        $old_id,
                        $old_post->post_title,
                        $status_label
                    ),
                    'info'
                );
            }
        }
    }
}

/**
 * Mark a variant page as passively restricted when its source page becomes
 * non-public, password-protected, trashed, or permanently deleted.
 */
function cindynow_ml_mark_variant_passively_restricted($variant_id, $source_id, $reason, $detach_link = false, $lang = null) {
    $variant_id = (int) $variant_id;
    $source_id  = (int) $source_id;
    if ($variant_id <= 0 || !get_post($variant_id)) {
        return;
    }

    update_post_meta($variant_id, '_cindy_ml_variant_restricted', '1');
    update_post_meta($variant_id, '_cindy_ml_variant_restricted_reason', sanitize_key((string) $reason));
    update_post_meta($variant_id, '_cindy_ml_variant_former_source', $source_id);

    if ($detach_link) {
        cindynow_ml_safe_clear_variant_reverse_meta($variant_id, $source_id, $lang);
    }
    cindynow_ml_reset_variant_cache();
}

/**
 * Render the linked Gutenberg page selector and one-click clone controls inside the
 * page metabox for `block-independent` mode.
 */
function cindynow_ml_render_block_independent_controls($post) {
    if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
        return;
    }

    if (cindynow_ml_is_protected_functional_page($post->ID)) {
        return;
    }

    // If this page is passively restricted, show clear status + explicit release button.
    if (cindynow_ml_is_variant_passively_restricted($post->ID)) {
        $reason       = (string) get_post_meta($post->ID, '_cindy_ml_variant_restricted_reason', true);
        $former_src   = (int) get_post_meta($post->ID, '_cindy_ml_variant_former_source', true);
        $release_url  = wp_nonce_url(
            admin_url('admin-post.php?action=cindynow_ml_release_restricted_variant&post_id=' . (int) $post->ID),
            'cindynow_ml_release_' . (int) $post->ID
        );
        echo '<div style="background:#fcf0f1;border:1px solid #d63638;border-radius:8px;padding:12px;margin:0 0 14px;">';
        echo '<p style="margin:0 0 8px;color:#8a1f11;"><strong>访问受限保护：</strong>此页面曾作为源页面 #' . (int) $former_src . ' 的独立译页，因源页面状态变化（<code>' . esc_html($reason) . '</code>）已触发被动访问保护，目前不对普通访客公开或被搜索/REST/Sitemap 收录。</p>';
        echo '<a class="button button-small" href="' . esc_url($release_url) . '">管理员确认：解除被动受限并恢复为普通独立页面</a>';
        echo '</div>';
    }

    // If this page is itself an active variant of another source page, prevent chained binding.
    $parent_source = (int) get_post_meta($post->ID, '_cindy_ml_is_variant_of', true);
    if ($parent_source > 0) {
        $parent_lang = strtoupper((string) get_post_meta($post->ID, '_cindy_ml_variant_lang', true));
        $edit_parent = get_edit_post_link($parent_source);
        echo '<div style="background:#f6f7f7;border:1px solid #c3c4c7;border-radius:8px;padding:12px;margin:0 0 14px;">';
        echo '<p style="margin:0;">当前页面是源页面 <strong>#' . (int) $parent_source . '</strong> 的 <strong>' . esc_html($parent_lang) . '</strong> 独立区块译页（禁止多层关联）。';
        if ($edit_parent) {
            echo ' <a href="' . esc_url($edit_parent) . '">前往编辑源页面 &rarr;</a>';
        }
        echo '</p></div>';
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
    echo '<p style="margin:0 0 10px;color:#50575e;">强制“单源页、单语言、单译页”约束；一键克隆默认创建为草稿（draft），发布且无密码保护后才对普通访客生效。</p>';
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
            if (cindynow_ml_is_protected_functional_page($pg->ID)) {
                continue;
            }
            $pg_owner = (int) get_post_meta($pg->ID, '_cindy_ml_is_variant_of', true);
            if ($pg_owner > 0 && $pg_owner !== (int) $post->ID) {
                continue;
            }
            $status_tag = $pg->post_status !== 'publish' ? ' [' . $pg->post_status . ']' : '';
            echo '<option value="' . (int) $pg->ID . '"' . selected($linked_id, (int) $pg->ID, false) . '>'
                . esc_html($pg->post_title . ' (#' . $pg->ID . ')' . $status_tag) . '</option>';
        }
        echo '</select>';

        $linked_post = $linked_id > 0 ? get_post($linked_id) : null;
        if ($linked_post instanceof WP_Post && $linked_post->post_status !== 'trash') {
            $edit_link = get_edit_post_link($linked_id);
            if ($edit_link) {
                echo '<a class="button button-small" href="' . esc_url($edit_link) . '" target="_blank" rel="noopener">在 Gutenberg 中可视化编辑 &rarr;</a>';
            }
            if ($linked_post->post_status !== 'publish' || (string) $linked_post->post_password !== '') {
                echo '<p class="description" style="margin:4px 0 0;color:#8a6d3b;">当前译页状态为 <code>' . esc_html($linked_post->post_status) . '</code>' . ((string) $linked_post->post_password !== '' ? '（含密码保护）' : '') . '，仅发布且无密码后才对普通访客生效。</p>';
            }
        } else {
            echo '<a class="button button-small" href="' . esc_url($clone_url) . '">+ 一键克隆为' . ($code === 'es' ? '西语' : '中文') . '草稿区块页</a>';
        }
        echo '</div>';
    }

    echo '</div></div>';
}

/**
 * Save linked Gutenberg block page IDs from the page metabox with full validation
 * and bidirectional metadata integrity.
 */
function cindynow_ml_save_block_independent_meta($post_id) {
    $post_id = (int) $post_id;
    $post    = get_post($post_id);
    if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
        return;
    }

    // Hard block saving independent page bindings on protected functional pages.
    if (cindynow_ml_is_protected_functional_page($post_id)) {
        return;
    }

    // If admin switched translation mode AWAY from `block-independent`, cleanly unbind active links
    // while preserving the variant pages' existing publish status and informing the admin.
    $effective_mode = (string) get_post_meta($post_id, '_cindy_ml_translation_mode', true);
    if (isset($_POST['_cindy_ml_translation_mode']) && $effective_mode !== 'block-independent') {
        foreach (array('es', 'zh') as $code) {
            if ((int) get_post_meta($post_id, "_cindy_ml_linked_page_{$code}", true) > 0) {
                cindynow_ml_explicitly_unbind_variant($post_id, $code, true);
            }
        }
        return;
    }

    $batch_targets = array();
    foreach (array('es', 'zh') as $code) {
        $key = "_cindy_ml_linked_page_{$code}";
        if (isset($_POST[$key])) {
            $batch_targets[$code] = absint($_POST[$key]);
        }
    }

    foreach (array('es', 'zh') as $code) {
        $key = "_cindy_ml_linked_page_{$code}";
        if (!isset($_POST[$key])) {
            continue;
        }
        $new_id = absint($_POST[$key]);
        $old_id = (int) get_post_meta($post_id, $key, true);

        if ($new_id === $old_id) {
            continue;
        }

        // Admin explicitly unbound this language.
        if ($new_id === 0) {
            cindynow_ml_explicitly_unbind_variant($post_id, $code, true);
            continue;
        }

        // Validate new target under strict uniqueness/cycle/permission rules.
        $check = cindynow_ml_validate_block_page_link($post_id, $new_id, $code, $batch_targets, true);
        if (is_wp_error($check)) {
            cindynow_ml_push_admin_notice('独立区块译页关联被拒绝（' . strtoupper($code) . '）：' . $check->get_error_message(), 'error');
            continue;
        }

        // Clean up old binding safely when replacing an existing variant.
        if ($old_id > 0 && $old_id !== $new_id) {
            cindynow_ml_explicitly_unbind_variant($post_id, $code, true);
        }

        update_post_meta($post_id, $key, $new_id);
        update_post_meta($new_id, '_cindy_ml_is_variant_of', $post_id);
        update_post_meta($new_id, '_cindy_ml_variant_lang', $code);

        // If source is currently non-public or password-protected, inherit conservative restriction immediately.
        if ($post->post_status !== 'publish' || (string) $post->post_password !== '') {
            $reason = (string) $post->post_password !== '' ? 'source_password' : 'source_status';
            cindynow_ml_mark_variant_passively_restricted($new_id, $post_id, $reason, false, $code);
        } else {
            delete_post_meta($new_id, '_cindy_ml_variant_restricted');
            delete_post_meta($new_id, '_cindy_ml_variant_restricted_reason');
            delete_post_meta($new_id, '_cindy_ml_variant_former_source');
        }
        cindynow_ml_reset_variant_cache();
    }
}

/**
 * Admin action: one-click clone a page's Gutenberg blocks into a linked ES/ZH translation page.
 * Defaults to `draft` status, blocks protected functional pages & chained variants, and
 * guards against duplicate submissions.
 */
add_action('admin_post_cindynow_ml_clone_block_page', function () {
    $source_id = isset($_GET['source_id']) ? absint($_GET['source_id']) : 0;
    $lang      = isset($_GET['lang']) ? sanitize_key(wp_unslash($_GET['lang'])) : '';

    if ($source_id <= 0 || ($lang !== 'es' && $lang !== 'zh')) {
        wp_die('Invalid clone parameters.');
    }
    check_admin_referer('cindynow_ml_clone_' . $source_id . '_' . $lang);

    if (!current_user_can('edit_post', $source_id) || !current_user_can('edit_pages')) {
        wp_die('Insufficient permissions.');
    }

    $source = get_post($source_id);
    if (!($source instanceof WP_Post) || $source->post_type !== 'page' || $source->post_status === 'trash') {
        wp_die('Source page not found.');
    }

    // Hard block cloning protected functional pages or existing variant pages.
    if (cindynow_ml_is_protected_functional_page($source_id)) {
        wp_die('受保护的功能页面禁止克隆或绑定独立多语言区块译页。');
    }
    if ((int) get_post_meta($source_id, '_cindy_ml_is_variant_of', true) > 0) {
        wp_die('当前页面已是其他页面的独立译页，禁止多层克隆关联。');
    }

    // Idempotent duplicate-submission guard: if already linked to a non-trashed page, redirect to it.
    $existing_id = cindynow_ml_get_linked_block_page_id($source_id, $lang);
    if ($existing_id > 0) {
        wp_safe_redirect(get_edit_post_link($existing_id, 'raw'));
        exit;
    }

    // Short-lived atomic lock preventing concurrent double-click duplicate clones.
    $lock_option = "cindynow_ml_clone_lock_{$source_id}_{$lang}";
    if (!add_option($lock_option, (string) time(), '', false)) {
        $lock_ts = (int) get_option($lock_option, 0);
        if ($lock_ts > 0 && (time() - $lock_ts) < 15) {
            wp_die('正在创建独立译页，请勿重复点击，请稍后刷新源页面查看。');
        }
        update_option($lock_option, (string) time(), false);
    }

    try {
        // Re-check after acquiring lock.
        $existing_id = cindynow_ml_get_linked_block_page_id($source_id, $lang);
        if ($existing_id > 0) {
            wp_safe_redirect(get_edit_post_link($existing_id, 'raw'));
            exit;
        }

        $suffix = strtoupper($lang);
        $new_id = wp_insert_post(array(
            'post_type'    => 'page',
            'post_status'  => 'draft',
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
        cindynow_ml_reset_variant_cache();
    } finally {
        delete_option($lock_option);
    }

    wp_safe_redirect(get_edit_post_link($new_id, 'raw'));
    exit;
});

/**
 * Admin action: explicit administrator confirmation to release a passively restricted variant
 * back to normal standalone page status.
 */
add_action('admin_post_cindynow_ml_release_restricted_variant', function () {
    $post_id = isset($_GET['post_id']) ? absint($_GET['post_id']) : 0;
    if ($post_id <= 0) {
        wp_die('Invalid page ID.');
    }
    check_admin_referer('cindynow_ml_release_' . $post_id);
    if (!current_user_can('edit_post', $post_id)) {
        wp_die('Insufficient permissions.');
    }

    delete_post_meta($post_id, '_cindy_ml_variant_restricted');
    delete_post_meta($post_id, '_cindy_ml_variant_restricted_reason');
    delete_post_meta($post_id, '_cindy_ml_variant_former_source');
    cindynow_ml_reset_variant_cache();

    cindynow_ml_push_admin_notice(sprintf('管理员已确认解除页面 #%d 的被动受限状态，现已恢复为普通独立页面。', $post_id), 'success');
    wp_safe_redirect(get_edit_post_link($post_id, 'raw'));
    exit;
});

// ============================================================
// LIFECYCLE HOOKS: Source Status Inheritance, Trash, Untrash & Delete
// ============================================================

/**
 * Sync variant passive access restrictions whenever a source page's status or password changes.
 * Conservative policy: passive restriction NEVER auto-releases into independent public exposure.
 */
add_action('save_post_page', function ($post_id, $post) {
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!($post instanceof WP_Post) || $post->post_type !== 'page' || wp_is_post_revision($post_id)) {
        return;
    }

    foreach (array('es', 'zh') as $code) {
        $vid = (int) get_post_meta($post_id, "_cindy_ml_linked_page_{$code}", true);
        if ($vid <= 0) {
            continue;
        }
        $v_owner = (int) get_post_meta($vid, '_cindy_ml_is_variant_of', true);
        if ($v_owner !== (int) $post_id) {
            continue;
        }
        if ($post->post_status !== 'publish') {
            cindynow_ml_mark_variant_passively_restricted($vid, (int) $post_id, 'source_status', false, $code);
        } elseif ((string) $post->post_password !== '') {
            cindynow_ml_mark_variant_passively_restricted($vid, (int) $post_id, 'source_password', false, $code);
        } else {
            // Source is actively linked & back to public without password; variant remains an internal
            // linked variant (redirected to source URL, never independently public).
            $reason = (string) get_post_meta($vid, '_cindy_ml_variant_restricted_reason', true);
            if ($reason === 'source_status' || $reason === 'source_password') {
                delete_post_meta($vid, '_cindy_ml_variant_restricted');
                delete_post_meta($vid, '_cindy_ml_variant_restricted_reason');
                delete_post_meta($vid, '_cindy_ml_variant_former_source');
                cindynow_ml_reset_variant_cache();
            }
        }
    }
}, 20, 2);

/**
 * Handle trashing either a variant page OR a source page.
 */
add_action('wp_trash_post', function ($post_id) {
    $post_id = (int) $post_id;
    $post    = get_post($post_id);
    if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
        return;
    }

    // Case A: Trashed page is a variant -> detach active link from source & mark for draft restore.
    $source_id = (int) get_post_meta($post_id, '_cindy_ml_is_variant_of', true);
    $v_lang    = (string) get_post_meta($post_id, '_cindy_ml_variant_lang', true);
    if ($source_id > 0) {
        if ($v_lang === 'es' || $v_lang === 'zh') {
            $cur_linked = (int) get_post_meta($source_id, "_cindy_ml_linked_page_{$v_lang}", true);
            if ($cur_linked === $post_id) {
                delete_post_meta($source_id, "_cindy_ml_linked_page_{$v_lang}");
            }
        }
        cindynow_ml_safe_clear_variant_reverse_meta($post_id, $source_id, $v_lang !== '' ? $v_lang : null);
        update_post_meta($post_id, '_cindy_ml_trashed_variant', '1');
        cindynow_ml_reset_variant_cache();
    }

    // Case B: Trashed page is a source -> detach links & conservatively restrict all linked variants.
    foreach (array('es', 'zh') as $code) {
        $vid = (int) get_post_meta($post_id, "_cindy_ml_linked_page_{$code}", true);
        if ($vid > 0) {
            delete_post_meta($post_id, "_cindy_ml_linked_page_{$code}");
            cindynow_ml_mark_variant_passively_restricted($vid, $post_id, 'source_trashed', true, $code);
        }
    }
}, 10);

/**
 * When a previously trashed variant page is restored from Trash, restore it as a plain `draft`
 * and NEVER auto-overwrite any new binding on its former source page.
 */
add_filter('wp_untrash_post_status', function ($new_status, $post_id) {
    if ((string) get_post_meta((int) $post_id, '_cindy_ml_trashed_variant', true) === '1') {
        return 'draft';
    }
    return $new_status;
}, 20, 2);

add_action('untrashed_post', function ($post_id) {
    if ((string) get_post_meta((int) $post_id, '_cindy_ml_trashed_variant', true) === '1') {
        delete_post_meta((int) $post_id, '_cindy_ml_trashed_variant');
    }
});

/**
 * Handle permanent deletion of either a variant page OR a source page.
 */
add_action('before_delete_post', function ($post_id) {
    $post_id = (int) $post_id;
    $post    = get_post($post_id);
    if (!($post instanceof WP_Post) || $post->post_type !== 'page') {
        return;
    }

    // Case A: Variant permanently deleted -> clear source link ONLY if it still points here.
    $source_id = (int) get_post_meta($post_id, '_cindy_ml_is_variant_of', true);
    $v_lang    = (string) get_post_meta($post_id, '_cindy_ml_variant_lang', true);
    if ($source_id > 0 && ($v_lang === 'es' || $v_lang === 'zh')) {
        if ((int) get_post_meta($source_id, "_cindy_ml_linked_page_{$v_lang}", true) === $post_id) {
            delete_post_meta($source_id, "_cindy_ml_linked_page_{$v_lang}");
        }
        cindynow_ml_reset_variant_cache();
    }

    // Case B: Source permanently deleted -> conservatively restrict all linked variants so they
    // NEVER accidentally become independently public or indexed.
    foreach (array('es', 'zh') as $code) {
        $vid = (int) get_post_meta($post_id, "_cindy_ml_linked_page_{$code}", true);
        if ($vid > 0) {
            delete_post_meta($post_id, "_cindy_ml_linked_page_{$code}");
            cindynow_ml_mark_variant_passively_restricted($vid, $post_id, 'source_deleted', true, $code);
        }
    }
}, 10);

// ============================================================
// DIRECT ACCESS, SEARCH, REST API & SITEMAP ENFORCEMENT
// ============================================================

/**
 * Intercept direct frontend visits to internal variant pages or passively restricted variants.
 *
 * - Admin edit / authorized preview retains normal WordPress behavior.
 * - Passively restricted or non-public/password-protected source -> HTTP 404 (no leak).
 * - Legitimate public visit to an active published variant -> non-cacheable 302 redirect
 *   to the source page's canonical URL in the variant's language (covers Prefix & Cookie modes).
 */
add_action('template_redirect', function () {
    if (is_admin() || !is_singular('page')) {
        return;
    }

    $post_id = get_queried_object_id();
    if ($post_id <= 0) {
        return;
    }

    $is_restricted = cindynow_ml_is_variant_passively_restricted($post_id);
    $source_id     = (int) get_post_meta($post_id, '_cindy_ml_is_variant_of', true);
    $variant_lang  = (string) get_post_meta($post_id, '_cindy_ml_variant_lang', true);

    if (!$is_restricted && $source_id <= 0) {
        return;
    }

    // Preserve admin editing & legitimate preview behavior.
    if (is_user_logged_in() && is_preview() && current_user_can('edit_post', $post_id)) {
        return;
    }

    $send_404 = function () {
        global $wp_query;
        if ($wp_query instanceof WP_Query) {
            $wp_query->set_404();
        }
        status_header(404);
        nocache_headers();
        header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    };

    // Passively restricted variant: never publicly accessible for ordinary visitors.
    if ($is_restricted) {
        if (is_user_logged_in() && current_user_can('edit_post', $post_id)) {
            return;
        }
        $send_404();
        return;
    }

    // Active variant: verify permission inheritance from source page FIRST.
    $variant_post = get_post($post_id);
    $source_post  = get_post($source_id);

    $source_public_ok = ($source_post instanceof WP_Post)
        && $source_post->post_type === 'page'
        && $source_post->post_status === 'publish'
        && (string) $source_post->post_password === '';

    $variant_public_ok = ($variant_post instanceof WP_Post)
        && $variant_post->post_status === 'publish'
        && (string) $variant_post->post_password === '';

    $link_valid = ($variant_lang === 'es' || $variant_lang === 'zh')
        && $source_id !== $post_id
        && (int) get_post_meta($source_id, "_cindy_ml_linked_page_{$variant_lang}", true) === $post_id;

    if (!$source_public_ok || !$variant_public_ok || !$link_valid) {
        if (is_user_logged_in() && current_user_can('edit_post', $post_id)) {
            return;
        }
        $send_404();
        return;
    }

    // Compute canonical target URL in the variant's language (covers Prefix & Cookie modes).
    $raw_source_url = get_permalink($source_id);
    if (!is_string($raw_source_url) || $raw_source_url === '') {
        $send_404();
        return;
    }

    $parsed_src = wp_parse_url($raw_source_url);
    $clean_path = isset($parsed_src['path']) ? cindynow_ml_strip_lang_prefix($parsed_src['path']) : '/';
    $clean_url  = home_url($clean_path);

    if (function_exists('cindynow_ml_is_prefix_mode') && cindynow_ml_is_prefix_mode()) {
        $target_url = cindynow_ml_localize_url($clean_url, $variant_lang, true);
    } else {
        // Cookie mode: synchronize language cookie to the variant's language and redirect to clean source URL.
        if (!headers_sent()) {
            $cookie_path = (defined('COOKIEPATH') && COOKIEPATH) ? COOKIEPATH : '/';
            setcookie(
                CINDYNOW_ML_COOKIE,
                $variant_lang,
                time() + 30 * DAY_IN_SECONDS,
                $cookie_path,
                defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
                is_ssl(),
                false
            );
        }
        $_COOKIE[CINDYNOW_ML_COOKIE] = $variant_lang;
        $target_url                  = $clean_url;
    }

    // Prevent redirect loops (compare normalized path).
    $current_orig = isset($GLOBALS['cindynow_ml_original_request_uri']) ? (string) $GLOBALS['cindynow_ml_original_request_uri'] : '';
    $current_path = rtrim((string) strtok($current_orig, '?'), '/');
    $target_path  = rtrim((string) wp_parse_url($target_url, PHP_URL_PATH), '/');
    if ($current_path === $target_path) {
        return;
    }

    nocache_headers();
    header('Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    wp_safe_redirect($target_url, 302);
    exit;
}, 1);

/**
 * Exclude internal variant pages & passively restricted variants from frontend site search.
 */
add_action('pre_get_posts', function ($query) {
    if (!($query instanceof WP_Query) || is_admin() || !$query->is_main_query()) {
        return;
    }
    if ($query->is_search()) {
        $excluded = cindynow_ml_get_non_public_variant_ids();
        if (!empty($excluded)) {
            $existing = (array) $query->get('post__not_in');
            $query->set('post__not_in', array_values(array_unique(array_merge($existing, $excluded))));
        }
    }
}, 20);

/**
 * Exclude internal & passively restricted variants from public WP REST API page collection queries.
 */
add_filter('rest_page_query', function ($args) {
    if (is_user_logged_in() && current_user_can('edit_pages')) {
        return $args;
    }
    $excluded = cindynow_ml_get_non_public_variant_ids();
    if (!empty($excluded)) {
        $existing             = isset($args['post__not_in']) ? (array) $args['post__not_in'] : array();
        $args['post__not_in'] = array_values(array_unique(array_merge($existing, $excluded)));
    }
    return $args;
}, 20);

/**
 * Block direct unauthenticated/non-editor REST GET `/wp-json/wp/v2/pages/{id}` on internal
 * or passively restricted variant pages so no content leaks through REST endpoints.
 */
add_filter('rest_pre_dispatch', function ($result, $server, $request) {
    if ($result !== null || !($request instanceof WP_REST_Request)) {
        return $result;
    }
    $route = (string) $request->get_route();
    if (preg_match('#^/wp/v2/pages/(\d+)$#', $route, $m)) {
        $pid = (int) $m[1];
        if ($pid > 0 && (cindynow_ml_is_variant_clone_page($pid) || cindynow_ml_is_variant_passively_restricted($pid))) {
            if (!is_user_logged_in() || !current_user_can('edit_post', $pid)) {
                return new WP_Error('rest_post_invalid_id', __('Invalid post ID.'), array('status' => 404));
            }
        }
    }
    return $result;
}, 20, 3);

/**
 * Exclude internal & passively restricted variants from WordPress Core native XML Sitemap.
 */
add_filter('wp_sitemaps_posts_query_args', function ($args, $post_type) {
    if ($post_type !== 'page') {
        return $args;
    }
    $excluded = cindynow_ml_get_non_public_variant_ids();
    if (!empty($excluded)) {
        $existing             = isset($args['post__not_in']) ? (array) $args['post__not_in'] : array();
        $args['post__not_in'] = array_values(array_unique(array_merge($existing, $excluded)));
    }
    return $args;
}, 20, 2);

/**
 * Exclude internal & passively restricted variants from Yoast SEO XML Sitemap.
 */
add_filter('wpseo_exclude_from_sitemap_by_post_ids', function ($excluded_ids) {
    $excluded_ids = is_array($excluded_ids) ? $excluded_ids : array();
    $variants     = cindynow_ml_get_non_public_variant_ids();
    if (!empty($variants)) {
        $excluded_ids = array_values(array_unique(array_merge($excluded_ids, $variants)));
    }
    return $excluded_ids;
}, 20);

// ============================================================
// READ-ONLY HISTORICAL ANOMALY DETECTION (Never Mutates DB)
// ============================================================

/**
 * Scan block-independent page relationships for historical anomalies without mutating any data.
 *
 * @return array<int, array{code: string, post_id: int, detail: string}>
 */
function cindynow_ml_detect_block_page_anomalies() {
    $anomalies = array();

    $pages = get_posts(array(
        'post_type'      => 'page',
        'post_status'    => array('publish', 'draft', 'pending', 'private', 'future', 'trash'),
        'posts_per_page' => -1,
        'no_found_rows'  => true,
    ));

    $variant_claimants = array();

    foreach ($pages as $pg) {
        if (!($pg instanceof WP_Post)) {
            continue;
        }
        $pid    = (int) $pg->ID;
        $es_id  = (int) get_post_meta($pid, '_cindy_ml_linked_page_es', true);
        $zh_id  = (int) get_post_meta($pid, '_cindy_ml_linked_page_zh', true);
        $parent = (int) get_post_meta($pid, '_cindy_ml_is_variant_of', true);
        $vlang  = (string) get_post_meta($pid, '_cindy_ml_variant_lang', true);

        if (($es_id > 0 || $zh_id > 0) && cindynow_ml_is_protected_functional_page($pid)) {
            $anomalies[] = array(
                'code'    => 'protected_source_bound',
                'post_id' => $pid,
                'detail'  => sprintf('受保护功能页 #%d（%s）存在历史独立译页绑定元数据（运行期已拦截）。', $pid, $pg->post_title),
            );
        }

        if ($es_id > 0 && $zh_id > 0 && $es_id === $zh_id) {
            $anomalies[] = array(
                'code'    => 'cross_lang_duplicate',
                'post_id' => $pid,
                'detail'  => sprintf('源页 #%d 同时将页面 #%d 绑定为 ES 与 ZH 译页。', $pid, $es_id),
            );
        }

        if (($es_id > 0 || $zh_id > 0) && $parent > 0) {
            $anomalies[] = array(
                'code'    => 'chained_link',
                'post_id' => $pid,
                'detail'  => sprintf('页面 #%d 既是源页 #%d 的译页，又绑定了下级译页（多层关联）。', $pid, $parent),
            );
        }

        foreach (array('es' => $es_id, 'zh' => $zh_id) as $code => $tid) {
            if ($tid <= 0) {
                continue;
            }
            if ($tid === $pid) {
                $anomalies[] = array(
                    'code'    => 'self_reference',
                    'post_id' => $pid,
                    'detail'  => sprintf('页面 #%d 将自身绑定为 %s 译页。', $pid, strtoupper($code)),
                );
                continue;
            }
            $variant_claimants[$tid][] = array('source_id' => $pid, 'lang' => $code);
            $tpost = get_post($tid);
            if (!($tpost instanceof WP_Post) || $tpost->post_type !== 'page' || $tpost->post_status === 'trash') {
                $anomalies[] = array(
                    'code'    => 'dangling_target',
                    'post_id' => $pid,
                    'detail'  => sprintf('源页 #%d 的 %s 译页 #%d 不存在或位于回收站。', $pid, strtoupper($code), $tid),
                );
            } elseif (cindynow_ml_is_protected_functional_page($tid)) {
                $anomalies[] = array(
                    'code'    => 'protected_target_bound',
                    'post_id' => $pid,
                    'detail'  => sprintf('源页 #%d 的 %s 译页 #%d 是受保护功能页。', $pid, strtoupper($code), $tid),
                );
            } else {
                $rev = (int) get_post_meta($tid, '_cindy_ml_is_variant_of', true);
                if ($rev !== $pid) {
                    $anomalies[] = array(
                        'code'    => 'reverse_meta_mismatch',
                        'post_id' => $tid,
                        'detail'  => sprintf('译页 #%d 的反向源页记录（#%d）与源页 #%d 不一致。', $tid, $rev, $pid),
                    );
                }
            }
        }

        if ($parent > 0) {
            $ppost = get_post($parent);
            if (!($ppost instanceof WP_Post) || $ppost->post_status === 'trash') {
                $anomalies[] = array(
                    'code'    => 'orphan_variant',
                    'post_id' => $pid,
                    'detail'  => sprintf('译页 #%d 指向已不存在或已删除的源页 #%d。', $pid, $parent),
                );
            } elseif ($vlang === 'es' || $vlang === 'zh') {
                $fwd = (int) get_post_meta($parent, "_cindy_ml_linked_page_{$vlang}", true);
                if ($fwd !== $pid) {
                    $anomalies[] = array(
                        'code'    => 'forward_meta_mismatch',
                        'post_id' => $pid,
                        'detail'  => sprintf('译页 #%d 声明属于源页 #%d（%s），但源页未指向该译页。', $pid, $parent, strtoupper($vlang)),
                    );
                }
            }
        }

        if (cindynow_ml_is_variant_passively_restricted($pid)) {
            $anomalies[] = array(
                'code'    => 'passively_restricted_variant',
                'post_id' => $pid,
                'detail'  => sprintf('页面 #%d（%s）处于被动受限状态，等待管理员审核确认。', $pid, $pg->post_title),
            );
        }
    }

    foreach ($variant_claimants as $tid => $refs) {
        if (count($refs) > 1) {
            $src_list = implode(', ', array_map(function ($r) {
                return '#' . $r['source_id'] . '(' . strtoupper($r['lang']) . ')';
            }, $refs));
            $anomalies[] = array(
                'code'    => 'multi_source_shared_variant',
                'post_id' => (int) $tid,
                'detail'  => sprintf('译页 #%d 被多个源页共用：%s。', (int) $tid, $src_list),
            );
        }
    }

    return $anomalies;
}
