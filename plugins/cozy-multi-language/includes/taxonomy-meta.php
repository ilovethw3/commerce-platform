<?php
/**
 * Cozy Multi-Language — Phase 2 Visual Category & Attribute Translation Module (P2-03)
 *
 * Adds visual Spanish (ES) and Simplified Chinese (ZH) translation fields to:
 *   - WooCommerce Product Categories (`product_cat`) & Tags (`product_tag`)
 *   - All registered WooCommerce Global Attribute Taxonomies (`pa_*`)
 *   - Global Attribute Labels table in Settings -> 多语言翻译 (`cindynow_ml_attribute_labels`)
 *
 * Lookup priority (highest wins):
 *   1. Visual term meta (`_cindy_ml_{lang}_name` / `_cindy_ml_{lang}_desc`) or saved attribute label
 *   2. Built-in dictionary (`includes/translations.php`)
 *   3. Admin custom phrases / theme registered phrases (`cindynow_ml_get_string_map`)
 *   4. Original English term / label fallback
 *
 * @package CozyMultiLanguage
 * @since   3.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!defined('CINDYNOW_ML_ATTR_LABELS_OPTION')) {
    define('CINDYNOW_ML_ATTR_LABELS_OPTION', 'cindynow_ml_attribute_labels');
}

/**
 * Return all WooCommerce taxonomies that support visual ES/ZH term translation fields.
 *
 * @return string[]
 */
function cindynow_ml_get_translatable_taxonomies() {
    $taxonomies = array();

    foreach (array('product_cat', 'product_tag') as $core_tax) {
        if (taxonomy_exists($core_tax)) {
            $taxonomies[] = $core_tax;
        }
    }

    if (function_exists('wc_get_attribute_taxonomy_names')) {
        foreach ((array) wc_get_attribute_taxonomy_names() as $attr_tax) {
            if (is_string($attr_tax) && strpos($attr_tax, 'pa_') === 0 && taxonomy_exists($attr_tax)) {
                $taxonomies[] = $attr_tax;
            }
        }
    }

    /**
     * Filter the list of taxonomies exposing visual Cozy Multi-Language fields.
     *
     * @param string[] $taxonomies Taxonomy slugs.
     */
    return array_values(array_unique((array) apply_filters('cozy_ml_translatable_taxonomies', $taxonomies)));
}

/**
 * Lookup visual term_meta translation for a term field ('name' or 'desc').
 */
function cindynow_ml_get_term_meta_translation($term_id, $field, $lang = null) {
    $term_id = (int) $term_id;
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($term_id <= 0 || $lang === 'en') {
        return '';
    }
    $val = get_term_meta($term_id, "_cindy_ml_{$lang}_{$field}", true);
    return (is_string($val) && trim($val) !== '') ? $val : '';
}

/**
 * Lookup visual attribute taxonomy label translation (e.g. pa_size -> Tamaño / 尺寸).
 */
function cindynow_ml_get_saved_attribute_label($attr_name, $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($lang === 'en' || !is_string($attr_name) || trim($attr_name) === '') {
        return '';
    }

    $saved = get_option(CINDYNOW_ML_ATTR_LABELS_OPTION, array());
    if (!is_array($saved) || empty($saved)) {
        return '';
    }

    $slug = sanitize_title($attr_name);
    $candidates = array($attr_name, $slug);
    if (strpos($slug, 'pa_') !== 0) {
        $candidates[] = 'pa_' . $slug;
    } else {
        $candidates[] = substr($slug, 3);
    }

    foreach ($candidates as $key) {
        if (!empty($saved[$key][$lang]) && is_string($saved[$key][$lang]) && trim($saved[$key][$lang]) !== '') {
            return trim($saved[$key][$lang]);
        }
    }

    return '';
}

/**
 * Render visual ES/ZH fields on the "Add New Term" admin form.
 */
function cindynow_ml_render_term_add_fields($taxonomy) {
    $show_desc = ($taxonomy === 'product_cat' || $taxonomy === 'product_tag');
    wp_nonce_field('cindynow_ml_save_term_meta', 'cindynow_ml_term_nonce');
    ?>
    <div class="form-field cindy-ml-term-fields" style="background:#f9f9f9;border:1px solid #dcdcde;border-radius:6px;padding:12px;margin:12px 0;">
        <h3 style="margin:0 0 8px;font-size:13px;">多语言翻译（西班牙语 / 简体中文）</h3>
        <p style="margin:0 0 10px;color:#646970;">留空则自动回退到词典或默认英文；填写后优先使用此处保存的译文。</p>

        <p style="margin:0 0 8px;">
            <label for="_cindy_ml_es_name"><strong>西班牙语名称（Español）</strong></label>
            <input type="text" name="_cindy_ml_es_name" id="_cindy_ml_es_name" value="" />
        </p>
        <?php if ($show_desc) : ?>
        <p style="margin:0 0 10px;">
            <label for="_cindy_ml_es_desc"><strong>西班牙语描述</strong></label>
            <textarea name="_cindy_ml_es_desc" id="_cindy_ml_es_desc" rows="2"></textarea>
        </p>
        <?php endif; ?>

        <p style="margin:0 0 8px;">
            <label for="_cindy_ml_zh_name"><strong>简体中文名称（中文）</strong></label>
            <input type="text" name="_cindy_ml_zh_name" id="_cindy_ml_zh_name" value="" />
        </p>
        <?php if ($show_desc) : ?>
        <p style="margin:0;">
            <label for="_cindy_ml_zh_desc"><strong>简体中文描述</strong></label>
            <textarea name="_cindy_ml_zh_desc" id="_cindy_ml_zh_desc" rows="2"></textarea>
        </p>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Render visual ES/ZH fields on the "Edit Term" admin screen.
 */
function cindynow_ml_render_term_edit_fields($term, $taxonomy) {
    $show_desc = ($taxonomy === 'product_cat' || $taxonomy === 'product_tag');
    $es_name   = get_term_meta($term->term_id, '_cindy_ml_es_name', true);
    $es_desc   = get_term_meta($term->term_id, '_cindy_ml_es_desc', true);
    $zh_name   = get_term_meta($term->term_id, '_cindy_ml_zh_name', true);
    $zh_desc   = get_term_meta($term->term_id, '_cindy_ml_zh_desc', true);
    wp_nonce_field('cindynow_ml_save_term_meta', 'cindynow_ml_term_nonce');
    ?>
    <tr class="form-field">
        <th scope="row"><label for="_cindy_ml_es_name">西班牙语名称（ES）</label></th>
        <td>
            <input type="text" name="_cindy_ml_es_name" id="_cindy_ml_es_name" value="<?php echo esc_attr((string) $es_name); ?>" class="regular-text" />
            <p class="description">留空时自动回退至内置/自定义词典或默认英文。</p>
        </td>
    </tr>
    <?php if ($show_desc) : ?>
    <tr class="form-field">
        <th scope="row"><label for="_cindy_ml_es_desc">西班牙语描述（ES）</label></th>
        <td>
            <textarea name="_cindy_ml_es_desc" id="_cindy_ml_es_desc" rows="3" cols="50" class="large-text"><?php echo esc_textarea((string) $es_desc); ?></textarea>
        </td>
    </tr>
    <?php endif; ?>
    <tr class="form-field">
        <th scope="row"><label for="_cindy_ml_zh_name">简体中文名称（中文）</label></th>
        <td>
            <input type="text" name="_cindy_ml_zh_name" id="_cindy_ml_zh_name" value="<?php echo esc_attr((string) $zh_name); ?>" class="regular-text" />
        </td>
    </tr>
    <?php if ($show_desc) : ?>
    <tr class="form-field">
        <th scope="row"><label for="_cindy_ml_zh_desc">简体中文描述（中文）</label></th>
        <td>
            <textarea name="_cindy_ml_zh_desc" id="_cindy_ml_zh_desc" rows="3" cols="50" class="large-text"><?php echo esc_textarea((string) $zh_desc); ?></textarea>
        </td>
    </tr>
    <?php endif; ?>
    <?php
}

/**
 * Save visual ES/ZH term meta securely when a category, tag, or attribute term is created/edited.
 */
function cindynow_ml_save_term_meta($term_id) {
    if (!isset($_POST['cindynow_ml_term_nonce']) || !wp_verify_nonce(wp_unslash($_POST['cindynow_ml_term_nonce']), 'cindynow_ml_save_term_meta')) {
        return;
    }
    if (!current_user_can('manage_categories') && !current_user_can('manage_product_terms')) {
        return;
    }

    $did_write = false;
    foreach (array('_cindy_ml_es_name', '_cindy_ml_zh_name') as $name_key) {
        if (isset($_POST[$name_key])) {
            $val = sanitize_text_field(wp_unslash($_POST[$name_key]));
            if (trim($val) === '') {
                delete_term_meta($term_id, $name_key);
            } else {
                update_term_meta($term_id, $name_key, $val);
            }
            $did_write = true;
        }
    }

    foreach (array('_cindy_ml_es_desc', '_cindy_ml_zh_desc') as $desc_key) {
        if (isset($_POST[$desc_key])) {
            $val = wp_kses_post(wp_unslash($_POST[$desc_key]));
            if (trim($val) === '') {
                delete_term_meta($term_id, $desc_key);
            } else {
                update_term_meta($term_id, $desc_key, $val);
            }
            $did_write = true;
        }
    }

    if ($did_write) {
        update_term_meta($term_id, '_cindy_ml_modified_gmt', gmdate('Y-m-d H:i:s'));
    }
}

/**
 * Register visual admin term forms, save hooks, and status columns for all WooCommerce taxonomies.
 */
add_action('init', function () {
    if (!is_admin()) {
        return;
    }

    foreach (cindynow_ml_get_translatable_taxonomies() as $taxonomy) {
        add_action("{$taxonomy}_add_form_fields", 'cindynow_ml_render_term_add_fields', 20);
        add_action("{$taxonomy}_edit_form_fields", 'cindynow_ml_render_term_edit_fields', 20, 2);
        add_action("created_{$taxonomy}", 'cindynow_ml_save_term_meta', 20);
        add_action("edited_{$taxonomy}", 'cindynow_ml_save_term_meta', 20);

        add_filter("manage_edit-{$taxonomy}_columns", function ($columns) {
            $columns['cindy_ml_status'] = '多语言（ES / 中文）';
            return $columns;
        });

        add_filter("manage_{$taxonomy}_custom_column", function ($content, $column_name, $term_id) {
            if ($column_name !== 'cindy_ml_status') {
                return $content;
            }
            $es = get_term_meta($term_id, '_cindy_ml_es_name', true);
            $zh = get_term_meta($term_id, '_cindy_ml_zh_name', true);
            $parts = array();
            if (is_string($es) && trim($es) !== '') {
                $parts[] = '<strong>ES:</strong> ' . esc_html($es);
            }
            if (is_string($zh) && trim($zh) !== '') {
                $parts[] = '<strong>中:</strong> ' . esc_html($zh);
            }
            return !empty($parts) ? implode('<br>', $parts) : '<span style="color:#8c8f94;">词典/默认</span>';
        }, 10, 3);
    }
}, 30);

/**
 * Render the visual Global Attribute Labels table inside Settings -> 多语言翻译.
 */
function cindynow_ml_render_attribute_labels_table() {
    if (!function_exists('wc_get_attribute_taxonomies')) {
        return;
    }
    $attrs = wc_get_attribute_taxonomies();
    if (empty($attrs)) {
        return;
    }
    $saved = get_option(CINDYNOW_ML_ATTR_LABELS_OPTION, array());
    if (!is_array($saved)) {
        $saved = array();
    }
    ?>
    <h2>商品属性名可视化翻译（WooCommerce 全局属性）</h2>
    <p class="description" style="margin-bottom:10px;">此处翻译属性标题（如 Size → Tamaño / 尺寸）；具体属性值（如 4 inch / Red）请在 <strong>商品 → 属性 → 配置条款</strong> 中直接可视化填写。</p>
    <table class="widefat striped" style="margin-bottom:22px;">
        <thead>
            <tr>
                <th style="width:24%;">属性标识（Slug）</th>
                <th style="width:20%;">英文原名</th>
                <th style="width:28%;">西班牙语名称（Español）</th>
                <th style="width:28%;">简体中文名称</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($attrs as $attr) :
                $tax_slug = 'pa_' . $attr->attribute_name;
                $es_val   = isset($saved[$tax_slug]['es']) ? $saved[$tax_slug]['es'] : '';
                $zh_val   = isset($saved[$tax_slug]['zh']) ? $saved[$tax_slug]['zh'] : '';
            ?>
                <tr>
                    <td><code><?php echo esc_html($tax_slug); ?></code></td>
                    <td><?php echo esc_html($attr->attribute_label); ?></td>
                    <td><input type="text" name="attr_label_es[<?php echo esc_attr($tax_slug); ?>]" value="<?php echo esc_attr($es_val); ?>" class="regular-text" style="width:100%;" placeholder="留空走内置词典" /></td>
                    <td><input type="text" name="attr_label_zh[<?php echo esc_attr($tax_slug); ?>]" value="<?php echo esc_attr($zh_val); ?>" class="regular-text" style="width:100%;" placeholder="留空走内置词典" /></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <?php
}

/**
 * Save submitted Global Attribute Labels from Settings -> 多语言翻译.
 */
function cindynow_ml_save_attribute_labels_from_post() {
    $es_post = isset($_POST['attr_label_es']) && is_array($_POST['attr_label_es']) ? wp_unslash($_POST['attr_label_es']) : array();
    $zh_post = isset($_POST['attr_label_zh']) && is_array($_POST['attr_label_zh']) ? wp_unslash($_POST['attr_label_zh']) : array();
    $keys    = array_unique(array_merge(array_keys($es_post), array_keys($zh_post)));
    $out     = array();

    foreach ($keys as $raw_key) {
        $key = sanitize_key($raw_key);
        if ($key === '') {
            continue;
        }
        $es = isset($es_post[$raw_key]) ? sanitize_text_field($es_post[$raw_key]) : '';
        $zh = isset($zh_post[$raw_key]) ? sanitize_text_field($zh_post[$raw_key]) : '';
        if (trim($es) !== '' || trim($zh) !== '') {
            $out[$key] = array(
                'es' => trim($es),
                'zh' => trim($zh),
            );
        }
    }

    update_option(CINDYNOW_ML_ATTR_LABELS_OPTION, $out);
}
