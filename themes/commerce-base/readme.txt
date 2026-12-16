=== Commerce Base ===
Contributors: commerceplatform
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.3
Stable tag: 1.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Universal WordPress + WooCommerce B2C Block Theme foundation designed for industry child themes.

== Description ==

Commerce Base is the parent Block Theme for the Commerce Platform architecture:

* Built with theme.json v3 and a strict 9-token semantic color contract for effortless child-theme customization.
* Local WOFF2 Inter variable typography with CJK/Latin system fallbacks and zero mandatory external font requests.
* Full Site Editing templates (index, home, page, page-no-title, single, archive, search, 404) without hardcoding front-page.html.
* Graceful degradation: activates and runs cleanly with zero PHP errors even when WooCommerce or Cozy Multi-Language is not installed.

== Licenses & Credits ==

* Commerce Base is distributed under the terms of the GNU GPL v2 or later.
* Bundled Inter variable font files (`assets/fonts/inter-latin-variable.woff2`, `assets/fonts/inter-latin-ext-variable.woff2`) are licensed under the SIL Open Font License 1.1 (see `assets/fonts/OFL-Inter.txt`).

== Changelog ==

= 1.0.1 =
* Fixed <= 480px mobile header Mini-Cart button cascade override in `woocommerce.css` so narrow phone headers keep the store title unclipped.
* Added symmetric full-width spanning for odd final category cards in the <= 600px 2-column category grid.
* Replaced heavy placeholder PNGs with lightweight editorial JPEGs (`hero-editorial.jpg`, `feature-editorial.jpg`, 144 KB total).

= 1.0.0 =
* Initial Phase 1 foundation release (P1-02): theme.json v3 semantic design system, local WOFF2 typography, modular PHP bootstrap, base templates, template parts, and graceful WooCommerce degradation.
