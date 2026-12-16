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
EXPECTED_COMMIT_REF="HEAD"

while [[ $# -gt 0 ]]; do
  case "$1" in
    --live)
      RUN_LIVE=1
      shift
      ;;
    --expected-commit)
      if [[ $# -lt 2 || -z "${2:-}" || "${2:-}" == --* ]]; then
        echo "ERROR: --expected-commit requires a git commit ref." >&2
        exit 1
      fi
      EXPECTED_COMMIT_REF="$2"
      shift 2
      ;;
    --expected-commit=*)
      EXPECTED_COMMIT_REF="${1#--expected-commit=}"
      if [[ -z "$EXPECTED_COMMIT_REF" ]]; then
        echo "ERROR: --expected-commit= requires a git commit ref." >&2
        exit 1
      fi
      shift
      ;;
    -h|--help)
      echo "Usage: scripts/qa-check.sh [--live] [--expected-commit <ref>]"
      exit 0
      ;;
    *)
      echo "ERROR: Unknown argument: $1" >&2
      exit 1
      ;;
  esac
done

cd "$REPO_ROOT"

echo "================================================================"
echo " Commerce Platform — Full Quality Gate (Phase 1 + Phase 2 + v2.1)"
echo "================================================================"
echo ""
echo "=== [Section 1] Static Checks ==="

echo "[Gate 1] PHP syntax lint (themes/, plugins/ & scripts/)..."
PHP_COUNT=0
while IFS= read -r -d '' f; do
  php -l "$f" >/dev/null
  PHP_COUNT=$((PHP_COUNT + 1))
done < <(find themes plugins scripts -name '*.php' -print0)
echo "  PASS: $PHP_COUNT PHP files linted with zero syntax errors"

echo "[Gate 1b] Shell script syntax & argument guardrails lint (scripts/*.sh)..."
SH_COUNT=0
for f in scripts/*.sh; do
  bash -n "$f"
  SH_COUNT=$((SH_COUNT + 1))
done
# Verify missing-value argument protection on backup, reset & deploy scripts
for bad_cmd in \
  "scripts/backup-test-db.sh --wp-path" \
  "scripts/backup-test-db.sh --wp-path=" \
  "scripts/backup-test-db.sh --label" \
  "scripts/backup-test-db.sh --label=" \
  "scripts/reset-test-templates.sh --wp-path" \
  "scripts/reset-test-templates.sh --wp-path=" \
  "scripts/reset-test-templates.sh --force" \
  "scripts/deploy-test.sh --commit" \
  "scripts/deploy-test.sh --commit=" \
  "scripts/deploy-test.sh --wp-path" \
  "scripts/deploy-test.sh --wp-path=" \
  "scripts/build-zips.sh --commit" \
  "scripts/build-zips.sh --commit="; do
  if $bad_cmd >/dev/null 2>&1; then
    echo "FAIL: Expected non-zero exit for invalid args: $bad_cmd" >&2
    exit 1
  fi
done
echo "  PASS: $SH_COUNT shell scripts linted and argument guardrails verified"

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

# Verify parent theme has zero shipping business policy (migrated to Commerce Core)
with open(os.path.join(base, "inc", "woocommerce.php")) as f:
    base_wc_php = f.read()
assert "cp_base_prioritize_free_shipping_rates" not in base_wc_php, "Parent theme must not contain shipping rate policy"
assert "cp_base_prefer_free_shipping_method" not in base_wc_php, "Parent theme must not contain shipping method preference"

# Verify Commerce Core strict module isolation (Wishlist <-> Compare zero cross-calls)
with open(os.path.join(core_plugin, "includes", "wishlist.php")) as f:
    wl_php = f.read()
with open(os.path.join(core_plugin, "includes", "compare.php")) as f:
    cp_php = f.read()
assert "compare" not in wl_php.lower(), "wishlist.php must not reference compare module internals"
assert "wishlist" not in cp_php.lower(), "compare.php must not reference wishlist module internals"
with open(os.path.join(core_plugin, "includes", "settings.php")) as f:
    core_settings_php = f.read()
assert "function cp_core_is_module_enabled" in core_settings_php, "Commerce Core must expose cp_core_is_module_enabled()"
with open(os.path.join(core_plugin, "includes", "shared.php")) as f:
    core_shared_php = f.read()
assert "function cp_core_format_product_summaries" in core_shared_php, "shared.php must own cp_core_format_product_summaries()"
assert "function cp_core_ensure_module_page" in core_shared_php, "shared.php must own cp_core_ensure_module_page()"

# Verify Demo Importer preset separation, filter hook & module awareness
for dp in ("general.php", "fashion.php"):
    assert os.path.isfile(os.path.join(core_plugin, "includes", "demo-data", dp)), f"Missing demo preset data file demo-data/{dp}"
with open(os.path.join(core_plugin, "includes", "demo-importer.php")) as f:
    demo_php = f.read()
assert "cp_core_demo_presets" in demo_php, "demo-importer.php must expose cp_core_demo_presets filter"
assert "cp_core_is_module_enabled" in demo_php, "demo-importer.php must check cp_core_is_module_enabled()"
assert "cp_core_ensure_module_page" in demo_php, "demo-importer.php must reuse cp_core_ensure_module_page()"
assert "CP-DEMO-GEN-01" not in demo_php and "CP-DEMO-FASH-01" not in demo_php, "demo-importer.php must not inline industry preset data"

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
assert "$dict['products']" not in cozy_all and '$dict["products"]' not in cozy_all, "Forbidden legacy SKU dictionary fallback still present in Cozy runtime"
assert "Art Design" not in cozy_all, "Forbidden legacy Art Design attribute rule still present in Cozy runtime"

# Verify Cozy Multi-Language strict modular bootstrap & unidirectional DAG
cozy_layers = {
    "includes/translations.php": 0,
    "includes/context.php": 0,
    "includes/visibility.php": 0,
    "includes/dictionary.php": 1,
    "includes/routing.php": 1,
    "includes/taxonomy-meta.php": 1,
    "includes/block-pages.php": 1,
    "includes/woocommerce.php": 2,
    "includes/content.php": 2,
    "includes/seo.php": 2,
    "includes/switcher.php": 3,
    "includes/admin-ui.php": 4,
}
with open(os.path.join(cozy, "cozy-multi-language.php")) as f:
    cozy_boot = f.read()
assert len(cozy_boot.splitlines()) <= 80, "cozy-multi-language.php must remain a thin bootstrap"
cozy_fn_layer = {}
for mrel, mlayer in cozy_layers.items():
    mfp = os.path.join(cozy, mrel)
    assert os.path.isfile(mfp), f"Missing Cozy module {mrel}"
    assert mrel in cozy_boot, f"cozy-multi-language.php does not require {mrel}"
    with open(mfp, encoding="utf-8") as mf:
        msrc = mf.read()
    for fm in re.finditer(r"^\s*function\s+(cindynow_ml_[a-zA-Z0-9_]+)\s*\(", msrc, re.M):
        assert fm.group(1) not in cozy_fn_layer, f"Duplicate Cozy function {fm.group(1)}"
        cozy_fn_layer[fm.group(1)] = (mlayer, mrel)
for mrel, mlayer in cozy_layers.items():
    with open(os.path.join(cozy, mrel), encoding="utf-8") as mf:
        msrc = mf.read()
    for fn_name, (target_layer, target_rel) in cozy_fn_layer.items():
        if target_layer > mlayer and re.search(r"\b" + re.escape(fn_name) + r"\s*\(", msrc):
            raise AssertionError(f"Cozy DAG violation: {mrel} (L{mlayer}) calls {fn_name}() in {target_rel} (L{target_layer})")
print(f"  PASS: Cozy Multi-Language data structure integrity & 12-module unidirectional DAG verified (0 violations)")

# Gate 5b: Legacy storefront data & hardcoded commercial promise static scan
# Scans default runtime code & default storefront patterns/templates, explicitly excluding
# independent test fixtures (scripts/qa-fixtures.php), independent demo data (demo-data/), and docs/.
scan_exts = {".php", ".html", ".js", ".css"}
excluded_prefixes = (
    os.path.join(root, "plugins", "commerce-core", "includes", "demo-data") + os.sep,
)
forbidden_patterns = [
    (r"\bCN-(?:FRAME|BALLOON|CANDLE|VASE|TRAY|BASKET)-\d+\b", "legacy storefront SKU"),
    (r"personalized-glass-photo-frame|Personalized Glass Photo Frame|定制高清玻璃相框|玻璃相框", "legacy glass photo frame copy"),
    (r"Foil Balloon|铝箔气球|Vela Aromática|香薰蜡烛|Baby Bottle Sleeve|宽口径奶瓶", "legacy storefront product copy"),
    (r"Cozy Home Goods|Cozy Home Storefront|'Cozy Home'|\"Cozy Home\"", "legacy Cozy Home storefront brand"),
    (r"Art Design", "legacy Art Design hardcoded attribute rule"),
    (r"\$5\.99|\$49\b|\$49\+", "hardcoded shipping fee/threshold ($5.99 / $49)"),
    (r"30-Day (?:Easy |Hassle-Free )?Returns|30-Day Guarantee|30 天无忧退换|30 天品质保障", "hardcoded 30-day commercial promise"),
    (r"48h Dispatch|48 小时快速发货|7[–-]12 Business Days|7[–-]12 business days|2[–-]3 business days", "hardcoded dispatch/delivery SLA promise"),
    (r"Enjoy Free Shipping on Qualifying Orders|Free U\.S\. Shipping|Free Shipping Worldwide|全美满额包邮|美国境内免运费", "hardcoded free-shipping commercial promise"),
]
violations = []
scanned_files = 0
for scan_root in (os.path.join(root, "themes"), os.path.join(root, "plugins")):
    for dirpath, _, filenames in os.walk(scan_root):
        for fn in filenames:
            ext = os.path.splitext(fn)[1].lower()
            if ext not in scan_exts:
                continue
            fp = os.path.join(dirpath, fn)
            if any(fp.startswith(ep) for ep in excluded_prefixes):
                continue
            scanned_files += 1
            with open(fp, encoding="utf-8", errors="ignore") as f:
                content = f.read()
            for pat, desc in forbidden_patterns:
                m = re.search(pat, content)
                if m:
                    rel = os.path.relpath(fp, root)
                    violations.append(f"{rel}: matched {desc} ({m.group(0)!r})")
assert not violations, "Legacy storefront / commercial promise scan failed:\n  - " + "\n  - ".join(violations)
print(f"  PASS: Legacy storefront & commercial promise static scan clean across {scanned_files} runtime/display files")
PY

echo ""
echo "=== [Section 2] Unit & Integration Suite ==="
echo "[Unit 2a] Node.js frontend controller unit tests (wishlist.js & compare.js)..."
node "$SCRIPT_DIR/test-unit-js.js"

if [[ "$RUN_LIVE" -eq 0 ]]; then
  echo ""
  echo "=== [Section 4] Honest QA Coverage Matrix & Scope Notice ==="
  echo "  PASS       : Static Checks (PHP/Shell lint, theme.json v3, WCAG AA, 12-module DAG, legacy scan)"
  echo "  PASS       : Node.js Unit Tests (Wishlist isolation/idempotency/pagination & Compare state/URL/AbortController)"
  echo "  NOT TESTED : PHP WP-CLI Integration Tests & Live HTTP/DOM checks (re-run with --live)"
  echo "  NOT TESTED : Browser interactive rendering, responsive CSS, keyboard/focus UX, cross-tab storage (待独立浏览器 QA 验收)"
  echo "================================================================"
  echo " STATIC & UNIT QA GATES PASSED (run with --live for full server check)"
  echo "================================================================"
  exit 0
fi

# Strict verification: deployed commit file MUST exist and match expected commit
EXPECTED_COMMIT="$(git rev-parse --verify "${EXPECTED_COMMIT_REF}^{commit}")"
DEPLOY_RECORD="$WP_PATH/.commerce-platform-deployed-commit"
if [[ ! -f "$DEPLOY_RECORD" ]]; then
  echo "FAIL: Missing deployed commit marker ($DEPLOY_RECORD). Run scripts/deploy-test.sh first!" >&2
  exit 1
fi
DEPLOYED_COMMIT="$(grep '^COMMIT=' "$DEPLOY_RECORD" | head -n1 | cut -d= -f2- | tr -d '[:space:]')"
if [[ -z "$DEPLOYED_COMMIT" ]]; then
  echo "FAIL: Deployed commit marker ($DEPLOY_RECORD) has empty COMMIT value." >&2
  exit 1
fi
if [[ "$DEPLOYED_COMMIT" != "$EXPECTED_COMMIT" ]]; then
  echo "FAIL: Deployed commit ($DEPLOYED_COMMIT) != expected commit ($EXPECTED_COMMIT). Run scripts/deploy-test.sh first!" >&2
  exit 1
fi
echo "  PASS: Remote deployed commit matches expected commit ($(git rev-parse --short "$EXPECTED_COMMIT"))"

echo "[Integration 2b] PHP WP-CLI backend integration suite (Wishlist pagination, Demo preflight/home guard, Batch 1 regressions)..."
wp eval-file "$SCRIPT_DIR/test-integration-wp.php" --path="$WP_PATH" --allow-root

echo ""
echo "=== [Section 3] Live HTTP & DOM Assertions ==="
echo "[Gate 6-10] Running hop-by-hop redirect, DOM marker, shopping chain, multilingual, a11y & SEO checks..."

# Per-run isolated temporary directory & deterministic fixture lifecycle
QA_TMP_DIR="$(mktemp -d /tmp/cp-qa-XXXXXX)"
FIXTURE_READY=0

qa_cleanup() {
  local rc=$?
  if [[ "$FIXTURE_READY" -eq 1 ]]; then
    if ! wp eval-file "$SCRIPT_DIR/qa-fixtures.php" teardown --path="$WP_PATH" --allow-root >"$QA_TMP_DIR/fixture-teardown.log" 2>&1; then
      echo "WARN: Fixture teardown reported an error; see $QA_TMP_DIR/fixture-teardown.log" >&2
      rc=1
    fi
  fi
  if [[ "$rc" -eq 0 ]]; then
    rm -rf "$QA_TMP_DIR"
  else
    echo "DIAGNOSTICS: QA failed (exit $rc); diagnostic artifacts preserved at $QA_TMP_DIR" >&2
  fi
}
trap qa_cleanup EXIT

FIXTURE_JSON="$(wp eval-file "$SCRIPT_DIR/qa-fixtures.php" setup --path="$WP_PATH" --allow-root)"
printf '%s\n' "$FIXTURE_JSON" > "$QA_TMP_DIR/fixture-setup.json"
FIXTURE_READY=1

IFS=$'\t' read -r FIXTURE_ID FIXTURE_SLUG FIXTURE_ES_NAME FIXTURE_ZH_NAME < <(python3 - "$FIXTURE_JSON" <<'PY'
import json, sys
d = json.loads(sys.argv[1])
assert d.get("status") == "ready" and int(d.get("product_id", 0)) > 0, f"Invalid fixture payload: {d}"
print(f'{d["product_id"]}\t{d["slug"]}\t{d["es_name"]}\t{d["zh_name"]}')
PY
)
echo "  PASS: Isolated QA product fixture ready (#${FIXTURE_ID}, slug=${FIXTURE_SLUG}, sku=CP-TEST-SIMPLE-001)"

# Query Commerce Core module states, Cozy URL mode & Yoast state via public APIs
CORE_STATE_JSON="$(wp eval '
  if ( ! function_exists( "cp_core_is_module_enabled" ) ) {
    fwrite( STDERR, "ERROR: Public API cp_core_is_module_enabled() is missing.\n" );
    exit( 1 );
  }
  $wl = (bool) cp_core_is_module_enabled( "wishlist" );
  $cp = (bool) cp_core_is_module_enabled( "compare" );
  $sh = (bool) cp_core_is_module_enabled( "shipping" );
  $wl_id = function_exists( "cp_core_get_module_page_id" ) ? (int) cp_core_get_module_page_id( "wishlist" ) : 0;
  $cp_id = function_exists( "cp_core_get_module_page_id" ) ? (int) cp_core_get_module_page_id( "compare" ) : 0;
  $wl_path = "";
  $cp_path = "";
  if ( $wl_id > 0 ) {
    $p = wp_parse_url( get_permalink( $wl_id ), PHP_URL_PATH );
    if ( is_string( $p ) && "" !== $p ) {
      $wl_path = preg_replace( "#^/(en|es|zh)(/|$)#", "/", $p );
    }
  }
  if ( $cp_id > 0 ) {
    $p = wp_parse_url( get_permalink( $cp_id ), PHP_URL_PATH );
    if ( is_string( $p ) && "" !== $p ) {
      $cp_path = preg_replace( "#^/(en|es|zh)(/|$)#", "/", $p );
    }
  }
  $url_mode     = function_exists( "cindynow_ml_get_url_mode" ) ? (string) cindynow_ml_get_url_mode() : "prefix";
  $yoast_active = defined( "WPSEO_VERSION" );
  $shop_id      = function_exists( "wc_get_page_id" ) ? (int) wc_get_page_id( "shop" ) : 0;
  $shop_prot    = ( $shop_id > 0 && function_exists( "cindynow_ml_is_protected_functional_page" ) ) ? (bool) cindynow_ml_is_protected_functional_page( $shop_id ) : false;
  $shop_idx     = ( $shop_id > 0 && function_exists( "cindynow_ml_is_indexable_content" ) ) ? (bool) cindynow_ml_is_indexable_content( $shop_id ) : false;
  echo wp_json_encode( array(
    "wishlist"     => $wl,
    "compare"      => $cp,
    "shipping"     => $sh,
    "wl_id"        => $wl_id,
    "cp_id"        => $cp_id,
    "wl_path"      => $wl_path,
    "cp_path"      => $cp_path,
    "url_mode"     => $url_mode,
    "yoast_active" => $yoast_active,
    "shop_id"      => $shop_id,
    "shop_prot"    => $shop_prot,
    "shop_idx"     => $shop_idx,
  ) );
' --path="$WP_PATH" --allow-root)"
printf '%s\n' "$CORE_STATE_JSON" > "$QA_TMP_DIR/core-state.json"

IFS=$'\t' read -r WL_ENABLED CP_ENABLED SH_ENABLED WL_PATH CP_PATH URL_MODE YOAST_ACTIVE SHOP_PROT SHOP_IDX < <(python3 - "$CORE_STATE_JSON" <<'PY'
import json, sys
d = json.loads(sys.argv[1])
print(f'{1 if d["wishlist"] else 0}\t{1 if d["compare"] else 0}\t{1 if d["shipping"] else 0}\t{d["wl_path"] or "-"}\t{d["cp_path"] or "-"}\t{d["url_mode"]}\t{1 if d["yoast_active"] else 0}\t{1 if d["shop_prot"] else 0}\t{1 if d["shop_idx"] else 0}')
PY
)
echo "  INFO: Modules -> wishlist=${WL_ENABLED} (${WL_PATH}), compare=${CP_ENABLED} (${CP_PATH}), shipping=${SH_ENABLED}; url_mode=${URL_MODE}, yoast=${YOAST_ACTIVE}"
if [[ "$SHOP_PROT" -ne 1 || "$SHOP_IDX" -ne 1 ]]; then
  echo "FAIL: Shop page contract broken (expected protected=1 & indexable=1, got protected=${SHOP_PROT} & indexable=${SHOP_IDX})" >&2
  exit 1
fi
echo "  PASS: Shop page independent guards verified (body-protected=1, publicly-indexable=1)"

JAR="$QA_TMP_DIR/session.cookies"

# Add QA fixture product to cart (verified hop-by-hop within allowlisted domain), then verify EN / ES / ZH pages
python3 - "$SITE_URL" "$JAR" "$QA_TMP_DIR" "$FIXTURE_ID" "$FIXTURE_SLUG" "$URL_MODE" "$WL_ENABLED" "$CP_ENABLED" "$WL_PATH" "$CP_PATH" <<'PY'
import os, re, subprocess, sys
from urllib.parse import urljoin, urlparse

site_url = sys.argv[1].rstrip("/")
jar = sys.argv[2]
tmp_dir = sys.argv[3]
fixture_id = sys.argv[4]
fixture_slug = sys.argv[5]
url_mode = sys.argv[6]
wl_enabled = sys.argv[7] == "1"
cp_enabled = sys.argv[8] == "1"
wl_path = "" if sys.argv[9] == "-" else sys.argv[9]
cp_path = "" if sys.argv[10] == "-" else sys.argv[10]

allowed_host = urlparse(site_url).hostname

def norm_path(p):
    p = (p or "/").strip()
    if not p.startswith("/"):
        p = "/" + p
    return p.rstrip("/") + "/"

def fetch_hop_by_hop(start_url, out_body, max_hops=5):
    """Fetch URL hop-by-hop without curl -L; strictly forbid leaving allowlisted host."""
    cur_url = start_url
    hops = []
    hdr_tmp = os.path.join(tmp_dir, "_hop.headers")
    for hop in range(max_hops + 1):
        parsed = urlparse(cur_url)
        assert parsed.hostname == allowed_host, f"SECURITY FAIL: Redirect attempted to leave allowlisted host ({allowed_host}): {cur_url}"
        code = subprocess.check_output(
            ["curl", "-sS", "-D", hdr_tmp, "-c", jar, "-b", jar, "-o", out_body, "-w", "%{http_code}", cur_url],
            timeout=25,
        ).decode().strip()
        with open(hdr_tmp, "r", encoding="utf-8", errors="replace") as hf:
            headers_raw = hf.read()
        hops.append((code, cur_url))
        if code in ("301", "302", "303", "307", "308"):
            loc_match = re.search(r"^location:\s*(.+)$", headers_raw, re.I | re.M)
            assert loc_match, f"Redirect {code} without Location header at {cur_url}"
            next_url = urljoin(cur_url, loc_match.group(1).strip())
            next_host = urlparse(next_url).hostname
            assert next_host == allowed_host, f"SECURITY FAIL: Hop {hop+1} tried to redirect outside allowlist '{allowed_host}' -> '{next_url}'"
            cur_url = next_url
            continue
        return code, cur_url, hops, headers_raw
    raise AssertionError(f"Too many redirects (> {max_hops}) starting from {start_url}: {hops}")

# 1. Add fixture item to cart via hop-by-hop allowlisted request
code, _, _, _ = fetch_hop_by_hop(f"{site_url}/?add-to-cart={fixture_id}", os.path.join(tmp_dir, "add-to-cart.html"))
assert code == "200", f"Add-to-cart did not settle on HTTP 200 (got {code})"

checked_routes = 0
for lang in ("en", "es", "zh"):
    # Switch language cookie via ?lang= and verify 302 + cookie + allowlisted Location
    sw_hdr_file = os.path.join(tmp_dir, f"switch-{lang}.headers")
    sw_code = subprocess.check_output(
        ["curl", "-sS", "-D", sw_hdr_file, "-c", jar, "-b", jar, "-o", "/dev/null", "-w", "%{http_code}", f"{site_url}/?lang={lang}"],
        timeout=25,
    ).decode().strip()
    with open(sw_hdr_file, "r", encoding="utf-8", errors="replace") as hf:
        sw_hdr = hf.read()
    assert sw_code == "302", f"?lang={lang} expected HTTP 302, got {sw_code}"
    assert re.search(rf"set-cookie:\s*cindynow_lang={lang};.*Max-Age=2592000", sw_hdr, re.I), f"?lang={lang} cookie check failed"
    sw_loc = re.search(r"^location:\s*(.+)$", sw_hdr, re.I | re.M)
    assert sw_loc, f"?lang={lang} missing Location header"
    assert urlparse(urljoin(site_url + "/", sw_loc.group(1).strip())).hostname == allowed_host, f"?lang={lang} redirected outside allowlist!"

    prefix = f"/{lang}" if url_mode == "prefix" else ""
    routes = [
        ("home", f"{prefix}/"),
        ("shop", f"{prefix}/shop/"),
        ("product", f"{prefix}/product/{fixture_slug}/"),
        ("cart", f"{prefix}/cart/"),
        ("checkout", f"{prefix}/checkout/"),
    ]
    if wl_enabled and wl_path:
        routes.append(("wishlist", f"{prefix}{wl_path}"))
    if cp_enabled and cp_path:
        routes.append(("compare", f"{prefix}{cp_path}"))

    for rname, rpath in routes:
        out_file = os.path.join(tmp_dir, f"{lang}-{rname}.html")
        code, final_url, hops, _ = fetch_hop_by_hop(f"{site_url}{rpath}", out_file)
        assert code == "200", f"{rpath} ({lang}) returned HTTP {code} (hops={hops})"
        final_path = norm_path(urlparse(final_url).path)
        exp_path = norm_path(rpath)
        assert final_path == exp_path, f"UNEXPECTED REDIRECT on {lang}/{rname}: requested '{exp_path}', landed on '{final_path}' (hops={hops})"

        with open(out_file, "r", encoding="utf-8", errors="replace") as bf:
            html = bf.read()
        assert not re.search(r"Fatal error|Parse error|Warning:|Notice:", html, re.I), f"PHP error rendered on {rpath} ({lang})"

        # Core DOM / Block / Form marker assertions (never rely on HTTP 200 alone!)
        if rname == "shop":
            assert re.search(r'wc-block-product-template|wp-block-woocommerce-product-collection|class="[^"]*\bproducts\b', html), f"Shop DOM missing product collection/loop ({lang})"
            assert fixture_slug in html, f"Shop DOM missing fixture product '{fixture_slug}' ({lang})"
        elif rname == "product":
            assert re.search(r'wc-block-add-to-cart-form|class="[^"]*\bcart\b|name="add-to-cart"', html), f"Product DOM missing add-to-cart form ({lang})"
            assert re.search(r'woocommerce-Price-amount|wc-block-components-product-price', html), f"Product DOM missing price element ({lang})"
        elif rname == "cart":
            assert re.search(r'wp-block-woocommerce-cart|wc-block-cart|woocommerce-cart-form', html), f"Cart DOM missing WooCommerce Cart block/form ({lang})"
        elif rname == "checkout":
            assert re.search(r'wp-block-woocommerce-checkout|wc-block-checkout|name="checkout"', html), f"Checkout DOM missing WooCommerce Checkout block/form ({lang})"
            assert "cp-checkout-header" in html, f"Checkout DOM missing minimal cp-checkout-header ({lang})"
        elif rname == "wishlist":
            assert "data-cp-wishlist-app" in html, f"Wishlist DOM missing [data-cp-wishlist-app] ({lang})"
            assert '"wishlistIds"' not in html, f"CACHE LEAK FAIL: Private wishlistIds found in public HTML on {lang}/wishlist"
        elif rname == "compare":
            assert "data-cp-compare-app" in html, f"Compare DOM missing [data-cp-compare-app] ({lang})"
        checked_routes += 1

    # Store API cart check in active language
    cart_raw = subprocess.check_output(
        ["curl", "-sS", "-c", jar, "-b", jar, f"{site_url}/wp-json/wc/store/v1/cart"],
        timeout=25,
    ).decode("utf-8", errors="replace")
    with open(os.path.join(tmp_dir, f"cart-{lang}.json"), "w", encoding="utf-8") as cf:
        cf.write(cart_raw)

print(f"  PASS: Hop-by-hop domain/path redirect verification & core DOM markers verified across {checked_routes} live renders ({url_mode} mode, 0 PHP errors, 0 off-domain hops)")
PY

for lang in en es zh; do
  python3 - "$QA_TMP_DIR/cart-${lang}.json" "$lang" "$FIXTURE_ID" "$FIXTURE_ES_NAME" "$FIXTURE_ZH_NAME" <<'PY'
import json, sys
with open(sys.argv[1], "r", encoding="utf-8") as f:
    d = json.load(f)
lang = sys.argv[2]
fixture_id = int(sys.argv[3])
es_name = sys.argv[4]
zh_name = sys.argv[5]
assert d["items_count"] == 1 and d["items"][0]["id"] == fixture_id, f"Cart broken on {lang}: {d}"
if lang == "es":
    assert es_name in d["items"][0]["name"], f"Expected ES name '{es_name}', got '{d['items'][0]['name']}'"
elif lang == "zh":
    assert zh_name in d["items"][0]["name"], f"Expected ZH name '{zh_name}', got '{d['items'][0]['name']}'"
PY
done
echo "  PASS: Store API cart persistence & localized product names verified across EN/ES/ZH"

# Gate 9 & 10: XML-parsed Sharded Sitemaps, Zero Nested Indexes, Accessibility & Dual-Mode SEO
SITEMAP_XML="$(curl -sS "${SITE_URL}/cozy-sitemap.xml")"
printf '%s\n' "$SITEMAP_XML" > "$QA_TMP_DIR/cozy-sitemap.xml"

python3 - "$SITE_URL" "$QA_TMP_DIR" "$URL_MODE" "$YOAST_ACTIVE" "$FIXTURE_SLUG" <<'PY'
import os, re, subprocess, sys, xml.etree.ElementTree as ET

site_url = sys.argv[1].rstrip("/")
tmp_dir = sys.argv[2]
url_mode = sys.argv[3]
yoast_active = sys.argv[4] == "1"
fixture_slug = sys.argv[5]

SM_NS = "{http://www.sitemaps.org/schemas/sitemap/0.9}"
XHTML_NS = "{http://www.w3.org/1999/xhtml}"

def fetch_xml(url):
    data = subprocess.check_output(["curl", "-fsS", url], timeout=25)
    root = ET.fromstring(data)
    return root, data

# 1. Parse /cozy-sitemap.xml as strict XML <sitemapindex>
with open(os.path.join(tmp_dir, "cozy-sitemap.xml"), "rb") as f:
    cozy_root = ET.fromstring(f.read())
assert cozy_root.tag == f"{SM_NS}sitemapindex", f"/cozy-sitemap.xml root must be <sitemapindex>, got {cozy_root.tag}"

shard_locs = [el.find(f"{SM_NS}loc").text.strip() for el in cozy_root.findall(f"{SM_NS}sitemap") if el.find(f"{SM_NS}loc") is not None]
assert len(shard_locs) > 0, "/cozy-sitemap.xml returned 0 shard entries"

per_lang_urls = {}
for sloc in shard_locs:
    # Verify flat sharded naming (NEVER nested /cozy-sitemap-{lang}.xml)
    m = re.search(r"/cozy-sitemap-(en|es|zh|default)-(core|product|page|post|product_cat|product_tag)-(\d+)\.xml$", sloc)
    assert m, f"Non-sharded or invalid sitemap loc in /cozy-sitemap.xml: {sloc}"
    slang = m.group(1)
    if url_mode == "prefix":
        assert slang in ("en", "es", "zh"), f"Unexpected shard lang '{slang}' in prefix mode: {sloc}"
    else:
        assert slang == "default", f"Cookie mode must not emit language shard '{slang}': {sloc}"

    # Fetch each concrete shard and verify it is a leaf <urlset> (ZERO nested <sitemapindex>)
    sroot, _ = fetch_xml(sloc)
    assert sroot.tag == f"{SM_NS}urlset", f"Nested sitemapindex forbidden! Shard {sloc} had root {sroot.tag}"

    bucket = per_lang_urls.setdefault(slang, [])
    for url_el in sroot.findall(f"{SM_NS}url"):
        loc_el = url_el.find(f"{SM_NS}loc")
        assert loc_el is not None and loc_el.text, f"Empty <loc> in {sloc}"
        loc = loc_el.text.strip()
        bucket.append(loc)
        links = url_el.findall(f"{XHTML_NS}link")
        if url_mode == "prefix":
            assert f"/{slang}/" in loc, f"Prefix-mode URL missing /{slang}/ in {sloc}: {loc}"
            hl_vals = {l.attrib.get("hreflang") for l in links}
            assert {"en", "es", "zh-Hans", "x-default"}.issubset(hl_vals), f"Incomplete hreflang links in {sloc}: {hl_vals}"
        else:
            assert not re.search(r"/(en|es|zh)(/|$)", loc), f"Cookie-mode sitemap emitted fake language URL: {loc}"
            assert len(links) == 0, f"Cookie-mode sitemap must not emit fake hreflang alternates: {loc}"

# Verify deduplication within each language & shard completeness (fixture product present!)
for slang, urls in per_lang_urls.items():
    assert len(urls) == len(set(urls)), f"Duplicate URLs found across {slang} sitemap shards!"
    assert any(f"/product/{fixture_slug}/" in u for u in urls), f"Fixture product missing from {slang} sitemap shards!"
if url_mode == "prefix":
    assert set(per_lang_urls.keys()) == {"en", "es", "zh"}, f"Expected en/es/zh shard sets, got {set(per_lang_urls.keys())}"
    assert len(per_lang_urls["en"]) == len(per_lang_urls["es"]) == len(per_lang_urls["zh"]), "EN/ES/ZH sitemap URL counts diverged"

# 2. If Yoast SEO is active, verify /sitemap_index.xml XML structure (flat shards in prefix mode, zero fake language shards in cookie mode)
if yoast_active:
    yroot, yraw = fetch_xml(f"{site_url}/sitemap_index.xml")
    with open(os.path.join(tmp_dir, "sitemap_index.xml"), "wb") as f:
        f.write(yraw)
    assert yroot.tag == f"{SM_NS}sitemapindex", f"Yoast /sitemap_index.xml invalid root {yroot.tag}"
    ylocs = [el.find(f"{SM_NS}loc").text.strip() for el in yroot.findall(f"{SM_NS}sitemap") if el.find(f"{SM_NS}loc") is not None]
    cozy_in_yoast = [u for u in ylocs if "/cozy-sitemap" in u]
    if url_mode == "prefix":
        assert set(shard_locs).issubset(set(cozy_in_yoast)), f"Yoast /sitemap_index.xml missing flat Cozy shards: {set(shard_locs) - set(cozy_in_yoast)}"
        assert not any(re.search(r"/cozy-sitemap-(en|es|zh)\.xml$", u) for u in cozy_in_yoast), "Legacy non-sharded sitemap must not be nested in Yoast index"
    else:
        assert len(cozy_in_yoast) == 0, f"Cookie mode must not inject Cozy language sitemaps into Yoast index: {cozy_in_yoast}"

print(f"  PASS: XML-parsed flat sharded sitemaps verified ({len(shard_locs)} shards, 0 nested indexes, 0 duplicates, url_mode={url_mode}, yoast={yoast_active})")
PY

python3 - "$QA_TMP_DIR" "$WL_ENABLED" "$CP_ENABLED" "$WL_PATH" "$URL_MODE" <<'PY'
import json as _json, os, re, sys

tmp_dir = sys.argv[1]
wl_enabled = sys.argv[2] == "1"
cp_enabled = sys.argv[3] == "1"
wl_path = "" if sys.argv[4] == "-" else sys.argv[4]
url_mode = sys.argv[5]

for lang in ["en", "es", "zh"]:
    for rname in ["home", "shop", "product", "cart", "checkout"]:
        with open(os.path.join(tmp_dir, f"{lang}-{rname}.html")) as f:
            html = f.read()
        assert re.search(r'<html[^>]+lang="[^"]+"', html), f"Missing html lang on {lang}/{rname}"
        assert 'name="viewport"' in html, f"Missing viewport meta on {lang}/{rname}"
        assert "<header" in html and "<main" in html and "<footer" in html, f"Missing HTML5 landmarks on {lang}/{rname}"
        if wl_enabled:
            assert "assets/css/wishlist.css" in html and "assets/js/wishlist.js" in html, f"Missing wishlist isolated assets on {lang}/{rname}"
        else:
            assert "assets/css/wishlist.css" not in html and "assets/js/wishlist.js" not in html, f"Wishlist assets leaked while disabled on {lang}/{rname}"
        if cp_enabled:
            assert "assets/css/compare.css" in html and "assets/js/compare.js" in html, f"Missing compare isolated assets on {lang}/{rname}"
        else:
            assert "assets/css/compare.css" not in html and "assets/js/compare.js" not in html, f"Compare assets leaked while disabled on {lang}/{rname}"
        if rname in ("home", "shop", "product"):
            h1s = re.findall(r"<h1\b", html)
            assert len(h1s) == 1, f"Expected exactly 1 <h1> on {lang}/{rname}, found {len(h1s)}"
            canonicals = re.findall(r'<link\b[^>]*\brel=["\']canonical["\'][^>]*>', html, re.I)
            assert len(canonicals) == 1, f"Expected strictly 1 <link rel=canonical> on {lang}/{rname}, found {len(canonicals)}: {canonicals}"
            if url_mode == "prefix":
                assert 'hreflang="en"' in html and 'hreflang="es"' in html and 'hreflang="zh-Hans"' in html and 'hreflang="x-default"' in html, f"Missing hreflang on {lang}/{rname}"
                assert re.search(rf'href="https://[^"]+/{lang}/', canonicals[0]), f"Canonical not localized to /{lang}/ on {lang}/{rname}: {canonicals[0]}"
            else:
                hl_links = re.findall(r'<link\b[^>]*\brel=["\']alternate["\'][^>]*\bhreflang=', html, re.I)
                assert len(hl_links) == 0, f"Cookie mode must not emit fake <link rel=alternate hreflang> on {lang}/{rname}: {hl_links}"
                assert not re.search(r'href="https://[^"]+/(en|es|zh)/', canonicals[0]), f"Cookie mode canonical must not contain language prefix on {lang}/{rname}: {canonicals[0]}"
            assert re.search(r'<meta\s+name="description"\s+content="[^"]+"', html), f"Missing meta description on {lang}/{rname}"
            if wl_enabled and wl_path:
                expected_wl_href = f'/{lang}{wl_path}' if url_mode == "prefix" else wl_path
                assert 'cp-core-header-wishlist' in html and expected_wl_href in html, f"Missing header wishlist entry ({expected_wl_href}) on {lang}/{rname}"
            else:
                assert 'cp-core-header-wishlist' not in html, f"Header wishlist entry should be hidden when wishlist disabled or unbound ({lang}/{rname})"
        if rname == "product" and lang == "zh":
            if wl_enabled:
                assert '加入收藏' in html, "Product actions missing ZH wishlist label"
            else:
                assert 'cp-core-wishlist-toggle' not in html, "Wishlist button leaked on product page while disabled"
            if cp_enabled:
                assert '加入对比' in html, "Product actions missing ZH compare label"
            else:
                assert 'cp-core-compare-toggle' not in html, "Compare button leaked on product page while disabled"
        if rname == "product" and lang == "es":
            if wl_enabled:
                assert 'Añadir a Favoritos' in html or 'A\\u00f1adir a Favoritos' in html, "Product actions missing ES wishlist label"
        if rname in ("home", "product") and url_mode == "prefix":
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
print(f"  PASS: Accessibility (landmarks, single H1, img alt, ARIA), single Canonical (0 duplicates) & Multilingual SEO verified ({url_mode} mode)")
PY

# Gate 10b: Commerce Core Plugin Multilingual Wishlist & Compare REST APIs + Page <h1> Titles
if [[ "$WL_ENABLED" -eq 1 ]]; then
  WL_ZH="$(curl -sS "${SITE_URL}/wp-json/commerce-core/v1/wishlist?ids=${FIXTURE_ID}&lang=zh")"
  WL_ES="$(curl -sS "${SITE_URL}/wp-json/commerce-core/v1/wishlist?ids=${FIXTURE_ID}&lang=es")"
  python3 - "$WL_ZH" "$WL_ES" "$FIXTURE_ES_NAME" "$FIXTURE_ZH_NAME" "$URL_MODE" <<'PY'
import json, sys
wz, we = [json.loads(a) for a in sys.argv[1:3]]
es_name, zh_name, url_mode = sys.argv[3:6]
assert wz.get("items") and zh_name in wz["items"][0]["name"], f"ZH wishlist REST not localized: {wz}"
assert we.get("items") and es_name in we["items"][0]["name"], f"ES wishlist REST not localized: {we}"
if url_mode == "prefix":
    assert "/zh/product/" in wz["items"][0]["permalink"], f"ZH wishlist permalink missing /zh/: {wz}"
    assert "/es/product/" in we["items"][0]["permalink"], f"ES wishlist permalink missing /es/: {we}"
PY
  if [[ "$WL_PATH" != "-" && "$URL_MODE" == "prefix" ]]; then
    for pair in "es:Mis Favoritos" "zh:我的收藏夹"; do
      plang="${pair%%:*}"
      expected="${pair#*:}"
      python3 - "$QA_TMP_DIR/${plang}-wishlist.html" "/${plang}${WL_PATH}" "$expected" <<'PY'
import re, sys
with open(sys.argv[1], "r", encoding="utf-8", errors="replace") as f:
    html = f.read()
path, exp = sys.argv[2:4]
m = re.search(r"<h1\b[^>]*>(.*?)</h1>", html, re.S | re.I)
h1 = re.sub(r"<[^>]+>", "", m.group(1)).strip() if m else ""
assert h1 == exp, f"{path}: expected <h1> '{exp}', got '{h1}'"
PY
    done
  fi
  echo "  PASS: Commerce Core Wishlist REST API & bound page <h1> titles verified across ES/ZH"
else
  WL_CODE="$(curl -sS -o /dev/null -w '%{http_code}' "${SITE_URL}/wp-json/commerce-core/v1/wishlist?ids=${FIXTURE_ID}")"
  test "$WL_CODE" = "404" || { echo "FAIL: Disabled wishlist REST route returned HTTP ${WL_CODE} (expected 404)"; exit 1; }
  echo "  PASS: Disabled Wishlist REST endpoint properly absent (HTTP 404)"
fi

if [[ "$CP_ENABLED" -eq 1 ]]; then
  CP_ZH="$(curl -sS "${SITE_URL}/wp-json/commerce-core/v1/compare?ids=${FIXTURE_ID}&lang=zh")"
  CP_ES="$(curl -sS "${SITE_URL}/wp-json/commerce-core/v1/compare?ids=${FIXTURE_ID}&lang=es")"
  python3 - "$CP_ZH" "$CP_ES" "$FIXTURE_ES_NAME" "$FIXTURE_ZH_NAME" "$URL_MODE" <<'PY'
import json, sys
cz, ce = [json.loads(a) for a in sys.argv[1:3]]
es_name, zh_name, url_mode = sys.argv[3:6]
assert cz.get("items") and zh_name in cz["items"][0]["name"], f"ZH compare REST not localized: {cz}"
assert ce.get("items") and es_name in ce["items"][0]["name"], f"ES compare REST not localized: {ce}"
if url_mode == "prefix":
    assert "/zh/product/" in cz["items"][0]["permalink"], f"ZH compare permalink missing /zh/: {cz}"
    assert "/es/product/" in ce["items"][0]["permalink"], f"ES compare permalink missing /es/: {ce}"
PY
  if [[ "$CP_PATH" != "-" && "$URL_MODE" == "prefix" ]]; then
    for pair in "es:Comparar Productos" "zh:商品对比"; do
      plang="${pair%%:*}"
      expected="${pair#*:}"
      python3 - "$QA_TMP_DIR/${plang}-compare.html" "/${plang}${CP_PATH}" "$expected" <<'PY'
import re, sys
with open(sys.argv[1], "r", encoding="utf-8", errors="replace") as f:
    html = f.read()
path, exp = sys.argv[2:4]
m = re.search(r"<h1\b[^>]*>(.*?)</h1>", html, re.S | re.I)
h1 = re.sub(r"<[^>]+>", "", m.group(1)).strip() if m else ""
assert h1 == exp, f"{path}: expected <h1> '{exp}', got '{h1}'"
PY
    done
  fi
  echo "  PASS: Commerce Core Compare REST API & bound page <h1> titles verified across ES/ZH"
else
  CP_CODE="$(curl -sS -o /dev/null -w '%{http_code}' "${SITE_URL}/wp-json/commerce-core/v1/compare?ids=${FIXTURE_ID}")"
  test "$CP_CODE" = "404" || { echo "FAIL: Disabled compare REST route returned HTTP ${CP_CODE} (expected 404)"; exit 1; }
  echo "  PASS: Disabled Compare REST endpoint properly absent (HTTP 404)"
fi

echo ""
echo "=== [Section 4] Honest QA Coverage Matrix & Scope Notice ==="
echo "  PASS       : [Section 1] Static Checks (PHP/Shell lint, theme.json v3, WCAG AA, 12-module DAG, legacy scan)"
echo "  PASS       : [Section 2] Unit & Integration Suite (10 Node.js controller unit tests + WP-CLI PHP integration tests)"
echo "  PASS       : [Section 3] Live HTTP & DOM Assertions (hop-by-hop host/path check, DOM markers, Store API, Sitemaps, SEO)"
echo "  NOT TESTED : Real browser visual/responsive rendering, click/hover/focus UX, cross-tab storage, live browser history back/forward (待独立浏览器 QA 验收)"
echo "================================================================"
echo " ALL AUTOMATED SERVER QA GATES PASSED!"
echo "================================================================"
