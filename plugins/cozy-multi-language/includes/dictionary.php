<?php
/**
 * Cozy Multi-Language — Phrase Dictionary & HTML-Safe Translation Engine (Layer 1)
 *
 * Aggregates built-in phrases (`translations.php`), theme/plugin registered phrases
 * (`cozy_ml_registered_phrases`), and admin custom phrases (`cindynow_ml_custom_phrases`),
 * performs HTML-token-safe text-node translation, and bridges companion-plugin gettext.
 *
 * Unidirectional dependencies: Layer 0 (`translations.php`, `context.php`) only.
 *
 * @package CozyMultiLanguage
 * @since   3.4.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Translate registered companion-plugin and theme gettext UI strings (e.g. Commerce Core)
 * via Cozy's exact phrase dictionary on frontend & storefront REST requests.
 */
foreach (array('commerce-core', 'commerce-base', 'commerce-general', 'commerce-fashion') as $cindy_domain) {
    add_filter('gettext_' . $cindy_domain, function ($translation, $text) {
        static $in_gettext = false;
        if ($in_gettext || cindynow_ml_is_admin_screen()) {
            return $translation;
        }
        $lang = cindynow_ml_get_lang();
        if ($lang === 'en') {
            return $translation;
        }
        // Respect compiled .mo translation if WordPress already translated the string.
        if ($translation !== $text) {
            return $translation;
        }
        $in_gettext = true;
        $maps       = cindynow_ml_get_string_maps($lang);
        $in_gettext = false;

        $key = trim((string) $text);
        if ($key !== '' && isset($maps['exact'][$key])) {
            return $maps['exact'][$key];
        }
        return $translation;
    }, 20, 2);
}

/**
 * Helper: normalize dictionary keys (strip legacy >...< wrappers used in raw-HTML maps)
 * and report whether the key should only match an entire text node (exact-only).
 */
function cindynow_ml_normalize_phrase_pair($src, $dst) {
    $src        = (string) $src;
    $dst        = (string) $dst;
    $exact_only = false;

    if (strlen($src) >= 3 && $src[0] === '>' && substr($src, -1) === '<'
        && strlen($dst) >= 3 && $dst[0] === '>' && substr($dst, -1) === '<') {
        $src        = substr($src, 1, -1);
        $dst        = substr($dst, 1, -1);
        $exact_only = true;
    }

    $src = trim($src);
    $dst = trim($dst);

    // Prevent short labels (1-2 words, e.g. "Home", "Shop", "About") from doing unsafe
    // partial substring replacements inside unrelated sentences.
    if (!$exact_only && $src !== '') {
        $words = preg_split('/\s+/', $src);
        if (count($words) <= 2 && strlen($src) < 18) {
            $exact_only = true;
        }
    }

    return array($src, $dst, $exact_only);
}

/**
 * Helper: build separated exact-match and substring-safe phrase maps for a language.
 *
 * Priority (highest wins):
 *   1. Admin custom phrases (`cindynow_ml_custom_phrases` option)
 *   2. Theme / child-theme registered phrases (`cozy_ml_registered_phrases` filter)
 *   3. Built-in plugin dictionary (`includes/translations.php`)
 *
 * @return array{exact: array<string,string>, partial: array<string,string>}
 */
function cindynow_ml_get_string_maps($lang, $force_refresh = false) {
    static $cache = array();
    if (!$force_refresh && isset($cache[$lang])) {
        return $cache[$lang];
    }

    $dict    = cindynow_ml_get_translations();
    $raw     = isset($dict['strings'][$lang]) && is_array($dict['strings'][$lang]) ? $dict['strings'][$lang] : array();
    $exact   = array();
    $partial = array();

    $add_pair = function ($src, $dst) use (&$exact, &$partial) {
        list($k, $v, $exact_only) = cindynow_ml_normalize_phrase_pair($src, $dst);
        if ($k === '' || $v === '') {
            return;
        }
        $exact[$k] = $v;
        if (!$exact_only) {
            $partial[$k] = $v;
        }
        $decoded_k = html_entity_decode($k, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded_v = html_entity_decode($v, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if ($decoded_k !== $k) {
            $exact[$decoded_k] = $decoded_v;
            if (!$exact_only) {
                $partial[$decoded_k] = $decoded_v;
            }
        }
    };

    foreach ($raw as $src => $dst) {
        $add_pair($src, $dst);
    }

    /**
     * Allow parent themes and industry child themes to register domain-specific
     * phrase translations without coupling theme code to Cozy internals.
     *
     * @param array<string, string> $phrases Map of English source phrase => translated phrase.
     * @param string                $lang    Active target language code ('es' or 'zh').
     */
    $theme_phrases = apply_filters('cozy_ml_registered_phrases', array(), $lang);
    if (is_array($theme_phrases)) {
        foreach ($theme_phrases as $src => $dst) {
            $add_pair($src, $dst);
        }
    }

    // Merge user-defined phrases saved in Settings -> 多语言翻译 (highest priority).
    $custom = get_option(CINDYNOW_ML_CUSTOM_OPTION, array());
    if (is_array($custom)) {
        foreach ($custom as $row) {
            if (!is_array($row)) {
                continue;
            }
            $src = isset($row['en']) ? trim((string) $row['en']) : '';
            $dst = isset($row[$lang]) ? trim((string) $row[$lang]) : '';
            if ($src !== '' && $dst !== '') {
                $add_pair($src, $dst);
            }
        }
    }

    // Sort longest phrases first so longer sentences match before shorter ones.
    $len_sort = function ($a, $b) {
        return strlen($b) - strlen($a);
    };
    uksort($exact, $len_sort);
    uksort($partial, $len_sort);

    $cache[$lang] = array(
        'exact'   => $exact,
        'partial' => $partial,
    );
    return $cache[$lang];
}

/**
 * Backward-compatible helper returning the merged phrase map (exact + partial).
 */
function cindynow_ml_get_string_map($lang, $force_refresh = false) {
    $maps = cindynow_ml_get_string_maps($lang, $force_refresh);
    return $maps['exact'];
}

/**
 * Helper: translate a plain text string (no HTML tags) using exact-first, then
 * substring-safe multi-word phrases (never corrupting partial words like "Home").
 */
function cindynow_ml_translate_text($text, $lang, $maps) {
    if (!is_string($text) || trim($text) === '') {
        return $text;
    }

    // Support callers passing either ['exact'=>..,'partial'=>..] or a flat legacy map.
    $exact   = isset($maps['exact']) && is_array($maps['exact']) ? $maps['exact'] : $maps;
    $partial = isset($maps['partial']) && is_array($maps['partial']) ? $maps['partial'] : array();

    // Skip pure numbers, currency amounts, and SKU-like tokens.
    $trimmed = trim($text);
    if (preg_match('/^[\s\d\p{Sc}.,:%+\-\/()#]+$/u', $trimmed)) {
        return $text;
    }

    // 1. Exact full-text-node match (safe for short labels like "Home", "Shop", "Search").
    if (isset($exact[$trimmed])) {
        return str_replace($trimmed, $exact[$trimmed], $text);
    }

    $decoded = html_entity_decode($trimmed, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    if ($decoded !== $trimmed && isset($exact[$decoded])) {
        return str_replace($trimmed, esc_html($exact[$decoded]), $text);
    }

    // 2. Partial match ONLY with safe multi-word phrases (excludes bare single words like "Home").
    $translated = !empty($partial) ? strtr($text, $partial) : $text;

    // 3. Dynamic site-name pattern inside visible text nodes only.
    if ($lang === 'es') {
        $translated = preg_replace('/Why Shop With ([^\n]+)/', 'Por Qué Elegir $1', $translated);
    } elseif ($lang === 'zh') {
        $translated = preg_replace('/Why Shop With ([^\n]+)/', '为什么选择 $1', $translated);
    }

    return $translated;
}

/**
 * Helper: HTML-safe text-node & safe-attribute translation.
 *
 * Never mutates <script>, <style>, URLs (href/src), CSS classes, IDs, or data-* JSON attributes.
 */
function cindynow_ml_translate_html($html, $lang = null) {
    if ($lang === null) {
        $lang = cindynow_ml_get_lang();
    }
    if ($lang === 'en' || !is_string($html) || $html === '') {
        return $html;
    }

    $maps = cindynow_ml_get_string_maps($lang);
    if (empty($maps['exact'])) {
        return $html;
    }

    // Plain string without HTML tags.
    if (strpos($html, '<') === false) {
        return cindynow_ml_translate_text($html, $lang, $maps);
    }

    $tokens = preg_split('/(<(?:script|style)\b[^>]*>.*?<\/(?:script|style)>|<[^>]+>)/is', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!is_array($tokens)) {
        return $html;
    }

    $out = '';
    foreach ($tokens as $token) {
        if ($token === '') {
            continue;
        }
        if ($token[0] === '<') {
            // Skip script/style blocks and closing/comment tags entirely.
            if (preg_match('/^<(?:script|style|\/|!)/i', $token)) {
                $out .= $token;
                continue;
            }
            // Only translate whitelisted visible text attributes (placeholder, aria-label).
            $token = preg_replace_callback(
                '/\b(placeholder|aria-label)=(["\'])([^"\']+)\2/i',
                function ($m) use ($lang, $maps) {
                    $attr_val = cindynow_ml_translate_text($m[3], $lang, $maps);
                    return $m[1] . '=' . $m[2] . esc_attr($attr_val) . $m[2];
                },
                $token
            );
            $out .= $token;
        } else {
            $out .= cindynow_ml_translate_text($token, $lang, $maps);
        }
    }

    return $out;
}

// ============================================================
// SAFE JSON DICTIONARY STORAGE, ATOMIC CONCURRENCY & INTEGRITY
// ============================================================

if (!defined('CINDYNOW_ML_DICT_SCHEMA_VERSION')) {
    define('CINDYNOW_ML_DICT_SCHEMA_VERSION', 1);
}
if (!defined('CINDYNOW_ML_DICT_META_OPTION')) {
    define('CINDYNOW_ML_DICT_META_OPTION', 'cindynow_ml_custom_phrases_meta');
}
if (!defined('CINDYNOW_ML_DICT_SNAPSHOT_OPTION')) {
    define('CINDYNOW_ML_DICT_SNAPSHOT_OPTION', 'cindynow_ml_custom_phrases_snapshot');
}
if (!defined('CINDYNOW_ML_DICT_LOCK_OPTION')) {
    define('CINDYNOW_ML_DICT_LOCK_OPTION', 'cindynow_ml_custom_phrases_lock');
}
if (!defined('CINDYNOW_ML_DICT_MAX_IMPORT_BYTES')) {
    define('CINDYNOW_ML_DICT_MAX_IMPORT_BYTES', 2 * 1024 * 1024); // 2 MiB
}

/**
 * Compute deterministic SHA-256 integrity checksum for a canonical phrases array.
 *
 * @param array<int, array{en: string, es: string, zh: string}> $phrases Canonical phrases list.
 * @return string
 */
function cindynow_ml_compute_phrases_checksum($phrases) {
    if (!is_array($phrases)) {
        $phrases = array();
    }
    $canonical = array();
    foreach ($phrases as $row) {
        if (!is_array($row)) {
            continue;
        }
        $canonical[] = array(
            'en' => isset($row['en']) ? (string) $row['en'] : '',
            'es' => isset($row['es']) ? (string) $row['es'] : '',
            'zh' => isset($row['zh']) ? (string) $row['zh'] : '',
        );
    }
    return hash('sha256', (string) wp_json_encode($canonical));
}

/**
 * Read a WordPress option directly bypassing in-process object cache so concurrent
 * writers observe the latest committed DB value.
 *
 * @param string $option  Option name.
 * @param mixed  $default Default value.
 * @return mixed
 */
function cindynow_ml_get_option_fresh($option, $default = false) {
    wp_cache_delete($option, 'options');
    wp_cache_delete('alloptions', 'options');
    wp_cache_delete('notoptions', 'options');
    return get_option($option, $default);
}

/**
 * Retrieve current dictionary metadata (revision, checksum, count, tx_state).
 *
 * @param bool $fresh Bypass object cache.
 * @return array<string, mixed>
 */
function cindynow_ml_get_dictionary_meta($fresh = false) {
    $raw = $fresh
        ? cindynow_ml_get_option_fresh(CINDYNOW_ML_DICT_META_OPTION, array())
        : get_option(CINDYNOW_ML_DICT_META_OPTION, array());

    if (!is_array($raw)) {
        $raw = array();
    }

    return array(
        'revision'    => isset($raw['revision']) ? max(0, (int) $raw['revision']) : 0,
        'checksum'    => isset($raw['checksum']) ? (string) $raw['checksum'] : '',
        'count'       => isset($raw['count']) ? max(0, (int) $raw['count']) : 0,
        'updated_at'  => isset($raw['updated_at']) ? (string) $raw['updated_at'] : '',
        'tx_state'    => isset($raw['tx_state']) ? (string) $raw['tx_state'] : 'committed',
        'pending_rev' => isset($raw['pending_rev']) ? max(0, (int) $raw['pending_rev']) : 0,
        'pending_sum' => isset($raw['pending_sum']) ? (string) $raw['pending_sum'] : '',
    );
}

/**
 * Read-only dictionary integrity inspection (does not mutate DB).
 *
 * @return array<string, mixed>
 */
function cindynow_ml_check_dictionary_integrity() {
    $phrases    = cindynow_ml_get_option_fresh(CINDYNOW_ML_CUSTOM_OPTION, array());
    $phrases    = is_array($phrases) ? $phrases : array();
    $meta       = cindynow_ml_get_dictionary_meta(true);
    $actual_sum = cindynow_ml_compute_phrases_checksum($phrases);
    $snapshot   = cindynow_ml_get_option_fresh(CINDYNOW_ML_DICT_SNAPSHOT_OPTION, null);

    $consistent = true;
    $status     = 'ok';
    if ($meta['tx_state'] === 'preparing') {
        $consistent = false;
        $status     = 'interrupted_transaction';
    } elseif ($meta['checksum'] !== '' && $meta['checksum'] !== $actual_sum) {
        $consistent = false;
        $status     = 'checksum_mismatch';
    }

    return array(
        'consistent'         => $consistent,
        'status'             => $status,
        'revision'           => $meta['revision'],
        'stored_checksum'    => $meta['checksum'],
        'actual_checksum'    => $actual_sum,
        'actual_count'       => count($phrases),
        'tx_state'           => $meta['tx_state'],
        'pending_rev'        => $meta['pending_rev'],
        'pending_sum'        => $meta['pending_sum'],
        'snapshot_available' => is_array($snapshot) && isset($snapshot['phrases']) && is_array($snapshot['phrases']),
    );
}

/**
 * Reconcile any interrupted multi-write transaction (must be called while holding the write lock).
 *
 * Guarantees that if a previous writer crashed AFTER updating `cindynow_ml_custom_phrases`
 * but BEFORE committing `cindynow_ml_custom_phrases_meta`, the revision is immediately
 * advanced so the stale pre-crash revision can NEVER remain valid.
 *
 * @return array<string, mixed> Reconciled meta state.
 */
function cindynow_ml_reconcile_dictionary_integrity_locked() {
    $phrases    = cindynow_ml_get_option_fresh(CINDYNOW_ML_CUSTOM_OPTION, array());
    $phrases    = is_array($phrases) ? $phrases : array();
    $meta       = cindynow_ml_get_dictionary_meta(true);
    $actual_sum = cindynow_ml_compute_phrases_checksum($phrases);

    // First-time initialization of meta option for pre-v2.1.0 dictionaries.
    if ($meta['checksum'] === '' && $meta['tx_state'] === 'committed') {
        $meta['checksum']   = $actual_sum;
        $meta['count']      = count($phrases);
        $meta['updated_at'] = gmdate('c');
        update_option(CINDYNOW_ML_DICT_META_OPTION, $meta, false);
        return $meta;
    }

    if ($meta['tx_state'] === 'preparing') {
        if ($meta['pending_sum'] !== '' && $actual_sum === $meta['pending_sum']) {
            // Crash occurred after phrases write succeeded but before meta commit -> finish commit & advance revision.
            $meta['revision']    = max($meta['revision'] + 1, $meta['pending_rev']);
            $meta['checksum']    = $actual_sum;
            $meta['count']       = count($phrases);
            $meta['updated_at']  = gmdate('c');
            $meta['tx_state']    = 'committed';
            $meta['pending_rev'] = 0;
            $meta['pending_sum'] = '';
            update_option(CINDYNOW_ML_DICT_META_OPTION, $meta, false);
            return $meta;
        }
        if ($actual_sum === $meta['checksum']) {
            // Crash occurred before phrases changed -> safely clean up preparing marker.
            $meta['tx_state']    = 'committed';
            $meta['pending_rev'] = 0;
            $meta['pending_sum'] = '';
            update_option(CINDYNOW_ML_DICT_META_OPTION, $meta, false);
            return $meta;
        }
        // Unexpected divergence -> advance revision so stale clients must reload.
        $meta['revision']    = max($meta['revision'] + 1, $meta['pending_rev']);
        $meta['checksum']    = $actual_sum;
        $meta['count']       = count($phrases);
        $meta['updated_at']  = gmdate('c');
        $meta['tx_state']    = 'committed';
        $meta['pending_rev'] = 0;
        $meta['pending_sum'] = '';
        update_option(CINDYNOW_ML_DICT_META_OPTION, $meta, false);
        return $meta;
    }

    if ($meta['checksum'] !== $actual_sum) {
        // External or partial mutation detected -> advance revision to invalidate stale clients.
        $meta['revision']   = $meta['revision'] + 1;
        $meta['checksum']   = $actual_sum;
        $meta['count']      = count($phrases);
        $meta['updated_at'] = gmdate('c');
        update_option(CINDYNOW_ML_DICT_META_OPTION, $meta, false);
    }

    return $meta;
}

/**
 * Acquire an atomic mutex lock using WordPress Options API (`add_option` UNIQUE key).
 * Auto-recovers expired locks left behind by abnormal process termination.
 *
 * @param int $ttl_seconds Lock TTL in seconds.
 * @return string|WP_Error Lock token on success, WP_Error on contention.
 */
function cindynow_ml_acquire_dictionary_lock($ttl_seconds = 30) {
    $token = function_exists('wp_generate_uuid4') ? wp_generate_uuid4() : uniqid('cozy_lock_', true);
    $now   = time();
    $value = array(
        'token'      => $token,
        'acquired'   => $now,
        'expires_at' => $now + max(5, (int) $ttl_seconds),
        'pid'        => function_exists('getmypid') ? (int) getmypid() : 0,
    );

    wp_cache_delete(CINDYNOW_ML_DICT_LOCK_OPTION, 'options');
    wp_cache_delete('notoptions', 'options');

    if (add_option(CINDYNOW_ML_DICT_LOCK_OPTION, $value, '', false)) {
        return $token;
    }

    // Check whether an existing lock expired due to abnormal process exit.
    $existing = cindynow_ml_get_option_fresh(CINDYNOW_ML_DICT_LOCK_OPTION, null);
    if (is_array($existing) && isset($existing['expires_at']) && (int) $existing['expires_at'] < $now) {
        delete_option(CINDYNOW_ML_DICT_LOCK_OPTION);
        wp_cache_delete(CINDYNOW_ML_DICT_LOCK_OPTION, 'options');
        wp_cache_delete('notoptions', 'options');
        if (add_option(CINDYNOW_ML_DICT_LOCK_OPTION, $value, '', false)) {
            return $token;
        }
    }

    return new WP_Error(
        'lock_busy',
        '词典当前正被另一个保存请求写入，请稍后刷新页面并重试。'
    );
}

/**
 * Release the dictionary mutex lock ONLY if we still own the token.
 *
 * @param string $token Acquired lock token.
 */
function cindynow_ml_release_dictionary_lock($token) {
    if (!is_string($token) || $token === '') {
        return;
    }
    $existing = cindynow_ml_get_option_fresh(CINDYNOW_ML_DICT_LOCK_OPTION, null);
    if (is_array($existing) && isset($existing['token']) && $existing['token'] === $token) {
        delete_option(CINDYNOW_ML_DICT_LOCK_OPTION);
        wp_cache_delete(CINDYNOW_ML_DICT_LOCK_OPTION, 'options');
    }
}

/**
 * Validate and normalize a JSON dictionary transport/import payload.
 *
 * @param string $raw_json      Raw JSON string.
 * @param array  $options       Options: require_revision (bool), max_bytes (int).
 * @return array<string, mixed>|WP_Error
 */
function cindynow_ml_validate_dictionary_json_payload($raw_json, $options = array()) {
    $require_revision = !isset($options['require_revision']) || (bool) $options['require_revision'];
    $max_bytes        = isset($options['max_bytes']) ? (int) $options['max_bytes'] : CINDYNOW_ML_DICT_MAX_IMPORT_BYTES;

    if (!is_string($raw_json) || trim($raw_json) === '') {
        return new WP_Error('empty_payload', '未接收到词典 JSON 数据（请求体可能被服务器 post_max_size 截断或提交为空）。');
    }
    if (strlen($raw_json) > $max_bytes) {
        return new WP_Error('payload_too_large', sprintf('词典 JSON 大小超出上限（最大允许 %d KB）。', (int) round($max_bytes / 1024)));
    }
    if (function_exists('mb_check_encoding') && !mb_check_encoding($raw_json, 'UTF-8')) {
        return new WP_Error('invalid_utf8', '词典 JSON 包含无效的 UTF-8 编码字符，已中止保存。');
    }

    $decoded = json_decode($raw_json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return new WP_Error('invalid_json', 'JSON 格式解析失败：' . json_last_error_msg());
    }

    $schema = isset($decoded['schema_version']) ? (int) $decoded['schema_version'] : 0;
    if ($schema !== CINDYNOW_ML_DICT_SCHEMA_VERSION) {
        return new WP_Error('unsupported_schema', sprintf('不支持的词典 Schema 版本：%d（仅支持 v%d）。', $schema, CINDYNOW_ML_DICT_SCHEMA_VERSION));
    }

    $revision = null;
    if ($require_revision) {
        if (!isset($decoded['revision']) || !is_int($decoded['revision']) && !(is_numeric($decoded['revision']) && (string) (int) $decoded['revision'] === (string) $decoded['revision'])) {
            return new WP_Error('missing_revision', '缺少合法的修订版本号（revision），已中止保存。');
        }
        $revision = (int) $decoded['revision'];
        if ($revision < 0) {
            return new WP_Error('invalid_revision', '修订版本号（revision）不能为负数。');
        }
    }

    if (!isset($decoded['expected_count']) || (!is_int($decoded['expected_count']) && !(is_numeric($decoded['expected_count']) && (string) (int) $decoded['expected_count'] === (string) $decoded['expected_count']))) {
        return new WP_Error('missing_expected_count', '缺少条数校验字段（expected_count），已中止保存。');
    }
    $expected_count = (int) $decoded['expected_count'];

    if (!isset($decoded['phrases']) || !is_array($decoded['phrases'])) {
        return new WP_Error('missing_phrases', '缺少 phrases 数组字段，已中止保存。');
    }
    if (function_exists('array_is_list') && !array_is_list($decoded['phrases'])) {
        return new WP_Error('invalid_phrases_list', 'phrases 必须为标准索引数组。');
    }

    $raw_phrases = $decoded['phrases'];
    if (count($raw_phrases) !== $expected_count) {
        return new WP_Error(
            'count_mismatch',
            sprintf('条数校验失败：声明 expected_count=%d，实际收到 %d 条（可能存在请求截断或前端不同步），已中止保存。', $expected_count, count($raw_phrases))
        );
    }

    $clean_phrases = array();
    $seen_en       = array();

    foreach ($raw_phrases as $idx => $row) {
        if (!is_array($row)) {
            return new WP_Error('invalid_row', sprintf('第 %d 条记录结构非法（必须为对象）。', $idx + 1));
        }
        foreach (array('en', 'es', 'zh') as $field) {
            if (!array_key_exists($field, $row) || !is_string($row[$field])) {
                return new WP_Error('invalid_field', sprintf('第 %d 条记录缺少合法的字符串字段 "%s"。', $idx + 1, $field));
            }
            if (function_exists('mb_check_encoding') && !mb_check_encoding($row[$field], 'UTF-8')) {
                return new WP_Error('invalid_utf8_field', sprintf('第 %d 条记录的 "%s" 字段包含非法 UTF-8 字符。', $idx + 1, $field));
            }
        }

        $en = trim(sanitize_text_field($row['en']));
        $es = trim(sanitize_text_field($row['es']));
        $zh = trim(sanitize_text_field($row['zh']));

        if ($en === '') {
            return new WP_Error('empty_en_key', sprintf('第 %d 条记录英文原文（en）不能为空。', $idx + 1));
        }
        if ($es === '' && $zh === '') {
            return new WP_Error('empty_translations', sprintf('第 %d 条记录（"%s"）的西语与中文译文不能同时为空。', $idx + 1, $en));
        }
        if (isset($seen_en[$en])) {
            return new WP_Error('duplicate_en_key', sprintf('检测到重复的英文原文键 "%s"（第 %d 条与第 %d 条冲突），请去重后再保存。', $en, $seen_en[$en] + 1, $idx + 1));
        }
        $seen_en[$en] = $idx;

        $clean_phrases[] = array(
            'en' => $en,
            'es' => $es,
            'zh' => $zh,
        );
    }

    return array(
        'schema_version' => $schema,
        'revision'       => $revision,
        'expected_count' => $expected_count,
        'confirm_empty'  => !empty($decoded['confirm_empty']),
        'phrases'        => $clean_phrases,
    );
}

/**
 * Save a full validated custom dictionary JSON payload with atomic mutex protection,
 * revision conflict guard, pre-write snapshot, and crash-resilient write-ahead intent.
 *
 * Preserves `cindynow_ml_custom_phrases` Option name & original array storage format
 * (`autoload = false` to avoid bloating `wp_load_alloptions` for large dictionaries).
 *
 * @param string $raw_json Full JSON transport payload.
 * @return array<string, mixed>|WP_Error
 */
function cindynow_ml_save_custom_dictionary_payload($raw_json) {
    $parsed = cindynow_ml_validate_dictionary_json_payload($raw_json, array('require_revision' => true));
    if (is_wp_error($parsed)) {
        return $parsed;
    }

    $lock_token = cindynow_ml_acquire_dictionary_lock(30);
    if (is_wp_error($lock_token)) {
        return $lock_token;
    }

    try {
        // 1. Reconcile any interrupted previous write inside the mutex before validating revision.
        $meta            = cindynow_ml_reconcile_dictionary_integrity_locked();
        $current_rev     = (int) $meta['revision'];
        $current_phrases = cindynow_ml_get_option_fresh(CINDYNOW_ML_CUSTOM_OPTION, array());
        $current_phrases = is_array($current_phrases) ? $current_phrases : array();

        // 2. Optimistic revision conflict check inside atomic critical section.
        if ((int) $parsed['revision'] !== $current_rev) {
            return new WP_Error(
                'revision_conflict',
                sprintf('版本冲突：词典已被其他操作更新（当前数据库版本 v%d，你提交的版本基线为 v%d）。旧词典未被覆盖，请刷新后重试。', $current_rev, (int) $parsed['revision'])
            );
        }

        // 3. Empty-dictionary overwrite double-confirmation guard.
        if (count($current_phrases) > 0 && count($parsed['phrases']) === 0 && empty($parsed['confirm_empty'])) {
            return new WP_Error(
                'confirm_empty_required',
                sprintf('当前词典包含 %d 条有效记录，清空全部词典必须先勾选二次确认选项。', count($current_phrases))
            );
        }

        $new_phrases  = $parsed['phrases'];
        $new_checksum = cindynow_ml_compute_phrases_checksum($new_phrases);
        $next_rev     = $current_rev + 1;

        // 4. Persist recoverable pre-write snapshot of previous committed state.
        $snapshot = array(
            'schema_version' => CINDYNOW_ML_DICT_SCHEMA_VERSION,
            'revision'       => $current_rev,
            'checksum'       => cindynow_ml_compute_phrases_checksum($current_phrases),
            'saved_at'       => gmdate('c'),
            'count'          => count($current_phrases),
            'phrases'        => $current_phrases,
        );
        update_option(CINDYNOW_ML_DICT_SNAPSHOT_OPTION, $snapshot, false);

        // 5. Write-Ahead Intent: record preparing state before mutating live phrases option.
        $preparing_meta = array(
            'revision'    => $current_rev,
            'checksum'    => (string) $meta['checksum'],
            'count'       => count($current_phrases),
            'updated_at'  => (string) $meta['updated_at'],
            'tx_state'    => 'preparing',
            'pending_rev' => $next_rev,
            'pending_sum' => $new_checksum,
        );
        update_option(CINDYNOW_ML_DICT_META_OPTION, $preparing_meta, false);

        /**
         * Diagnostic hook fired after write-ahead prepare and before live phrases update.
         */
        do_action('cozy_ml_dict_after_prepare_before_write', $next_rev, $new_checksum);

        // 6. Write canonical array format to legacy Option key (autoload = false for scale).
        update_option(CINDYNOW_ML_CUSTOM_OPTION, $new_phrases, false);

        // Verify persisted content matches expected checksum before committing metadata.
        $verify_phrases = cindynow_ml_get_option_fresh(CINDYNOW_ML_CUSTOM_OPTION, null);
        if (!is_array($verify_phrases) || cindynow_ml_compute_phrases_checksum($verify_phrases) !== $new_checksum) {
            return new WP_Error('write_verification_failed', '词典写入校验失败，事务未提交；可通过快照恢复。');
        }

        /**
         * Diagnostic hook fired after live phrases write and before meta commit.
         */
        do_action('cozy_ml_dict_after_phrases_before_commit', $next_rev, $new_checksum);

        // 7. Commit new monotonic revision and checksum.
        $committed_meta = array(
            'revision'    => $next_rev,
            'checksum'    => $new_checksum,
            'count'       => count($new_phrases),
            'updated_at'  => gmdate('c'),
            'tx_state'    => 'committed',
            'pending_rev' => 0,
            'pending_sum' => '',
        );
        update_option(CINDYNOW_ML_DICT_META_OPTION, $committed_meta, false);

        // Refresh in-process phrase maps.
        cindynow_ml_get_string_maps('es', true);
        cindynow_ml_get_string_maps('zh', true);

        return array(
            'ok'       => true,
            'revision' => $next_rev,
            'count'    => count($new_phrases),
            'checksum' => $new_checksum,
        );
    } finally {
        cindynow_ml_release_dictionary_lock($lock_token);
    }
}

/**
 * Restore the last saved dictionary snapshot via the standard concurrency-guarded write path.
 * Always checks against `$expected_revision` (current DB revision) and generates a NEW
 * monotonically incremented revision — NEVER rolls back revision numbers.
 *
 * @param int $expected_revision Current DB revision expected by caller.
 * @return array<string, mixed>|WP_Error
 */
function cindynow_ml_restore_dictionary_snapshot($expected_revision) {
    $snapshot = cindynow_ml_get_option_fresh(CINDYNOW_ML_DICT_SNAPSHOT_OPTION, null);
    if (!is_array($snapshot) || !isset($snapshot['phrases']) || !is_array($snapshot['phrases'])) {
        return new WP_Error('no_snapshot', '当前没有可恢复的历史词典快照。');
    }

    $snap_phrases = $snapshot['phrases'];
    if (!empty($snapshot['checksum']) && cindynow_ml_compute_phrases_checksum($snap_phrases) !== (string) $snapshot['checksum']) {
        return new WP_Error('corrupt_snapshot', '快照完整性校验失败（checksum 不匹配），已中止恢复。');
    }

    $payload = wp_json_encode(array(
        'schema_version' => CINDYNOW_ML_DICT_SCHEMA_VERSION,
        'revision'       => (int) $expected_revision,
        'expected_count' => count($snap_phrases),
        'confirm_empty'  => count($snap_phrases) === 0,
        'phrases'        => array_values($snap_phrases),
    ));

    return cindynow_ml_save_custom_dictionary_payload((string) $payload);
}

/**
 * Import a JSON dictionary backup (`merge` or `overwrite`) through the standard revision-guarded
 * atomic write path (always verifies current DB revision and advances to a new monotonic revision).
 *
 * @param string $raw_json          Uploaded backup JSON string.
 * @param string $mode              'merge' | 'overwrite'.
 * @param int    $expected_revision Current DB revision expected by caller.
 * @param bool   $confirm_empty     Explicit confirmation if overwriting with empty set.
 * @return array<string, mixed>|WP_Error
 */
function cindynow_ml_import_dictionary_json($raw_json, $mode, $expected_revision, $confirm_empty = false) {
    $mode   = ($mode === 'overwrite') ? 'overwrite' : 'merge';
    $parsed = cindynow_ml_validate_dictionary_json_payload($raw_json, array('require_revision' => false));
    if (is_wp_error($parsed)) {
        return $parsed;
    }

    $incoming = $parsed['phrases'];
    if ($mode === 'merge') {
        $current = cindynow_ml_get_option_fresh(CINDYNOW_ML_CUSTOM_OPTION, array());
        $current = is_array($current) ? $current : array();
        $merged  = array();
        foreach ($current as $row) {
            if (is_array($row) && isset($row['en']) && trim((string) $row['en']) !== '') {
                $k          = trim((string) $row['en']);
                $merged[$k] = array(
                    'en' => $k,
                    'es' => isset($row['es']) ? trim((string) $row['es']) : '',
                    'zh' => isset($row['zh']) ? trim((string) $row['zh']) : '',
                );
            }
        }
        foreach ($incoming as $row) {
            $merged[$row['en']] = $row;
        }
        $final_phrases = array_values($merged);
    } else {
        $final_phrases = array_values($incoming);
    }

    $payload = wp_json_encode(array(
        'schema_version' => CINDYNOW_ML_DICT_SCHEMA_VERSION,
        'revision'       => (int) $expected_revision,
        'expected_count' => count($final_phrases),
        'confirm_empty'  => (bool) $confirm_empty,
        'phrases'        => $final_phrases,
    ));

    return cindynow_ml_save_custom_dictionary_payload((string) $payload);
}

/**
 * Build canonical JSON export envelope for downloading/transporting the current custom dictionary.
 *
 * @return array<string, mixed>
 */
function cindynow_ml_get_dictionary_export_envelope() {
    $phrases = cindynow_ml_get_option_fresh(CINDYNOW_ML_CUSTOM_OPTION, array());
    $phrases = is_array($phrases) ? array_values($phrases) : array();
    $meta    = cindynow_ml_get_dictionary_meta(true);

    return array(
        'schema_version' => CINDYNOW_ML_DICT_SCHEMA_VERSION,
        'revision'       => (int) $meta['revision'],
        'expected_count' => count($phrases),
        'exported_at'    => gmdate('c'),
        'phrases'        => $phrases,
    );
}
