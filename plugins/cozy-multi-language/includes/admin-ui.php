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

    foreach ($keys as $k) {
        if (isset($_POST[$k])) {
            $val = wp_kses_post(wp_unslash($_POST[$k]));
            if (trim($val) === '') {
                delete_post_meta($post_id, $k);
            } else {
                update_post_meta($post_id, $k, $val);
            }
        }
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
// ADMIN SETTINGS PAGE: Custom Phrase Dictionary (Works on Any Theme)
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

function cindynow_ml_render_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }

    $saved = false;
    if (isset($_POST['cindynow_ml_settings_nonce']) && wp_verify_nonce(wp_unslash($_POST['cindynow_ml_settings_nonce']), 'cindynow_ml_save_settings')) {
        $ens  = isset($_POST['phrase_en']) && is_array($_POST['phrase_en']) ? wp_unslash($_POST['phrase_en']) : array();
        $ess  = isset($_POST['phrase_es']) && is_array($_POST['phrase_es']) ? wp_unslash($_POST['phrase_es']) : array();
        $zhs  = isset($_POST['phrase_zh']) && is_array($_POST['phrase_zh']) ? wp_unslash($_POST['phrase_zh']) : array();
        $rows = array();

        $count = count($ens);
        for ($i = 0; $i < $count; $i++) {
            $en = isset($ens[$i]) ? sanitize_text_field($ens[$i]) : '';
            $es = isset($ess[$i]) ? sanitize_text_field($ess[$i]) : '';
            $zh = isset($zhs[$i]) ? sanitize_text_field($zhs[$i]) : '';
            if (trim($en) !== '' && (trim($es) !== '' || trim($zh) !== '')) {
                $rows[] = array(
                    'en' => $en,
                    'es' => $es,
                    'zh' => $zh,
                );
            }
        }

        update_option(CINDYNOW_ML_CUSTOM_OPTION, $rows);

        if (isset($_POST['cindynow_ml_url_mode'])) {
            $url_mode = sanitize_key(wp_unslash($_POST['cindynow_ml_url_mode']));
            if ($url_mode === 'prefix' || $url_mode === 'cookie') {
                update_option(CINDYNOW_ML_URL_MODE_OPTION, $url_mode);
            }
        }
        if (function_exists('cindynow_ml_save_attribute_labels_from_post')) {
            cindynow_ml_save_attribute_labels_from_post();
        }
        $saved = true;
    }

    $current_url_mode = function_exists('cindynow_ml_get_url_mode') ? cindynow_ml_get_url_mode() : 'prefix';
    $phrases = get_option(CINDYNOW_ML_CUSTOM_OPTION, array());
    if (!is_array($phrases) || empty($phrases)) {
        $phrases = array(
            array('en' => '', 'es' => '', 'zh' => ''),
        );
    }
    ?>
    <div class="wrap">
        <h1>多语言翻译设置（英文 / 西班牙语 / 简体中文）</h1>
        <?php if ($saved) : ?>
            <div class="notice notice-success is-dismissible"><p>自定义短语翻译已保存，前台切换语言即可立即生效！</p></div>
        <?php endif; ?>

        <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:16px 0;max-width:960px;">
            <h3 style="margin-top:0;">快速使用说明</h3>
            <ul style="list-style:disc;margin-left:20px;line-height:1.8;">
                <li><strong>语言切换按钮位置</strong>：插件会自动在 WooCommerce 迷你购物车旁显示地球仪切换按钮；若当前主题没有迷你购物车，会自动在页面右下角显示悬浮地球仪。也可以用短代码 <code>[cindynow_lang_switcher]</code> 插入到任意位置。</li>
                <li><strong>商品 / 页面 / 文章翻译</strong>：直接编辑任意商品、页面或文章，滚动到编辑器下方的“<strong>多语言翻译（西班牙语 / 简体中文）</strong>”输入框填写即可。</li>
                <li><strong>自定义短语翻译（下方表格）</strong>：适合翻译你自己在顶部公告栏、页脚、导航或任意第三方主题里修改过的短语，优先级高于内置词典。</li>
            </ul>
        </div>

        <form method="post" style="max-width:960px;">
            <?php wp_nonce_field('cindynow_ml_save_settings', 'cindynow_ml_settings_nonce'); ?>

            <h2>URL 路由与多语言 SEO 模式</h2>
            <table class="form-table" role="presentation" style="margin-bottom:20px;">
                <tr>
                    <th scope="row"><label for="cindynow_ml_url_mode">前台 URL 模式</label></th>
                    <td>
                        <select name="cindynow_ml_url_mode" id="cindynow_ml_url_mode">
                            <option value="prefix" <?php selected($current_url_mode, 'prefix'); ?>>多语言路径前缀模式（/en/、/es/、/zh/ + hreflang + Canonical + Sitemap，推荐）</option>
                            <option value="cookie" <?php selected($current_url_mode, 'cookie'); ?>>经典 Cookie 模式（无路径前缀，仅通过 Cookie 记忆语言）</option>
                        </select>
                        <p class="description">
                            多语言 XML Sitemap 索引地址：<a href="<?php echo esc_url(home_url('/cozy-sitemap.xml')); ?>" target="_blank" rel="noopener"><?php echo esc_html(home_url('/cozy-sitemap.xml')); ?></a>（三语始终共用同一 WooCommerce 商品 ID、SKU、库存与订单体系）。
                        </p>
                    </td>
                </tr>
            </table>

            <?php
            if (function_exists('cindynow_ml_render_attribute_labels_table')) {
                cindynow_ml_render_attribute_labels_table();
            }
            ?>

            <h2>自定义短语对照表</h2>
            <table class="widefat striped" id="cindy-ml-phrase-table" style="margin-bottom:14px;">
                <thead>
                    <tr>
                        <th style="width:32%;">英文原文（需与前台文字一致）</th>
                        <th style="width:30%;">西班牙语（Español）</th>
                        <th style="width:30%;">简体中文</th>
                        <th style="width:8%;">操作</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($phrases as $row) : ?>
                        <tr>
                            <td><input type="text" name="phrase_en[]" value="<?php echo esc_attr(isset($row['en']) ? $row['en'] : ''); ?>" class="regular-text" style="width:100%;" placeholder="例如：New Season Collection" /></td>
                            <td><input type="text" name="phrase_es[]" value="<?php echo esc_attr(isset($row['es']) ? $row['es'] : ''); ?>" class="regular-text" style="width:100%;" placeholder="Colección de Nueva Temporada" /></td>
                            <td><input type="text" name="phrase_zh[]" value="<?php echo esc_attr(isset($row['zh']) ? $row['zh'] : ''); ?>" class="regular-text" style="width:100%;" placeholder="当季新品系列" /></td>
                            <td><button type="button" class="button cindy-ml-remove-row">删除</button></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

            <p>
                <button type="button" class="button" id="cindy-ml-add-row">+ 添加一条短语</button>
                &nbsp;
                <button type="submit" class="button button-primary">保存全部翻译</button>
            </p>
        </form>

        <?php
        if (function_exists('cindynow_ml_detect_block_page_anomalies')) :
            $anomalies = cindynow_ml_detect_block_page_anomalies();
        ?>
            <div style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 20px;margin:20px 0;max-width:960px;">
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
        var tbody = document.querySelector('#cindy-ml-phrase-table tbody');
        var addBtn = document.getElementById('cindy-ml-add-row');
        if (!tbody || !addBtn) return;

        addBtn.addEventListener('click', function () {
            var tr = document.createElement('tr');
            tr.innerHTML =
                '<td><input type="text" name="phrase_en[]" value="" class="regular-text" style="width:100%;" placeholder="英文原文" /></td>' +
                '<td><input type="text" name="phrase_es[]" value="" class="regular-text" style="width:100%;" placeholder="西班牙语" /></td>' +
                '<td><input type="text" name="phrase_zh[]" value="" class="regular-text" style="width:100%;" placeholder="简体中文" /></td>' +
                '<td><button type="button" class="button cindy-ml-remove-row">删除</button></td>';
            tbody.appendChild(tr);
        });

        tbody.addEventListener('click', function (e) {
            if (e.target.classList.contains('cindy-ml-remove-row')) {
                var rows = tbody.querySelectorAll('tr');
                if (rows.length > 1) {
                    e.target.closest('tr').remove();
                } else {
                    rows[0].querySelectorAll('input').forEach(function (inp) { inp.value = ''; });
                }
            }
        });
    })();
    </script>
    <?php
}
