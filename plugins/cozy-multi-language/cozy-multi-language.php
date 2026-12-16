<?php
/**
 * Plugin Name: Cozy Multi-Language (EN / ES / 中文)
 * Description: Lightweight standalone multi-language plugin supporting English, Spanish, and Simplified Chinese across any WordPress theme and WooCommerce storefront (products, cart, checkout, and custom phrases) without affecting wp-admin language or inventory sync.
 * Version: 3.4.0
 * Requires at least: 6.9
 * Requires PHP: 8.3
 * Author: Cindynow Studio / Commerce Platform
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: cindynow-multilang
 */

if (!defined('ABSPATH')) {
    exit;
}

define('CINDYNOW_ML_VERSION', '3.4.0');
define('CINDYNOW_ML_COOKIE', 'cindynow_lang');
define('CINDYNOW_ML_CUSTOM_OPTION', 'cindynow_ml_custom_phrases');
define('CINDYNOW_ML_DIR', plugin_dir_path(__FILE__));
define('CINDYNOW_ML_URL', plugin_dir_url(__FILE__));

/*
 * Strict unidirectional native PHP module bootstrap (DAG: Layer 0 -> Layer 4).
 * Lower layers NEVER depend on upper UI layers; zero circular dependencies.
 */

// Layer 0: Static dictionary data, request language context & visibility skeleton.
require_once CINDYNOW_ML_DIR . 'includes/translations.php';
require_once CINDYNOW_ML_DIR . 'includes/context.php';
require_once CINDYNOW_ML_DIR . 'includes/visibility.php';

// Layer 1: Dictionary engine, URL routing, taxonomy meta & block-page primitives.
require_once CINDYNOW_ML_DIR . 'includes/dictionary.php';
require_once CINDYNOW_ML_DIR . 'includes/routing.php';
require_once CINDYNOW_ML_DIR . 'includes/taxonomy-meta.php';
require_once CINDYNOW_ML_DIR . 'includes/block-pages.php';

// Layer 2: WooCommerce domain, Page/Post/Block content dispatch & SEO.
require_once CINDYNOW_ML_DIR . 'includes/woocommerce.php';
require_once CINDYNOW_ML_DIR . 'includes/content.php';
require_once CINDYNOW_ML_DIR . 'includes/seo.php';

// Layer 3: Frontend switcher UI & assets.
require_once CINDYNOW_ML_DIR . 'includes/switcher.php';

// Layer 4: WP-Admin metabox & settings UI.
require_once CINDYNOW_ML_DIR . 'includes/admin-ui.php';
