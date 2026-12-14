=== Cozy Multi-Language (EN / ES / 中文) ===
Contributors: cindynowstudio
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 3.3.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Tags: multilingual, translation, woocommerce, spanish, chinese

Lightweight standalone multi-language plugin supporting English, Spanish, and Simplified Chinese across any WordPress theme and WooCommerce storefront.

== Description ==

Cozy Multi-Language lets visitors switch freely between English (EN), Spanish (ES), and Simplified Chinese (中文) without duplicating products, breaking inventory sync, or changing the wp-admin interface language.

Key features:
* Works on any WordPress theme: auto-injects a warm pill language switcher next to the WooCommerce Mini-Cart, or falls back to a clean floating switcher in the bottom-right corner. Also supports shortcode `[cindynow_lang_switcher]`.
* Keeps your WordPress admin language untouched while switching storefront WordPress & WooCommerce locales dynamically.
* Built-in manual translation metabox on Products, Pages, and Posts for Spanish and Simplified Chinese.
* Built-in admin settings page (Settings -> 多语言翻译) to add custom phrase translations for any theme without editing code.
* Cross-industry generic WordPress / WooCommerce UI phrase dictionary with public `cozy_ml_registered_phrases` filter for themes and companion plugins.

== Installation ==

1. In your WordPress admin panel, go to Plugins -> Add New -> Upload Plugin.
2. Upload `cozy-multi-language.zip` and click Install Now.
3. Click Activate.
4. Edit any Product, Page, or Post to enter Spanish / Simplified Chinese translations below the editor, or go to Settings -> 多语言翻译 to add custom UI phrases.

== Changelog ==

= 3.3.2 =
* Added phrase-dictionary fallback (`cindynow_ml_translate_text`) at the end of the `the_title` filter page branch so companion-plugin pages (e.g. Wishlist, Compare) automatically translate their rendered `<h1>` titles via `cozy_ml_registered_phrases`.

= 3.3.1 =
* Localized Yoast JSON-LD page-scoped `@id` values (`WebPage`, `#breadcrumb`, `#primaryimage`, `ReadAction.target`) consistently while preserving site-wide `#website`/`#organization` entities.
* Localized `woocommerce_breadcrumb_home_url` so WooCommerce BreadcrumbList structured data and breadcrumb links preserve `/{lang}/` prefixes.

= 3.3.0 =
* Enabled frontend multilingual REST context for Commerce Core (/wp-json/commerce-core/v1/*) and gettext dictionary translation for companion plugins & themes.
* Integrated per-language XML sitemaps (/cozy-sitemap-en|es|zh.xml) into Yoast SEO /sitemap_index.xml, added automatic English <meta name="description"> fallback, and localized Yoast BreadcrumbList JSON-LD & HTML breadcrumbs.
* Compacted mobile language switcher pill on <= 480px viewports.

= 3.2.0 =
* Added block-independent multilingual Gutenberg page mode (P2-04).

= 3.1.0 =
* Added visual ES/ZH translation fields for product categories, tags, and all pa_* attributes (P2-03).

= 3.0.0 =
* Added /en/, /es/, /zh/ URL prefix routing and multilingual SEO (hreflang, canonical, JSON-LD, XML Sitemap) (P2-01, P2-02).

= 2.1.0 =
* Added Spanish and Simplified Chinese translations for the Baby & Nursery collection and the Quilted Insulated Wide-Neck Baby Bottle Sleeve demo showcase.

= 2.0.0 =
* Upgraded into a general-purpose standalone multi-language plugin compatible with any WordPress theme.
* Added Settings -> 多语言翻译 custom phrase dictionary UI for zero-code phrase translation.
* Extended manual translation metabox to support Posts in addition to Products and Pages.
* Aligned built-in ES/ZH dictionary with Cozy Home Storefront v2.0.0 standalone theme templates and patterns.
* Replaced hardcoded site name references with dynamic site info.

= 1.0.1 =
* Initial lightweight tri-lingual storefront release.
