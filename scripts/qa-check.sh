#!/usr/bin/env bash
# Commerce Platform — Lightweight Quality Gate Script (Phase 1 & Phase 2)
# Repeatable verification covering all gates in docs/COMPATIBILITY.md & docs/PHASE2-PLAN.md.
#
# Usage:
#   scripts/qa-check.sh          # Static checks only (PHP, theme.json, WCAG contrast, contracts)
#   scripts/qa-check.sh --live   # Static checks + live storefront, multilingual, a11y & SEO checks

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
WP_PATH="${WP_PATH:-/var/www/wordpress}"
SITE_URL="${SITE_URL:-https://qivandra.com}"
RUN_LIVE=0

for arg in "$@"; do
  case "$arg" in
    --live) RUN_LIVE=1 ;;
    -h|--help)
      echo "Usage: scripts/qa-check.sh [--live]"
      exit 0
      ;;
    *)
      echo "ERROR: Unknown argument: $arg" >&2
      exit 1
      ;;
  esac
done

cd "$REPO_ROOT"

echo "================================================================"
echo " Commerce Platform — Full Quality Gate (Phase 1 + Phase 2)"
echo "================================================================"

echo "[Gate 1] PHP syntax lint (themes/ & plugins/)..."
PHP_COUNT=0
while IFS= read -r -d '' f; do
  php -l "$f" >/dev/null
  PHP_COUNT=$((PHP_COUNT + 1))
done < <(find themes plugins -name '*.php' -print0)
echo "  PASS: $PHP_COUNT PHP files linted with zero syntax errors"

echo "[Gate 1b] Shell script syntax lint (scripts/*.sh)..."
SH_COUNT=0
for f in scripts/*.sh; do
  bash -n "$f"
  SH_COUNT=$((SH_COUNT + 1))
done
echo "  PASS: $SH_COUNT shell scripts linted with zero syntax errors"

echo "[Gate 2-5] theme.json v3, 9 semantic tokens, WCAG AA contrast, structure, contracts & Cozy integrity..."
python3 - <<'PY'
import glob, json, os, re

root = os.getcwd()
base = os.path.join(root, "themes", "commerce-base")
child_general = os.path.join(root, "themes", "commerce-general")
child_fashion = os.path.join(root, "themes", "commerce-fashion")
children = [("commerce-general", child_general), ("commerce-fashion", child_fashion)]
cozy = os.path.join(root, "plugins", "cozy-multi-language")
core_plugin = os.path.join(root, "plugins", "commerce-core")

req_colors = [
    "base", "surface", "surface-alt", "contrast", "muted",
    "accent", "accent-hover", "border", "badge-sale",
]

def hex_to_rgb(h):
    h = h.lstrip("#")
    return tuple(int(h[i:i+2], 16) / 255.0 for i in (0, 2, 4))

def rel_lum(rgb):
    def chan(c):
        return c / 12.92 if c <= 0.03928 else ((c + 0.055) / 1.055) ** 2.4
    r, g, b = [chan(c) for c in rgb]
    return 0.2126 * r + 0.7152 * g + 0.0722 * b

def contrast_ratio(c1, c2):
    l1, l2 = rel_lum(hex_to_rgb(c1)), rel_lum(hex_to_rgb(c2))
    hi, lo = max(l1, l2), min(l1, l2)
    return (hi + 0.05) / (lo + 0.05)

def check_palette(label, palette):
    missing = [s for s in req_colors if s not in palette]
    assert not missing, f"{label}: missing semantic color slots {missing}"

    # Verify WCAG AA contrast (>= 4.5:1) on key text pairs
    pairs = [
        ("contrast on base", palette["contrast"], palette["base"]),
        ("muted on base", palette["muted"], palette["base"]),
        ("contrast on surface", palette["contrast"], palette["surface"]),
        ("muted on surface", palette["muted"], palette["surface"]),
        ("base on accent", palette["base"], palette["accent"]),
        ("base on badge-sale", palette["base"], palette["badge-sale"]),
    ]
    for pname, fg, bg in pairs:
        cr = contrast_ratio(fg, bg)
        assert cr >= 4.5, f"{label}: WCAG AA contrast failed for {pname} ({fg}/{bg} = {cr:.2f}:1)"

# Gate 2: Validate theme.json v3, 9 tokens, local WOFF2 fonts, WCAG AA contrast & styles/*.json
style_var_count = 0
for label, tdir in [("commerce-base", base)] + children:
    with open(os.path.join(tdir, "theme.json")) as f:
        tj = json.load(f)
    assert tj.get("version") == 3, f"{label}: theme.json must be version 3"
    palette = {c["slug"]: c["color"] for c in tj["settings"]["color"]["palette"]}
    check_palette(label, palette)

    # Verify local WOFF2 fonts
    fams = [f["slug"] for f in tj["settings"]["typography"]["fontFamilies"]]
    for rf in ["body", "heading", "mono"]:
        assert rf in fams, f"{label}: missing fontFamily {rf}"
    for fam in tj["settings"]["typography"]["fontFamilies"]:
        for face in fam.get("fontFace", []):
            for src in face.get("src", []):
                assert src.startswith("file:./"), f"{label}: non-local font src {src}"
                fp = os.path.join(tdir, src[len("file:./"):])
                assert os.path.isfile(fp), f"{label}: missing font binary {fp}"
                with open(fp, "rb") as ff:
                    assert ff.read(4) == b"wOF2", f"{label}: bad WOFF2 header {fp}"

    # Validate any style variations under styles/*.json
    for sfp in sorted(glob.glob(os.path.join(tdir, "styles", "*.json"))):
        with open(sfp) as sf:
            sj = json.load(sf)
        slabel = f"{label}/styles/{os.path.basename(sfp)}"
        assert sj.get("version") == 3, f"{slabel}: must be version 3"
        assert sj.get("title"), f"{slabel}: missing title"
        spal = sj.get("settings", {}).get("color", {}).get("palette")
        if spal is not None:
            check_palette(slabel, {c["slug"]: c["color"] for c in spal})
        style_var_count += 1

    print(f"  PASS: {label} theme.json v3, 9 tokens, WCAG AA contrast (>=4.5:1), local WOFF2 verified")
if style_var_count:
    print(f"  PASS: {style_var_count} style variations (styles/*.json) validated for v3, 9 tokens & WCAG AA")

# Gate 3: WordPress theme structure & official templates
for req_file in ["style.css", "theme.json", "functions.php", "screenshot.png", "readme.txt"]:
    assert os.path.isfile(os.path.join(base, req_file)), f"base missing {req_file}"
    for cname, cdir in children:
        assert os.path.isfile(os.path.join(cdir, req_file)), f"{cname} missing {req_file}"

for cname, cdir in children:
    with open(os.path.join(cdir, "style.css")) as f:
        cstyle = f.read()
    assert "Template: commerce-base" in cstyle, f"{cname} must inherit directly from commerce-base"
    assert f"Text Domain: {cname}" in cstyle, f"{cname} Text Domain mismatch"

expected_tpls = [
    "index.html", "home.html", "page.html", "page-no-title.html",
    "single.html", "archive.html", "search.html", "404.html",
    "archive-product.html", "single-product.html", "product-search-results.html",
    "page-cart.html", "page-checkout.html", "order-confirmation.html",
]
for t in expected_tpls:
    assert os.path.isfile(os.path.join(base, "templates", t)), f"Missing base template {t}"
assert not os.path.exists(os.path.join(base, "templates", "front-page.html"))
assert not os.path.exists(os.path.join(base, "templates", "page-checkout-minimal.html"))

for part in ["header.html", "header-minimal.html", "checkout-header.html", "footer.html", "mini-cart.html"]:
    assert os.path.isfile(os.path.join(base, "parts", part)), f"Missing base part {part}"

# Verify Cart & Checkout wrapper contract
with open(os.path.join(base, "templates", "page-cart.html")) as f:
    c_html = f.read()
assert 'woocommerce/page-content-wrapper {"page":"cart"}' in c_html and "wp:post-content" in c_html and "wp:woocommerce/cart" not in c_html
with open(os.path.join(base, "templates", "page-checkout.html")) as f:
    co_html = f.read()
assert 'woocommerce/page-content-wrapper {"page":"checkout"}' in co_html and "wp:post-content" in co_html and '"slug":"checkout-header"' in co_html

# Verify 8 parent + 2 general + 3 fashion patterns, unique slugs, zero wp:html
seen_slugs = set()
all_pattern_files = glob.glob(os.path.join(base, "patterns", "*.php"))
for _, cdir in children:
    all_pattern_files += glob.glob(os.path.join(cdir, "patterns", "*.php"))
for fp in all_pattern_files:
    with open(fp) as f:
        txt = f.read()
    m = re.search(r"^\s*\*\s*Slug:\s*(\S+)", txt, re.M)
    assert m, f"Missing Slug in {fp}"
    slug = m.group(1)
    assert slug not in seen_slugs, f"Duplicate pattern slug {slug}"
    seen_slugs.add(slug)
    assert "<!-- wp:html" not in txt, f"Forbidden wp:html in {fp}"

for s in [
    "commerce-base/hero-banner", "commerce-base/category-grid", "commerce-base/featured-products",
    "commerce-base/new-arrivals", "commerce-base/product-benefits", "commerce-base/image-text",
    "commerce-base/promotional-banner", "commerce-base/call-to-action",
    "commerce-general/homepage-general", "commerce-general/brand-editorial-strip",
    "commerce-fashion/homepage-fashion", "commerce-fashion/lookbook-grid", "commerce-fashion/size-guide",
]:
    assert s in seen_slugs, f"Missing required pattern slug: {s}"
print(f"  PASS: Structure verified (14 templates, 5 parts, {len(seen_slugs)} unique patterns, zero wp:html)")

# Gate 4: Parent-child contracts & CSS integrity
for cname, cdir in children:
    assert not os.path.exists(os.path.join(cdir, "templates")), f"{cname} should not duplicate parent templates"
    assert not os.path.exists(os.path.join(cdir, "parts")), f"{cname} should not duplicate parent parts"

for fp in glob.glob(os.path.join(base, "**", "*.php"), recursive=True):
    with open(fp) as f:
        txt = f.read()
    assert "get_stylesheet_directory" not in txt, f"Parent PHP misused get_stylesheet_directory in {fp}"
    assert "cindynow_ml" not in txt, f"Theme called Cozy internal function in {fp}"

for cname, cdir in children:
    for fp in glob.glob(os.path.join(cdir, "**", "*.php"), recursive=True):
        with open(fp) as f:
            txt = f.read()
        assert "get_template_directory" not in txt, f"Child PHP misused get_template_directory in {fp}"
        assert "cindynow_ml" not in txt, f"Theme called Cozy internal function in {fp}"

for fp in glob.glob(os.path.join(core_plugin, "**", "*.php"), recursive=True):
    with open(fp) as f:
        txt = f.read()
    assert "cindynow_ml" not in txt, f"Commerce Core called Cozy internal function in {fp}"

for fp in (
    glob.glob(os.path.join(root, "themes", "**", "assets", "css", "*.css"), recursive=True)
    + glob.glob(os.path.join(core_plugin, "assets", "css", "*.css"))
):
    with open(fp) as f:
        txt = f.read()
    assert txt.count("{") == txt.count("}"), f"Unbalanced braces in {fp}"
    assert not re.search(r"#[0-9a-fA-F]{3,8}\b", txt), f"Hardcoded hex in {fp}"
print("  PASS: Inheritance, naming, path isolation, zero-hex CSS & decoupling contracts verified")

# Gate 5: Cozy data structure preservation (Phase 1 + Phase 2 modules)
cozy_all = ""
for fp in glob.glob(os.path.join(cozy, "**", "*.php"), recursive=True):
    with open(fp) as f:
        cozy_all += "\n" + f.read()
for token in [
    "cindynow_lang", "cindynow_ml_custom_phrases", "cindynow_lang_switcher",
    "_cindy_ml_es_name", "_cindy_ml_zh_name", "_cindy_ml_es_title", "_cindy_ml_zh_title",
    "_cindy_ml_es_desc", "_cindy_ml_zh_desc", "_cindy_ml_es_content", "_cindy_ml_zh_content",
    "cozy_ml_registered_phrases", "_cindy_ml_translation_mode",
    "cindynow_ml_url_mode", "cindynow_ml_attribute_labels", "_cindy_ml_linked_page_es",
]:
    assert token in cozy_all, f"Cozy compatibility key missing: {token}"
print("  PASS: Cozy Multi-Language data structure integrity 100% preserved (Phase 1 + Phase 2)")
PY

if [[ "$RUN_LIVE" -eq 0 ]]; then
  echo "================================================================"
  echo " STATIC QA GATES PASSED (run with --live for full server check)"
  echo "================================================================"
  exit 0
fi

echo "[Gate 6-10] Running live storefront, shopping chain, multilingual, a11y & SEO checks..."

# Verify deployed commit matches HEAD
HEAD_COMMIT="$(git rev-parse HEAD)"
if [[ -f "$WP_PATH/.commerce-platform-deployed-commit" ]]; then
  DEPLOYED_COMMIT="$(grep '^COMMIT=' "$WP_PATH/.commerce-platform-deployed-commit" | cut -d= -f2)"
  if [[ "$DEPLOYED_COMMIT" != "$HEAD_COMMIT" ]]; then
    echo "FAIL: Deployed commit ($DEPLOYED_COMMIT) != Git HEAD ($HEAD_COMMIT). Run scripts/deploy-test.sh first!" >&2
    exit 1
  fi
  echo "  PASS: Remote deployed commit matches Git HEAD ($(git rev-parse --short HEAD))"
fi

JAR="/tmp/cp-qa-session.cookies"
rm -f "$JAR" /tmp/cp-qa-*.html

# Add product #53 to cart, test EN / ES / ZH across key pages + Store API + a11y + SEO semantics
curl -sSL -c "$JAR" -b "$JAR" -o /dev/null "${SITE_URL}/?add-to-cart=53"

for lang in en es zh; do
  HDR="$(curl -sS -D - -c "$JAR" -b "$JAR" -o /dev/null "${SITE_URL}/?lang=${lang}")"
  echo "$HDR" | grep -qi "^HTTP/.* 302" || { echo "FAIL: ?lang=${lang} did not 302"; exit 1; }
  echo "$HDR" | grep -qi "set-cookie: cindynow_lang=${lang};.*Max-Age=2592000" || { echo "FAIL: ?lang=${lang} cookie check failed"; exit 1; }

  for route in "/${lang}/:home" "/${lang}/shop/:shop" "/${lang}/product/personalized-glass-photo-frame/:product" "/${lang}/cart/:cart" "/${lang}/checkout/:checkout"; do
    rpath="${route%%:*}"
    rname="${route#*:}"
    out="/tmp/cp-qa-${lang}-${rname}.html"
    code="$(curl -sSL -c "$JAR" -b "$JAR" -o "$out" -w '%{http_code}' "${SITE_URL}${rpath}")"
    test "$code" = "200" || { echo "FAIL: ${rpath} (${lang}) HTTP ${code}"; exit 1; }
    if grep -qiE "Fatal error|Parse error|Warning:|Notice:" "$out"; then
      echo "FAIL: PHP error on ${rpath} (${lang})"; exit 1
    fi
  done

  CART_JSON="$(curl -sS -c "$JAR" -b "$JAR" "${SITE_URL}/wp-json/wc/store/v1/cart")"
  python3 - "$CART_JSON" "$lang" <<'PY'
import json, sys
d = json.loads(sys.argv[1])
lang = sys.argv[2]
assert d["items_count"] == 1 and d["items"][0]["id"] == 53, f"Cart broken on {lang}: {d}"
if lang == "es":
    assert "Vela Aromática" in d["items"][0]["name"]
elif lang == "zh":
    assert "香薰蜡烛" in d["items"][0]["name"]
PY
done
echo "  PASS: Live /en/ /es/ /zh/ routing, ?lang= 302+Cookie, 15 route renders (0 PHP errors), and Store API cart persistence verified"

# Gate 9 & 10: Accessibility, SEO Semantics, hreflang, Canonical, Meta Desc, BreadcrumbList & Multilingual Sitemaps
SITEMAP_XML="$(curl -sS "${SITE_URL}/cozy-sitemap.xml")"
echo "$SITEMAP_XML" | grep -q "cozy-sitemap-es.xml" || { echo "FAIL: /cozy-sitemap.xml missing language sitemaps"; exit 1; }
YOAST_INDEX_XML="$(curl -sS "${SITE_URL}/sitemap_index.xml")"
echo "$YOAST_INDEX_XML" | grep -q "cozy-sitemap-es.xml" || { echo "FAIL: /sitemap_index.xml missing cozy-sitemap-es.xml"; exit 1; }
echo "$YOAST_INDEX_XML" | grep -q "cozy-sitemap-zh.xml" || { echo "FAIL: /sitemap_index.xml missing cozy-sitemap-zh.xml"; exit 1; }

python3 - <<'PY'
import re

for lang in ["en", "es", "zh"]:
    for rname in ["home", "shop", "product", "cart", "checkout"]:
        with open(f"/tmp/cp-qa-{lang}-{rname}.html") as f:
            html = f.read()
        assert re.search(r'<html[^>]+lang="[^"]+"', html), f"Missing html lang on {lang}/{rname}"
        assert 'name="viewport"' in html, f"Missing viewport meta on {lang}/{rname}"
        assert "<header" in html and "<main" in html and "<footer" in html, f"Missing HTML5 landmarks on {lang}/{rname}"
        if rname in ("home", "shop", "product"):
            h1s = re.findall(r"<h1\b", html)
            assert len(h1s) == 1, f"Expected exactly 1 <h1> on {lang}/{rname}, found {len(h1s)}"
            assert 'hreflang="en"' in html and 'hreflang="es"' in html and 'hreflang="zh-Hans"' in html and 'hreflang="x-default"' in html, f"Missing hreflang on {lang}/{rname}"
            assert re.search(rf'rel="canonical"\s+href="https://[^"]+/{lang}/', html), f"Canonical not localized to /{lang}/ on {lang}/{rname}"
            assert re.search(r'<meta\s+name="description"\s+content="[^"]+"', html), f"Missing meta description on {lang}/{rname}"
            assert f'cp-core-header-wishlist' in html and f'/{lang}/wishlist/' in html, f"Missing localized header wishlist entry on {lang}/{rname}"
        if rname == "product" and lang == "zh":
            assert '"\\u9996\\u9875"' in html or '"首页"' in html, "BreadcrumbList missing ZH Home"
            assert '加入收藏' in html and '加入对比' in html, "Product actions missing ZH labels"
        if rname == "product" and lang == "es":
            assert 'Añadir a Favoritos' in html or 'A\\u00f1adir a Favoritos' in html, "Product actions missing ES labels"
        if rname in ("home", "product"):
            import json as _json
            for _s in re.findall(r'<script[^>]*type=["\']application/ld\+json["\'][^>]*>(.*?)</script>', html, re.S | re.I):
                try:
                    _d = _json.loads(_s)
                except Exception:
                    continue
                if isinstance(_d, dict) and "@graph" in _d:
                    for _node in _d["@graph"]:
                        _types = _node.get("@type")
                        _types = _types if isinstance(_types, list) else [_types]
                        if "WebPage" in _types:
                            assert f"/{lang}/" in str(_node.get("@id", "")), f"WebPage.@id missing /{lang}/ on {lang}/{rname}: {_node.get('@id')}"
                            if isinstance(_node.get("breadcrumb"), dict):
                                assert f"/{lang}/" in str(_node["breadcrumb"].get("@id", "")), f"WebPage.breadcrumb.@id missing /{lang}/ on {lang}/{rname}"
                        if "BreadcrumbList" in _types and _node.get("@id"):
                            assert f"/{lang}/" in str(_node.get("@id", "")), f"BreadcrumbList.@id missing /{lang}/ on {lang}/{rname}"
                if rname == "home":
                    assert "hero-placeholder.png" not in html and "feature-placeholder.png" not in html, f"Legacy placeholder PNG still present on {lang}/home"
        for img in re.findall(r"<img\b[^>]*>", html):
            assert re.search(r'\balt=', img), f"Image missing alt attr on {lang}/{rname}: {img[:80]}"
        assert 'aria-haspopup="true"' in html and 'aria-expanded="false"' in html and 'aria-label=' in html, f"Missing switcher ARIA on {lang}/{rname}"
print("  PASS: Accessibility (landmarks, single H1, img alt, ARIA), Header Wishlist & Multilingual SEO (hreflang, canonical, meta desc, BreadcrumbList, sitemaps) verified across EN/ES/ZH")
PY

# Gate 10b: Commerce Core Plugin Multilingual Wishlist & Compare REST APIs + Page <h1> Titles
WL_ZH="$(curl -sS "${SITE_URL}/wp-json/commerce-core/v1/wishlist?ids=53&lang=zh")"
WL_ES="$(curl -sS "${SITE_URL}/wp-json/commerce-core/v1/wishlist?ids=53&lang=es")"
CP_ZH="$(curl -sS "${SITE_URL}/wp-json/commerce-core/v1/compare?ids=53&lang=zh")"
python3 - "$WL_ZH" "$WL_ES" "$CP_ZH" <<'PY'
import json, sys
wz, we, cz = [json.loads(a) for a in sys.argv[1:4]]
assert wz["items"] and "香薰蜡烛" in wz["items"][0]["name"] and "/zh/product/" in wz["items"][0]["permalink"], f"ZH wishlist REST not localized: {wz}"
assert we["items"] and "Vela Aromática" in we["items"][0]["name"] and "/es/product/" in we["items"][0]["permalink"], f"ES wishlist REST not localized: {we}"
assert cz["items"] and "香薰蜡烛" in cz["items"][0]["name"] and "/zh/product/" in cz["items"][0]["permalink"], f"ZH compare REST not localized: {cz}"
print("  PASS: Commerce Core Wishlist & Compare REST APIs localized across ES/ZH (names + /{lang}/ permalinks)")
PY

for pair in "/es/wishlist/:Mis Favoritos" "/zh/wishlist/:我的收藏夹" "/es/compare/:Comparar Productos" "/zh/compare/:商品对比"; do
  ppath="${pair%%:*}"
  expected="${pair#*:}"
  phtml="$(curl -sSL "${SITE_URL}${ppath}")"
  python3 - "$phtml" "$ppath" "$expected" <<'PY'
import re, sys
html, path, exp = sys.argv[1:4]
m = re.search(r"<h1\b[^>]*>(.*?)</h1>", html, re.S | re.I)
h1 = re.sub(r"<[^>]+>", "", m.group(1)).strip() if m else ""
assert h1 == exp, f"{path}: expected <h1> '{exp}', got '{h1}'"
PY
done
echo "  PASS: Wishlist & Compare page <h1> titles translated across ES/ZH (Mis Favoritos / 我的收藏夹 / Comparar Productos / 商品对比)"

rm -f "$JAR" /tmp/cp-qa-*.html

echo "================================================================"
echo " ALL PHASE 1 & PHASE 2 QUALITY GATES PASSED!"
echo "================================================================"
