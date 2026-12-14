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
