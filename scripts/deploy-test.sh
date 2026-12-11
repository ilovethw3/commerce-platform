#!/usr/bin/env bash
# Commerce Platform — Git Commit Deployment Script for Test Site (P1-01)
# Enforces Git Commit as the single source of truth via `git archive`.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

ALLOWED_WP_PATH="/var/www/wordpress"
ALLOWED_SITE_URLS=("https://qivandra.com" "http://qivandra.com")
WP_PATH="${WP_PATH:-$ALLOWED_WP_PATH}"
COMMIT_REF=""
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"

usage() {
  cat <<'EOF'
Usage: scripts/deploy-test.sh [--commit <git-ref>] [--wp-path <path>]

Deploys committed themes (commerce-base, commerce-general) and plugin
(cozy-multi-language) from a specific Git Commit to the designated test site.

Rules:
  - When --commit is omitted, working tree MUST be clean and HEAD is deployed.
  - Files are always exported via `git archive <commit>`, never from uncommitted files.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --commit)
      COMMIT_REF="${2:-}"
      shift 2
      ;;
    --wp-path)
      WP_PATH="${2:-}"
      shift 2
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

# 1. Verify target is the designated test site
if [[ "$WP_PATH" != "$ALLOWED_WP_PATH" ]]; then
  echo "ERROR: Refusing to deploy to non-allowlisted path: $WP_PATH (expected $ALLOWED_WP_PATH)" >&2
  exit 1
fi

if [[ ! -f "$WP_PATH/wp-config.php" || ! -f "$WP_PATH/.commerce-platform-test-env" ]]; then
  echo "ERROR: Test environment marker missing at $WP_PATH (.commerce-platform-test-env)" >&2
  exit 1
fi

CURRENT_URL="$(wp option get siteurl --path="$WP_PATH" --allow-root)"
URL_OK=0
for allowed in "${ALLOWED_SITE_URLS[@]}"; do
  if [[ "$CURRENT_URL" == "$allowed" ]]; then
    URL_OK=1
    break
  fi
done
if [[ "$URL_OK" -ne 1 ]]; then
  echo "ERROR: Site URL '$CURRENT_URL' is not in the test allowlist." >&2
  exit 1
fi

# 2. Enforce Git single source of truth
cd "$REPO_ROOT"
if [[ -z "$COMMIT_REF" ]]; then
  if [[ -n "$(git status --porcelain)" ]]; then
    echo "ERROR: Git working tree has uncommitted changes." >&2
    echo "Commit your changes first (or pass --commit <hash> to deploy an existing commit)." >&2
    exit 1
  fi
  COMMIT_REF="HEAD"
fi

COMMIT_HASH="$(git rev-parse --verify "${COMMIT_REF}^{commit}")"
COMMIT_SHORT="$(git rev-parse --short "$COMMIT_HASH")"
echo "=== Deploying Commerce Platform commit ${COMMIT_SHORT} (${COMMIT_HASH}) -> ${WP_PATH} ==="

# 3. Export clean commit snapshot via git archive
STAGING_DIR="$(mktemp -d /tmp/cp-deploy-XXXXXX)"
trap 'rm -rf "$STAGING_DIR"' EXIT
git archive "$COMMIT_HASH" | tar -x -C "$STAGING_DIR"

DEPLOYED_ITEMS=()

# 4. Sync themes if present in this commit
for theme_slug in commerce-base commerce-general commerce-fashion; do
  if [[ -d "$STAGING_DIR/themes/$theme_slug" ]]; then
    mkdir -p "$WP_PATH/wp-content/themes/$theme_slug"
    rsync -a --delete "$STAGING_DIR/themes/$theme_slug/" "$WP_PATH/wp-content/themes/$theme_slug/"
    chown -R "$WEB_USER:$WEB_GROUP" "$WP_PATH/wp-content/themes/$theme_slug"
    DEPLOYED_ITEMS+=("theme:$theme_slug")
    echo "OK: Synced theme -> $theme_slug"
  fi
done

# 5. Sync Cozy Multi-Language plugin if present in this commit
if [[ -d "$STAGING_DIR/plugins/cozy-multi-language" ]]; then
  # Guard against duplicate legacy cindynow-multilang plugin causing function redeclaration
  if wp plugin is-installed cindynow-multilang --path="$WP_PATH" --allow-root 2>/dev/null; then
    wp plugin deactivate cindynow-multilang --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
    rm -rf "$WP_PATH/wp-content/plugins/cindynow-multilang"
    echo "INFO: Removed legacy cindynow-multilang folder to prevent duplicate declaration"
  fi

  mkdir -p "$WP_PATH/wp-content/plugins/cozy-multi-language"
  rsync -a --delete "$STAGING_DIR/plugins/cozy-multi-language/" "$WP_PATH/wp-content/plugins/cozy-multi-language/"
  chown -R "$WEB_USER:$WEB_GROUP" "$WP_PATH/wp-content/plugins/cozy-multi-language"

  if ! wp plugin is-active cozy-multi-language --path="$WP_PATH" --allow-root 2>/dev/null; then
    wp plugin activate cozy-multi-language --path="$WP_PATH" --allow-root
  fi
  DEPLOYED_ITEMS+=("plugin:cozy-multi-language")
  echo "OK: Synced & verified active plugin -> cozy-multi-language"
fi

# 5b. Sync Commerce Core plugin if present in this commit
if [[ -d "$STAGING_DIR/plugins/commerce-core" ]]; then
  mkdir -p "$WP_PATH/wp-content/plugins/commerce-core"
  rsync -a --delete "$STAGING_DIR/plugins/commerce-core/" "$WP_PATH/wp-content/plugins/commerce-core/"
  chown -R "$WEB_USER:$WEB_GROUP" "$WP_PATH/wp-content/plugins/commerce-core"

  if ! wp plugin is-active commerce-core --path="$WP_PATH" --allow-root 2>/dev/null; then
    wp plugin activate commerce-core --path="$WP_PATH" --allow-root
  fi
  DEPLOYED_ITEMS+=("plugin:commerce-core")
  echo "OK: Synced & verified active plugin -> commerce-core"
fi

if [[ "${#DEPLOYED_ITEMS[@]}" -eq 0 ]]; then
  echo "WARN: Commit ${COMMIT_SHORT} contains no themes/ or plugins/ directories to deploy."
fi

# 6. Record deployed commit & flush caches
cat > "$WP_PATH/.commerce-platform-deployed-commit" <<EOF
COMMIT=${COMMIT_HASH}
DEPLOYED_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
ITEMS=${DEPLOYED_ITEMS[*]:-none}
EOF
chown "$WEB_USER:$WEB_GROUP" "$WP_PATH/.commerce-platform-deployed-commit"
chmod 644 "$WP_PATH/.commerce-platform-deployed-commit"

wp cache flush --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
wp eval '
  foreach (array("commerce-base", "commerce-general", "commerce-fashion", get_stylesheet(), get_template()) as $slug) {
    $t = wp_get_theme($slug);
    if ($t->exists() && method_exists($t, "delete_pattern_cache")) {
      $t->delete_pattern_cache();
    }
  }
' --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
wp rewrite flush --hard --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true

echo "=== Deployment Summary ==="
cat "$WP_PATH/.commerce-platform-deployed-commit"
wp theme list --fields=name,status,version --path="$WP_PATH" --allow-root
wp plugin list --fields=name,status,version --path="$WP_PATH" --allow-root
