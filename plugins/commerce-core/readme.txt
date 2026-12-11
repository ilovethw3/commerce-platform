=== Commerce Core ===
Contributors: commerceplatform
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

First-party cross-theme commerce plugin for Commerce Platform (Wishlist, Product Comparison, and Demo Importer).

== Description ==

Commerce Core keeps cross-theme e-commerce features cleanly separated from themes:

* Wishlist (`[cp_wishlist]`, REST API `/wp-json/commerce-core/v1/wishlist`, logged-in user meta + guest localStorage persistence).
* Product Comparison (`[cp_compare]`, REST API `/wp-json/commerce-core/v1/compare`, floating compare tray for up to 4 items).
* Lightweight One-Click Demo Importer (`Tools -> Commerce Demo Importer` and WP-CLI `wp cp-demo import`).
* Zero theme lock-in, semantic `--wp--preset--color--*` styling, and zero PHP errors when WooCommerce is inactive.

== Changelog ==

= 1.2.0 =
* Added Wishlist & Compare entry links in site header, footer, and WooCommerce My Account menu.
* Localized all Wishlist & Compare UI labels, table headers, statuses, and REST product permalinks across EN / ES / ZH.

= 1.1.0 =
* Added Lightweight One-Click Demo Importer (`includes/demo-importer.php`, WP-Admin `Tools -> Commerce Demo Importer` and WP-CLI `wp cp-demo import`) for P2-08.

= 1.0.0 =
* Initial Phase 2 release (P2-05): Wishlist and Product Comparison.
