<?php
/**
 * Cozy Multi-Language — WP-Admin Metabox & Settings UI Module (Layer 4)
 *
 * Manages the Product/Page/Post multilingual metabox (`cindynow_ml_metabox`),
 * `save_post` persistence, and `Settings -> 多语言翻译` management page.
 *
 * Unidirectional dependencies: Layers 0–3 (no lower layer may depend on `admin-ui.php`).
 *
 * @package CozyMultiLanguage
 * @since   3.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

// ============================================================
// ADMIN METABOX: Easy manual override for ES & ZH on Products, Pages & Posts
// ============================================================
add_action('add_meta_boxes', function () {
    add_meta_box(
        'cindynow_ml_metabox',
        '多语言翻译（西班牙语 / 简体中文）',
        'cindynow_ml_render_metabox',
        array('product', 'page', 'post'),
        'normal',
        'default'
    );
});

function cindynow_ml_render_metabox($post) {
    wp_nonce_field('cindynow_ml_save_meta', 'cindynow_ml_nonce');
    $is_product   = ($post->post_type === 'product');
    $is_protected = (!$is_product && $post->post_type === 'page' && cindynow_ml_is_protected_functional_page($post->ID));

    $fields = array(
        'es' => array('label' => '西班牙语（Español）'),
        'zh' => array('label' => '简体中文（中文）'),
    );

    if ($is_protected) {
        echo '<div style="background:#fff8e5;border:1px solid #dba617;border-radius:8px;padding:12px;margin:0 0 14px;">';
        echo '<p style="margin:0;color:#5c3c00;"><strong>受保护功能页面提示：</strong>当前页面已被识别为受保护功能页（如商店 / 购物车 / 结账 / 我的账户 / 收藏夹 / 商品对比，或包含受保护功能区块/短代码）。为防止破坏核心交互，已自动禁用正文替换框与独立区块译页绑定（历史已保存字段仍保留在数据库中，前台不会覆盖正文）。您仍可安全编辑下方多语言页面标题。</p>';
        echo '</div>';
    } else {
        echo '<p style="color:#666;margin-top:0;">如留空，系统会自动使用内置翻译或默认英文；填写后将优先显示你在这里保存的翻译内容。</p>';
    }

    if (!$is_product && !$is_protected) {
        $mode_val = get_post_meta($post->ID, '_cindy_ml_translation_mode', true);
        echo '<p style="margin:0 0 12px;"><label style="font-weight:600;margin-right:8px;">页面翻译模式：</label>';
        echo '<select name="_cindy_ml_translation_mode">';
        echo '<option value=""' . selected($mode_val, '', false) . '>自动（首页走词典实时翻译，普通页走独立字段）</option>';
        echo '<option value="field-translation"' . selected($mode_val, 'field-translation', false) . '>独立三语字段（field-translation）</option>';
        echo '<option value="block-dictionary"' . selected($mode_val, 'block-dictionary', false) . '>单套区块 + 词典实时翻译（block-dictionary）</option>';
        if ($post->post_type === 'page') {
            echo '<option value="block-independent"' . selected($mode_val, 'block-independent', false) . '>独立多语言 Gutenberg 区块页面（block-independent）</option>';
        }
        echo '</select></p>';
        if ($post->post_type === 'page' && function_exists('cindynow_ml_render_block_independent_controls')) {
            cindynow_ml_render_block_independent_controls($post);
        }
    }
    echo '<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">';

    foreach ($fields as $code => $cfg) {
        $title_key = $is_product ? "_cindy_ml_{$code}_name" : "_cindy_ml_{$code}_title";
        $short_key = "_cindy_ml_{$code}_short";
        $desc_key  = $is_product ? "_cindy_ml_{$code}_desc" : "_cindy_ml_{$code}_content";

        $t_val = get_post_meta($post->ID, $title_key, true);
        $s_val = get_post_meta($post->ID, $short_key, true);
        $d_val = get_post_meta($post->ID, $desc_key, true);

        echo '<div style="background:#fafafa;border:1px solid #e2e2e2;border-radius:8px;padding:12px;">';
        echo '<h4 style="margin:0 0 10px;">' . esc_html($cfg['label']) . '</h4>';

        echo '<p style="margin:0 0 8px;"><label style="display:block;font-weight:600;margin-bottom:4px;">标题</label>';
        echo '<input type="text" name="' . esc_attr($title_key) . '" value="' . esc_attr($t_val) . '" style="width:100%;" /></p>';

        if ($is_product) {
            echo '<p style="margin:0 0 8px;"><label style="display:block;font-weight:600;margin-bottom:4px;">简短介绍</label>';
            echo '<textarea name="' . esc_attr($short_key) . '" rows="3" style="width:100%;">' . esc_textarea($s_val) . '</textarea></p>';
        }

        if (!$is_protected) {
            echo '<p style="margin:0;"><label style="display:block;font-weight:600;margin-bottom:4px;">详细内容（支持 HTML）</label>';
            echo '<textarea name="' . esc_attr($desc_key) . '" rows="5" style="width:100%;">' . esc_textarea($d_val) . '</textarea></p>';
        }

        echo '</div>';
    }
    echo '</div>';
}

add_action('save_post', function ($post_id) {
    if (!isset($_POST['cindynow_ml_nonce']) || !wp_verify_nonce(wp_unslash($_POST['cindynow_ml_nonce']), 'cindynow_ml_save_meta')) {
        return;
    }
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
        return;
    }
    if (!current_user_can('edit_post', $post_id)) {
        return;
    }

    $is_protected = (get_post_type($post_id) === 'page' && cindynow_ml_is_protected_functional_page($post_id));

    // Title & product fields are always safe; page body content replacement is hard-blocked on protected functional pages
    // (preserving any existing historical meta untouched without deleting it).
    $keys = $is_protected
        ? array('_cindy_ml_es_title', '_cindy_ml_zh_title')
        : array(
            '_cindy_ml_es_name', '_cindy_ml_es_title', '_cindy_ml_es_short', '_cindy_ml_es_desc', '_cindy_ml_es_content',
            '_cindy_ml_zh_name', '_cindy_ml_zh_title', '_cindy_ml_zh_short', '_cindy_ml_zh_desc', '_cindy_ml_zh_content',
        );

    $did_write_translation = false;
    foreach ($keys as $k) {
        if (isset($_POST[$k])) {
            $val = wp_kses_post(wp_unslash($_POST[$k]));
            if (trim($val) === '') {
                delete_post_meta($post_id, $k);
            } else {
                update_post_meta($post_id, $k, $val);
            }
            $did_write_translation = true;
        }
    }
    if ($did_write_translation) {
        update_post_meta($post_id, '_cindy_ml_modified_gmt', gmdate('Y-m-d H:i:s'));
    }

    if ($is_protected) {
        return;
    }

    if (isset($_POST['_cindy_ml_translation_mode'])) {
        $mode = sanitize_key(wp_unslash($_POST['_cindy_ml_translation_mode']));
        if ($mode === 'field-translation' || $mode === 'block-dictionary' || $mode === 'block-independent') {
            update_post_meta($post_id, '_cindy_ml_translation_mode', $mode);
        } else {
            delete_post_meta($post_id, '_cindy_ml_translation_mode');
        }
    }

    if (function_exists('cindynow_ml_save_block_independent_meta')) {
        cindynow_ml_save_block_independent_meta($post_id);
    }
});

// ============================================================
// ADMIN SETTINGS PAGE: Isolated Save Boundaries & Safe JSON Dictionary
// ============================================================
add_action('admin_menu', function () {
    add_options_page(
        '多语言翻译设置',
        '多语言翻译',
        'manage_options',
        'cindynow-multilang-settings',
        'cindynow_ml_render_settings_page'
    );
});

add_action('admin_post_cindynow_ml_export_dictionary', function () {
    if (!current_user_can('manage_options')) {
        wp_die('Insufficient permissions.');
    }
    check_admin_referer('cindynow_ml_export_dict');

    $envelope = cindynow_ml_get_dictionary_export_envelope();
    $filename = sprintf('cozy-dictionary-rev-%d.json', (int) $envelope['revision']);

    nocache_headers();
    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo wp_json_encode($envelope, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    exit;
});

function cindynow_ml_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $notice_msg  = '';
    $notice_type = 'success';

    // Detect PHP post_max_size truncation where POST Content-Length > 0 yet $_POST and $_FILES are emptied.
    $req_method     = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
    $content_length = isset($_SERVER['CONTENT_LENGTH']) ? (int) $_SERVER['CONTENT_LENGTH'] : 0;
    if ($req_method === 'POST' && $content_length > 0 && empty($_POST) && empty($_FILES)) {
        $notice_type = 'error';
        $notice_msg  = sprintf(
            '提交请求体积（%d 字节）超出服务器 post_max_size 限制被 PHP 截断为空，已中止写入，现有词典与设置均未被覆盖。',
            $content_length
        );
    } elseif ($req_method === 'POST' && isset($_POST['cindynow_ml_section'])) {
        $section = sanitize_key(wp_unslash($_POST['cindynow_ml_section']));

        // Boundary 1: URL Routing Mode ONLY (never touches dictionary or attribute labels).
        if ($section === 'url_mode') {
            if (check_admin_referer('cindynow_ml_save_url_mode', 'cindynow_ml_nonce_url_mode')) {
                $url_mode = isset($_POST['cindynow_ml_url_mode']) ? sanitize_key(wp_unslash($_POST['cindynow_ml_url_mode'])) : '';
                if ($url_mode === 'prefix' || $url_mode === 'cookie') {
                    $prev_mode = function_exists('cindynow_ml_get_url_mode') ? cindynow_ml_get_url_mode() : 'prefix';
                    update_option(CINDYNOW_ML_URL_MODE_OPTION, $url_mode);
                    if ($prev_mode !== $url_mode) {
                        do_action('cozy_ml_url_mode_changed', $url_mode, $prev_mode);
                    }
                    $notice_msg = sprintf('URL 路由模式已保存为「%s」（自定义词典与商品属性翻译未受影响）。', $url_mode);
                } else {
                    $notice_type = 'error';
                    $notice_msg  = '无效的 URL 路由模式值。';
                }
            }

        // Boundary 2: Global Product Attribute Labels ONLY (never touches dictionary or URL mode).
        } elseif ($section === 'attribute_labels') {
            if (check_admin_referer('cindynow_ml_save_attr_labels', 'cindynow_ml_nonce_attr_labels')) {
                if (function_exists('cindynow_ml_save_attribute_labels_from_post')) {
                    cindynow_ml_save_attribute_labels_from_post();
                }
                $notice_msg = '商品全局属性名称翻译已保存（URL 路由模式与自定义词典未受影响）。';
            }

        // Boundary 3: Full JSON Custom Phrase Dictionary ONLY (never touches URL mode or attribute labels).
        } elseif ($section === 'custom_phrases') {
            if (check_admin_referer('cindynow_ml_save_dict', 'cindynow_ml_nonce_dict_save')) {
                $raw_json = isset($_POST['cindynow_ml_dictionary_json']) ? (string) wp_unslash($_POST['cindynow_ml_dictionary_json']) : '';
                $res      = cindynow_ml_save_custom_dictionary_payload($raw_json);
                if (is_wp_error($res)) {
                    $notice_type = 'error';
                    $notice_msg  = $res->get_error_message();
                } else {
                    $notice_msg = sprintf(
                        '自定义短语词典已安全保存：共 %d 条记录，当前修订版本 v%d（旧版本已自动写入可恢复快照）。',
                        (int) $res['count'],
                        (int) $res['revision']
                    );
                }
            }

        // Boundary 4: JSON Backup Import (merge or overwrite, strictly revision-guarded).
        } elseif ($section === 'import_dictionary') {
            if (check_admin_referer('cindynow_ml_import_dict', 'cindynow_ml_nonce_dict_import')) {
                $import_mode   = isset($_POST['cindynow_ml_import_mode']) ? sanitize_key(wp_unslash($_POST['cindynow_ml_import_mode'])) : 'merge';
                $expected_rev  = isset($_POST['cindynow_ml_import_revision']) ? (int) wp_unslash($_POST['cindynow_ml_import_revision']) : -1;
                $confirm_empty = !empty($_POST['cindynow_ml_import_confirm_empty']);
                $raw_json      = isset($_POST['cindynow_ml_import_json']) ? (string) wp_unslash($_POST['cindynow_ml_import_json']) : '';

                if ($raw_json === '' && !empty($_FILES['cindynow_ml_import_file']['tmp_name'])) {
                    $fsize = isset($_FILES['cindynow_ml_import_file']['size']) ? (int) $_FILES['cindynow_ml_import_file']['size'] : 0;
                    if ($fsize > CINDYNOW_ML_DICT_MAX_IMPORT_BYTES) {
                        $notice_type = 'error';
                        $notice_msg  = sprintf('导入文件大小超出上限（最大 %d KB）。', (int) round(CINDYNOW_ML_DICT_MAX_IMPORT_BYTES / 1024));
                    } else {
                        $raw_json = (string) file_get_contents($_FILES['cindynow_ml_import_file']['tmp_name']);
                    }
                }

                if ($notice_type !== 'error') {
                    $res = cindynow_ml_import_dictionary_json($raw_json, $import_mode, $expected_rev, $confirm_empty);
                    if (is_wp_error($res)) {
                        $notice_type = 'error';
                        $notice_msg  = $res->get_error_message();
                    } else {
                        $notice_msg = sprintf(
                            '词典 JSON 导入成功（模式：%s）：当前共 %d 条，已生成新修订版本 v%d。',
                            $import_mode === 'overwrite' ? '覆盖' : '合并',
                            (int) $res['count'],
                            (int) $res['revision']
                        );
                    }
                }
            }

        // Boundary 5: Restore Last Valid Snapshot (strictly against current DB revision, monotonic new revision).
        } elseif ($section === 'restore_snapshot') {
            if (check_admin_referer('cindynow_ml_restore_snap', 'cindynow_ml_nonce_dict_restore')) {
                $expected_rev = isset($_POST['cindynow_ml_restore_revision']) ? (int) wp_unslash($_POST['cindynow_ml_restore_revision']) : -1;
                $res          = cindynow_ml_restore_dictionary_snapshot($expected_rev);
                if (is_wp_error($res)) {
                    $notice_type = 'error';
                    $notice_msg  = $res->get_error_message();
                } else {
                    $notice_msg = sprintf(
                        '已从历史快照恢复词典（共 %d 条），并生成新修订版本 v%d（版本号严格递增）。',
                        (int) $res['count'],
                        (int) $res['revision']
                    );
                }
            }
        }
    }

    $current_url_mode = function_exists('cindynow_ml_get_url_mode') ? cindynow_ml_get_url_mode() : 'prefix';
    $envelope         = cindynow_ml_get_dictionary_export_envelope();
    $integrity        = cindynow_ml_check_dictionary_integrity();
    $snapshot         = cindynow_ml_get_option_fresh(CINDYNOW_ML_DICT_SNAPSHOT_OPTION, null);
    $export_url       = wp_nonce_url(admin_url('admin-post.php?action=cindynow_ml_export_dictionary'), 'cindynow_ml_export_dict');
    ?>
    <div class="wrap">
        <h1>多语言翻译设置（英文 / 西班牙语 / 简体中文）</h1>
        <?php if ($notice_msg !== '') : ?>
            <div class="notice notice-<?php echo esc_attr($notice_type); ?> is-dismissible"><p><?php echo esc_html($notice_msg); ?></p></div>
        <?php endif; ?>

        <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:16px 0;max-width:1020px;">
            <h3 style="margin-top:0;">独立保存边界说明</h3>
            <p style="margin:0;color:#50575e;">以下三个配置区块采用完全独立的表单与保存边界：保存「URL 路由模式」、「商品属性名称翻译」或「自定义短语词典」中的任意一项，均不会误修改或清空其他两项设置。</p>
        </div>

        <!-- Section 1: URL Routing Mode (Independent Form) -->
        <form method="post" style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:16px 0;max-width:1020px;">
            <?php wp_nonce_field('cindynow_ml_save_url_mode', 'cindynow_ml_nonce_url_mode'); ?>
            <input type="hidden" name="cindynow_ml_section" value="url_mode" />
            <h2 style="margin-top:0;">1. URL 路由与多语言 SEO 模式</h2>
            <table class="form-table" role="presentation" style="margin-bottom:8px;">
                <tr>
                    <th scope="row"><label for="cindynow_ml_url_mode">前台 URL 模式</label></th>
                    <td>
                        <select name="cindynow_ml_url_mode" id="cindynow_ml_url_mode">
                            <option value="prefix" <?php selected($current_url_mode, 'prefix'); ?>>多语言路径前缀模式（/en/、/es/、/zh/ + hreflang + Canonical + Sitemap，推荐）</option>
                            <option value="cookie" <?php selected($current_url_mode, 'cookie'); ?>>经典 Cookie 模式（无路径前缀，共用规范 URL，不生成虚假三语索引）</option>
                        </select>
                        <p class="description">
                            多语言 XML Sitemap 索引地址：<a href="<?php echo esc_url(home_url('/cozy-sitemap.xml')); ?>" target="_blank" rel="noopener"><?php echo esc_html(home_url('/cozy-sitemap.xml')); ?></a>
                        </p>
                    </td>
                </tr>
            </table>
            <p style="margin:0;"><button type="submit" class="button button-primary">仅保存 URL 路由模式</button></p>
        </form>

        <!-- Section 2: Global Product Attribute Labels (Independent Form) -->
        <?php if (function_exists('cindynow_ml_render_attribute_labels_table')) : ?>
            <form method="post" style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:16px 0;max-width:1020px;">
                <?php wp_nonce_field('cindynow_ml_save_attr_labels', 'cindynow_ml_nonce_attr_labels'); ?>
                <input type="hidden" name="cindynow_ml_section" value="attribute_labels" />
                <?php cindynow_ml_render_attribute_labels_table(); ?>
                <p style="margin:8px 0 0;"><button type="submit" class="button button-primary">仅保存商品属性名称翻译</button></p>
            </form>
        <?php endif; ?>

        <!-- Section 3: Safe Full-JSON Custom Phrase Dictionary (Independent Form) -->
        <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:16px 0;max-width:1020px;">
            <h2 style="margin-top:0;">3. 自定义短语词典（全量 JSON 提交 + 修订版本并发保护）</h2>
            <p class="description">
                当前修订版本：<strong>v<?php echo (int) $envelope['revision']; ?></strong> &nbsp;|&nbsp;
                总条数：<strong id="cindy-dict-total-count"><?php echo (int) $envelope['expected_count']; ?></strong> &nbsp;|&nbsp;
                完整性状态：<strong><?php echo esc_html($integrity['consistent'] ? '正常（SHA-256 一致）' : '待对账（' . $integrity['status'] . '）'); ?></strong>
                &nbsp;|&nbsp;
                <a class="button button-small" href="<?php echo esc_url($export_url); ?>">导出 JSON 备份</a>
            </p>

            <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:12px 0;">
                <input type="search" id="cindy-dict-search" class="regular-text" placeholder="搜索英文、西语或中文短语..." />
                <button type="button" class="button" id="cindy-dict-add-row">+ 新增一条短语</button>
                <span id="cindy-dict-page-info" style="margin-left:auto;color:#50575e;"></span>
                <button type="button" class="button" id="cindy-dict-prev">上一页</button>
                <button type="button" class="button" id="cindy-dict-next">下一页</button>
            </div>

            <table class="widefat striped" id="cindy-ml-phrase-table" style="margin-bottom:14px;">
                <thead>
                    <tr>
                        <th style="width:32%;">英文原文（需与前台文字一致，唯一键）</th>
                        <th style="width:30%;">西班牙语（Español）</th>
                        <th style="width:30%;">简体中文</th>
                        <th style="width:8%;">操作</th>
                    </tr>
                </thead>
                <tbody id="cindy-dict-tbody"></tbody>
            </table>

            <form method="post" id="cindy-dict-save-form">
                <?php wp_nonce_field('cindynow_ml_save_dict', 'cindynow_ml_nonce_dict_save'); ?>
                <input type="hidden" name="cindynow_ml_section" value="custom_phrases" />
                <input type="hidden" name="cindynow_ml_dictionary_json" id="cindy-dict-json-input" value="" />
                <label id="cindy-dict-empty-confirm-wrap" style="display:none;margin-right:12px;color:#8a1f11;font-weight:600;">
                    <input type="checkbox" id="cindy-dict-confirm-empty" value="1" />
                    确认清空全部自定义词典（二次确认）
                </label>
                <button type="submit" class="button button-primary">保存全量自定义词典（v<?php echo (int) $envelope['revision']; ?>）</button>
            </form>

            <hr style="margin:20px 0;" />

            <!-- Import JSON with Preview -->
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                <form method="post" enctype="multipart/form-data" id="cindy-dict-import-form" style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;padding:12px;">
                    <?php wp_nonce_field('cindynow_ml_import_dict', 'cindynow_ml_nonce_dict_import'); ?>
                    <input type="hidden" name="cindynow_ml_section" value="import_dictionary" />
                    <input type="hidden" name="cindynow_ml_import_revision" value="<?php echo (int) $envelope['revision']; ?>" />
                    <input type="hidden" name="cindynow_ml_import_json" id="cindy-dict-import-json" value="" />
                    <h3 style="margin-top:0;">导入 JSON 词典备份（导入前预览）</h3>
                    <p style="margin:6px 0;">
                        <input type="file" name="cindynow_ml_import_file" id="cindy-dict-import-file" accept=".json,application/json" />
                    </p>
                    <p style="margin:6px 0;">
                        <label style="margin-right:12px;"><input type="radio" name="cindynow_ml_import_mode" value="merge" checked /> 合并（按英文键更新/追加）</label>
                        <label><input type="radio" name="cindynow_ml_import_mode" value="overwrite" /> 覆盖全部词典</label>
                    </p>
                    <div id="cindy-dict-import-preview" style="display:none;background:#fff;border:1px solid #c3c4c7;padding:8px 10px;margin:8px 0;font-size:12px;"></div>
                    <p style="margin:8px 0 0;">
                        <button type="submit" class="button" id="cindy-dict-import-submit">执行导入（基于当前 v<?php echo (int) $envelope['revision']; ?>）</button>
                    </p>
                </form>

                <!-- Snapshot Restore -->
                <form method="post" style="background:#f6f7f7;border:1px solid #dcdcde;border-radius:6px;padding:12px;">
                    <?php wp_nonce_field('cindynow_ml_restore_snap', 'cindynow_ml_nonce_dict_restore'); ?>
                    <input type="hidden" name="cindynow_ml_section" value="restore_snapshot" />
                    <input type="hidden" name="cindynow_ml_restore_revision" value="<?php echo (int) $envelope['revision']; ?>" />
                    <h3 style="margin-top:0;">最近有效快照恢复</h3>
                    <?php if (is_array($snapshot) && isset($snapshot['phrases']) && is_array($snapshot['phrases'])) : ?>
                        <p style="margin:6px 0;color:#50575e;">
                            可用快照：来源版本 <strong>v<?php echo (int) ($snapshot['revision'] ?? 0); ?></strong>，
                            包含 <strong><?php echo count($snapshot['phrases']); ?></strong> 条记录，
                            保存于 <code><?php echo esc_html((string) ($snapshot['saved_at'] ?? '')); ?></code>。
                        </p>
                        <p class="description">恢复将基于当前数据库版本 v<?php echo (int) $envelope['revision']; ?> 执行并发校验并生成新版本 v<?php echo (int) $envelope['revision'] + 1; ?>（不回退版本号）。</p>
                        <p style="margin:8px 0 0;">
                            <button type="submit" class="button" onclick="return confirm('确认恢复最近一次有效词典快照？');">恢复快照并生成新版本</button>
                        </p>
                    <?php else : ?>
                        <p style="margin:6px 0;color:#50575e;">尚无历史快照（完成首次保存后自动生成）。</p>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <?php
        if (function_exists('cindynow_ml_detect_block_page_anomalies')) :
            $anomalies = cindynow_ml_detect_block_page_anomalies();
        ?>
            <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:20px 0;max-width:1020px;">
                <h2 style="margin-top:0;">独立区块译页关联健康度只读检测</h2>
                <p class="description">本检测为只读诊断，未经管理员逐页确认绝不批量修改历史数据。</p>
                <?php if (empty($anomalies)) : ?>
                    <p style="color:#00a32a;font-weight:600;">未发现历史异常关联或待审核受限译页。</p>
                <?php else : ?>
                    <ul style="list-style:disc;margin-left:20px;color:#8a1f11;">
                        <?php foreach ($anomalies as $item) : ?>
                            <li>
                                <code><?php echo esc_html((string) $item['code']); ?></code> —
                                <?php echo esc_html((string) $item['detail']); ?>
                                <?php $elink = get_edit_post_link((int) $item['post_id']); ?>
                                <?php if ($elink) : ?>
                                    <a href="<?php echo esc_url($elink); ?>" target="_blank" rel="noopener">查看页面 #<?php echo (int) $item['post_id']; ?></a>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <script>
    (function () {
        var initialEnvelope = <?php echo wp_json_encode($envelope); ?>;
        var maxImportBytes  = <?php echo (int) CINDYNOW_ML_DICT_MAX_IMPORT_BYTES; ?>;
        var state = {
            revision: Number(initialEnvelope.revision || 0),
            phrases: Array.isArray(initialEnvelope.phrases) ? initialEnvelope.phrases.map(function (r) {
                return { en: String(r.en || ''), es: String(r.es || ''), zh: String(r.zh || '') };
            }) : [],
            query: '',
            page: 1,
            perPage: 25
        };

        var tbody     = document.getElementById('cindy-dict-tbody');
        var searchInp = document.getElementById('cindy-dict-search');
        var addBtn    = document.getElementById('cindy-dict-add-row');
        var prevBtn   = document.getElementById('cindy-dict-prev');
        var nextBtn   = document.getElementById('cindy-dict-next');
        var pageInfo  = document.getElementById('cindy-dict-page-info');
        var totalEl   = document.getElementById('cindy-dict-total-count');
        var saveForm  = document.getElementById('cindy-dict-save-form');
        var jsonInp   = document.getElementById('cindy-dict-json-input');
        var emptyWrap = document.getElementById('cindy-dict-empty-confirm-wrap');
        var emptyChk  = document.getElementById('cindy-dict-confirm-empty');

        function getFilteredIndices() {
            var q = state.query.trim().toLowerCase();
            var out = [];
            for (var i = 0; i < state.phrases.length; i++) {
                var r = state.phrases[i];
                if (!q || r.en.toLowerCase().indexOf(q) !== -1 || r.es.toLowerCase().indexOf(q) !== -1 || r.zh.toLowerCase().indexOf(q) !== -1) {
                    out.push(i);
                }
            }
            return out;
        }

        function render() {
            var indices = getFilteredIndices();
            var totalPages = Math.max(1, Math.ceil(indices.length / state.perPage));
            if (state.page > totalPages) state.page = totalPages;
            var start = (state.page - 1) * state.perPage;
            var slice = indices.slice(start, start + state.perPage);

            tbody.innerHTML = '';
            if (slice.length === 0) {
                var emptyTr = document.createElement('tr');
                emptyTr.innerHTML = '<td colspan="4" style="text-align:center;color:#646970;">暂无匹配短语（点击“+ 新增一条短语”添加）</td>';
                tbody.appendChild(emptyTr);
            } else {
                slice.forEach(function (idx) {
                    var row = state.phrases[idx];
                    var tr = document.createElement('tr');
                    tr.setAttribute('data-index', String(idx));
                    ['en', 'es', 'zh'].forEach(function (field) {
                        var td = document.createElement('td');
                        var inp = document.createElement('input');
                        inp.type = 'text';
                        inp.className = 'regular-text';
                        inp.style.width = '100%';
                        inp.value = row[field];
                        inp.setAttribute('data-field', field);
                        inp.addEventListener('input', function () {
                            state.phrases[idx][field] = inp.value;
                        });
                        td.appendChild(inp);
                        tr.appendChild(td);
                    });
                    var actTd = document.createElement('td');
                    var delBtn = document.createElement('button');
                    delBtn.type = 'button';
                    delBtn.className = 'button';
                    delBtn.textContent = '删除';
                    delBtn.addEventListener('click', function () {
                        state.phrases.splice(idx, 1);
                        render();
                    });
                    actTd.appendChild(delBtn);
                    tr.appendChild(actTd);
                    tbody.appendChild(tr);
                });
            }

            totalEl.textContent = String(state.phrases.length);
            pageInfo.textContent = '第 ' + state.page + ' / ' + totalPages + ' 页（筛选 ' + indices.length + ' / 总计 ' + state.phrases.length + ' 条）';
            prevBtn.disabled = state.page <= 1;
            nextBtn.disabled = state.page >= totalPages;
            emptyWrap.style.display = (Number(initialEnvelope.expected_count || 0) > 0 && state.phrases.length === 0) ? 'inline-block' : 'none';
        }

        searchInp.addEventListener('input', function () {
            state.query = searchInp.value;
            state.page = 1;
            render();
        });
        addBtn.addEventListener('click', function () {
            state.phrases.unshift({ en: '', es: '', zh: '' });
            state.query = '';
            searchInp.value = '';
            state.page = 1;
            render();
        });
        prevBtn.addEventListener('click', function () { if (state.page > 1) { state.page--; render(); } });
        nextBtn.addEventListener('click', function () { state.page++; render(); });

        saveForm.addEventListener('submit', function (e) {
            // Always submit the COMPLETE phrases array regardless of active search/pagination filter.
            var payload = {
                schema_version: 1,
                revision: state.revision,
                expected_count: state.phrases.length,
                confirm_empty: !!(emptyChk && emptyChk.checked),
                phrases: state.phrases
            };
            jsonInp.value = JSON.stringify(payload);
            if (Number(initialEnvelope.expected_count || 0) > 0 && state.phrases.length === 0 && !payload.confirm_empty) {
                e.preventDefault();
                window.alert('请先勾选“确认清空全部自定义词典（二次确认）”再提交。');
            }
        });

        // Import JSON Preview
        var importFile = document.getElementById('cindy-dict-import-file');
        var importJson = document.getElementById('cindy-dict-import-json');
        var previewBox = document.getElementById('cindy-dict-import-preview');
        if (importFile && previewBox) {
            importFile.addEventListener('change', function () {
                var file = importFile.files && importFile.files[0];
                previewBox.style.display = 'none';
                importJson.value = '';
                if (!file) return;
                if (file.size > maxImportBytes) {
                    previewBox.style.display = 'block';
                    previewBox.style.color = '#8a1f11';
                    previewBox.textContent = '文件大小超过上限（' + Math.round(maxImportBytes / 1024) + ' KB），无法导入。';
                    return;
                }
                var reader = new FileReader();
                reader.onload = function () {
                    try {
                        var obj = JSON.parse(String(reader.result || ''));
                        if (!obj || Number(obj.schema_version) !== 1 || !Array.isArray(obj.phrases)) {
                            throw new Error('JSON 缺少合法 schema_version=1 或 phrases 数组');
                        }
                        var existingMap = {};
                        state.phrases.forEach(function (r) { existingMap[r.en.trim()] = true; });
                        var added = 0, updated = 0;
                        obj.phrases.forEach(function (r) {
                            var k = String((r && r.en) || '').trim();
                            if (!k) return;
                            if (existingMap[k]) updated++; else added++;
                        });
                        importJson.value = String(reader.result || '');
                        previewBox.style.display = 'block';
                        previewBox.style.color = '#1d2327';
                        previewBox.textContent = '预览校验通过：Schema v' + obj.schema_version + '，共 ' + obj.phrases.length + ' 条（合并模式预计新增 ' + added + ' 条、更新 ' + updated + ' 条）。';
                    } catch (err) {
                        previewBox.style.display = 'block';
                        previewBox.style.color = '#8a1f11';
                        previewBox.textContent = '预览失败：' + err.message;
                    }
                };
                reader.readAsText(file, 'UTF-8');
            });
        }

        render();
    })();
    </script>
    <?php
}
