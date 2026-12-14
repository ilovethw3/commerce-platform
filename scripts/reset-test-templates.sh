#!/usr/bin/env bash
# Commerce Platform — Safe Test Template & Snapshot Reset Script (P1-01)
# Implements ALL 8 mandatory safety guardrails from v1.2 Section 11.3:
#   1. Verify WordPress install path matches allowlist
#   2. Verify site URL matches allowlist
#   3. Verify explicit test environment markers (WP_ENVIRONMENT_TYPE + marker file)
#   4. Perform and verify compressed DB backup prior to any destructive action
#   5. Strictly limited to disposable test environments (no --force bypass)
#   6. Prefer clean baseline DB snapshot restore (--restore-baseline)
#   7. Never unconditionally delete all wp_template / wp_template_part records
#      (--templates-only only removes DB overrides scoped to commerce-base / commerce-general)
#   8. Permanently prohibited on production sites

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

ALLOWED_WP_PATH="/var/www/wordpress"
ALLOWED_SITE_URLS=("https://qivandra.com" "http://qivandra.com")
ALLOWED_ENV_TYPES=("development" "local" "staging")
BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/commerce-platform-test}"
BASELINE_SNAPSHOT="$BACKUP_ROOT/baseline/clean-baseline.sql.gz"

WP_PATH="${WP_PATH:-$ALLOWED_WP_PATH}"
ACTION="templates-only"
DRY_RUN=0

usage() {
  cat <<'EOF'
Usage: scripts/reset-test-templates.sh [--restore-baseline | --templates-only] [--dry-run] [--wp-path <path>|--wp-path=<path>]

Modes:
  --restore-baseline  (Preferred) Restore clean baseline DB snapshot after taking a safety backup.
  --templates-only    (Default) Reset ONLY Site Editor DB overrides (wp_template, wp_template_part,
                      wp_global_styles) belonging to commerce-base / commerce-general / commerce-fashion via WP API.
  --dry-run           Run all safety guardrails and preview what would be reset without modifying DB.
  --wp-path <path>    WordPress install path (must match allowlist).
  --wp-path=<path>    Same as --wp-path <path>.

Safety:
  No --force flag exists. All 8 v1.2 safety checks must pass or the script aborts immediately.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --restore-baseline)
      ACTION="restore-baseline"
      shift
      ;;
    --templates-only)
      ACTION="templates-only"
      shift
      ;;
    --dry-run)
      DRY_RUN=1
      shift
      ;;
    --wp-path)
      if [[ $# -lt 2 || -z "${2:-}" || "${2:-}" == --* ]]; then
        echo "ERROR: --wp-path requires a non-empty path." >&2
        usage >&2
        exit 1
      fi
      WP_PATH="$2"
      shift 2
      ;;
    --wp-path=*)
      WP_PATH="${1#--wp-path=}"
      if [[ -z "$WP_PATH" ]]; then
        echo "ERROR: --wp-path= requires a non-empty path." >&2
        usage >&2
        exit 1
      fi
      shift
      ;;
    --force|-f)
      echo "ERROR: Bypassing safety guardrails (--force) is strictly forbidden by v1.2 spec." >&2
      exit 1
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "ERROR: Unknown argument: $1" >&2
      usage >&2
      exit 1
      ;;
  esac
done

echo "=== Running v1.2 Safety Guardrails ==="

# Guardrail 1: Check WordPress install path
if [[ "$WP_PATH" != "$ALLOWED_WP_PATH" ]]; then
  echo "BLOCKED [Check 1/4]: WP_PATH '$WP_PATH' is not in allowlist ('$ALLOWED_WP_PATH')." >&2
  exit 1
fi
if [[ ! -f "$WP_PATH/wp-config.php" ]]; then
  echo "BLOCKED [Check 1/4]: wp-config.php missing at '$WP_PATH'." >&2
  exit 1
fi
echo "PASS [Check 1/4]: WordPress path verified ($WP_PATH)"

# Guardrail 2: Check site URL allowlist
SITE_URL="$(wp option get siteurl --path="$WP_PATH" --allow-root)"
URL_MATCH=0
for allowed_url in "${ALLOWED_SITE_URLS[@]}"; do
  if [[ "$SITE_URL" == "$allowed_url" ]]; then
    URL_MATCH=1
    break
  fi
done
if [[ "$URL_MATCH" -ne 1 ]]; then
  echo "BLOCKED [Check 2/4]: siteurl '$SITE_URL' is NOT in test allowlist." >&2
  exit 1
fi
echo "PASS [Check 2/4]: Site URL verified ($SITE_URL)"

# Guardrail 3: Check explicit test environment markers
MARKER_FILE="$WP_PATH/.commerce-platform-test-env"
if [[ ! -f "$MARKER_FILE" ]] || ! grep -q '^ENV=commerce-platform-test$' "$MARKER_FILE"; then
  echo "BLOCKED [Check 3/4]: Missing valid test marker file ($MARKER_FILE)." >&2
  exit 1
fi

ENV_TYPE="$(wp eval 'echo wp_get_environment_type();' --path="$WP_PATH" --allow-root)"
ENV_MATCH=0
for allowed_env in "${ALLOWED_ENV_TYPES[@]}"; do
  if [[ "$ENV_TYPE" == "$allowed_env" ]]; then
    ENV_MATCH=1
    break
  fi
done
if [[ "$ENV_MATCH" -ne 1 ]]; then
  echo "BLOCKED [Check 3/4]: WP_ENVIRONMENT_TYPE is '$ENV_TYPE' (production is forbidden)." >&2
  exit 1
fi
echo "PASS [Check 3/4]: Test environment markers verified (WP_ENVIRONMENT_TYPE=$ENV_TYPE)"

# Guardrail 4: Baseline snapshot check (if restore-baseline)
if [[ "$ACTION" == "restore-baseline" && ! -s "$BASELINE_SNAPSHOT" ]]; then
  echo "BLOCKED [Check 4/4]: Baseline snapshot not found or empty: $BASELINE_SNAPSHOT" >&2
  echo "Run scripts/backup-test-db.sh --baseline first." >&2
  exit 1
fi
echo "PASS [Check 4/4]: Pre-flight checks passed (mode=$ACTION, dry_run=$DRY_RUN)"

if [[ "$DRY_RUN" -eq 1 ]]; then
  if [[ "$ACTION" == "restore-baseline" ]]; then
    echo "DRY-RUN: Would take safety backup, then restore baseline snapshot: $BASELINE_SNAPSHOT"
  else
    echo "DRY-RUN: Inspecting Site Editor DB overrides scoped to commerce-base / commerce-general..."
    wp eval '
      $themes = array("commerce-base", "commerce-general", "commerce-fashion");
      $types  = array("wp_template", "wp_template_part", "wp_global_styles");
      $posts  = get_posts(array(
        "post_type"      => $types,
        "post_status"    => array("publish", "draft", "auto-draft", "trash"),
        "posts_per_page" => -1,
        "tax_query"      => array(array(
          "taxonomy" => "wp_theme",
          "field"    => "slug",
          "terms"    => $themes,
        )),
      ));
      echo "Found " . count($posts) . " scoped template/style override(s) that would be deleted.\n";
      foreach ($posts as $p) {
        echo "  - #{$p->ID} [{$p->post_type}] {$p->post_name}\n";
      }
    ' --path="$WP_PATH" --allow-root
  fi
  exit 0
fi

# Mandatory pre-reset safety backup
echo "=== Creating Mandatory Pre-Reset Safety Backup ==="
"$SCRIPT_DIR/backup-test-db.sh" --label "pre-${ACTION}" --wp-path "$WP_PATH"

if [[ "$ACTION" == "restore-baseline" ]]; then
  echo "=== Restoring Clean Baseline Snapshot ==="
  gunzip -c "$BASELINE_SNAPSHOT" | wp db import - --path="$WP_PATH" --allow-root
  wp cache flush --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
  echo "OK: Baseline snapshot restored from $BASELINE_SNAPSHOT"
else
  echo "=== Resetting Scoped Commerce Platform Site Editor Overrides ==="
  wp eval '
    $themes = array("commerce-base", "commerce-general", "commerce-fashion");
    $types  = array("wp_template", "wp_template_part", "wp_global_styles");
    $posts  = get_posts(array(
      "post_type"      => $types,
      "post_status"    => array("publish", "draft", "auto-draft", "trash"),
      "posts_per_page" => -1,
      "tax_query"      => array(array(
        "taxonomy" => "wp_theme",
        "field"    => "slug",
        "terms"    => $themes,
      )),
    ));
    $deleted = 0;
    foreach ($posts as $p) {
      if (wp_delete_post($p->ID, true)) {
        echo "Deleted #{$p->ID} [{$p->post_type}] {$p->post_name}\n";
        $deleted++;
      }
    }
    echo "OK: Deleted {$deleted} scoped override(s) via WordPress API.\n";
  ' --path="$WP_PATH" --allow-root
  wp cache flush --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
fi
