#!/usr/bin/env bash
# Commerce Platform — Git Commit Deployment Script for Test Site (v2.1.0 hardened)
# Enforces Git Commit as the single source of truth via `git archive`, strict
# 5-module parity, flock concurrency protection, and automatic rollback on failure.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

ALLOWED_WP_PATH="/var/www/wordpress"
ALLOWED_SITE_URLS=("https://qivandra.com" "http://qivandra.com")
WP_PATH="${WP_PATH:-$ALLOWED_WP_PATH}"
COMMIT_REF=""
WEB_USER="${WEB_USER:-www-data}"
WEB_GROUP="${WEB_GROUP:-www-data}"
LOCK_FILE="${DEPLOY_LOCK_FILE:-/tmp/cp-deploy-test.lock}"

# Strictly scoped 5 controlled modules managed by this repository
CONTROLLED_THEMES=("commerce-base" "commerce-general" "commerce-fashion")
CONTROLLED_PLUGINS=("cozy-multi-language" "commerce-core")
# Out-of-manifest legacy directories that conflict with controlled modules;
# NEVER auto-deleted — deployment aborts with an explicit operator error.
CONFLICTING_LEGACY_PLUGINS=("cindynow-multilang")

usage() {
  cat <<'EOF'
Usage: scripts/deploy-test.sh [--commit <git-ref> | --commit=<git-ref>] [--wp-path <path> | --wp-path=<path>]

Deploys the 5 controlled modules (themes: commerce-base, commerce-general,
commerce-fashion; plugins: cozy-multi-language, commerce-core) from a committed
Git revision to the allowlisted test site.

Rules:
  - When --commit is omitted, working tree MUST be clean and HEAD is deployed.
  - Files are always exported via `git archive <commit>`, never from uncommitted files.
  - Uses flock to prevent concurrent deployments.
  - Backs up current controlled modules + active theme/plugin states and rolls back
    automatically if sync, activation, or parity verification fails.
  - Never auto-deletes third-party or out-of-manifest directories (aborts on conflict).
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --commit)
      if [[ $# -lt 2 || -z "${2:-}" || "${2:-}" == --* ]]; then
        echo "ERROR: --commit requires a git ref argument." >&2
        usage >&2
        exit 1
      fi
      COMMIT_REF="$2"
      shift 2
      ;;
    --commit=*)
      COMMIT_REF="${1#--commit=}"
      if [[ -z "$COMMIT_REF" ]]; then
        echo "ERROR: --commit= requires a non-empty git ref." >&2
        usage >&2
        exit 1
      fi
      shift
      ;;
    --wp-path)
      if [[ $# -lt 2 || -z "${2:-}" || "${2:-}" == --* ]]; then
        echo "ERROR: --wp-path requires a path argument." >&2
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

# 1. Acquire exclusive flock to prevent concurrent deployments
exec 9>"$LOCK_FILE"
if ! flock -n 9; then
  echo "ERROR: Another deployment is already running (lock held: $LOCK_FILE)." >&2
  exit 1
fi

# 2. Verify target is the allowlisted test site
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

# 3. Guard against out-of-manifest conflicting directories (abort, NEVER auto-delete)
for legacy_dir in "${CONFLICTING_LEGACY_PLUGINS[@]}"; do
  if [[ -e "$WP_PATH/wp-content/plugins/$legacy_dir" ]]; then
    echo "ERROR: Conflicting out-of-manifest plugin directory detected: $WP_PATH/wp-content/plugins/$legacy_dir" >&2
    echo "Refusing to auto-delete out-of-manifest directories. Inspect and remove/archive it manually before deploying." >&2
    exit 1
  fi
done

# 4. Enforce Git single source of truth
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

# 5. Create isolated staging + pre-deploy rollback workspace
WORK_DIR="$(mktemp -d /tmp/cp-deploy-XXXXXX)"
EXPORT_DIR="$WORK_DIR/export"
BACKUP_DIR="$WORK_DIR/backup"
mkdir -p "$EXPORT_DIR" "$BACKUP_DIR/themes" "$BACKUP_DIR/plugins" "$BACKUP_DIR/meta"

DEPLOY_MUTATING=0
DEPLOY_SUCCEEDED=0

declare -A ORIG_THEME_EXISTED=()
declare -A ORIG_PLUGIN_EXISTED=()
declare -A ORIG_PLUGIN_ACTIVE=()
ORIG_STYLESHEET=""
ORIG_TEMPLATE=""
ORIG_MARKER_EXISTED=0

extract_header_version() {
  local file="$1"
  grep -m1 -E '^[[:space:]\*]*Version:[[:space:]]*' "$file" | sed -E 's/^[[:space:]\*]*Version:[[:space:]]*//; s/[[:space:]]*$//'
}

flush_wp_caches() {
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
}

cleanup_and_rollback() {
  local exit_code=$?
  trap - EXIT

  if [[ "$DEPLOY_MUTATING" -eq 1 && "$DEPLOY_SUCCEEDED" -eq 0 ]]; then
    set +e
    echo "ERROR: Deployment interrupted or failed (exit ${exit_code}). Rolling back controlled modules..." >&2

    for t in "${CONTROLLED_THEMES[@]}"; do
      if [[ "${ORIG_THEME_EXISTED[$t]:-0}" -eq 1 && -d "$BACKUP_DIR/themes/$t" ]]; then
        mkdir -p "$WP_PATH/wp-content/themes/$t"
        rsync -a --delete "$BACKUP_DIR/themes/$t/" "$WP_PATH/wp-content/themes/$t/"
        chown -R "$WEB_USER:$WEB_GROUP" "$WP_PATH/wp-content/themes/$t"
      else
        rm -rf "$WP_PATH/wp-content/themes/$t"
      fi
    done

    for p in "${CONTROLLED_PLUGINS[@]}"; do
      if [[ "${ORIG_PLUGIN_EXISTED[$p]:-0}" -eq 1 && -d "$BACKUP_DIR/plugins/$p" ]]; then
        mkdir -p "$WP_PATH/wp-content/plugins/$p"
        rsync -a --delete "$BACKUP_DIR/plugins/$p/" "$WP_PATH/wp-content/plugins/$p/"
        chown -R "$WEB_USER:$WEB_GROUP" "$WP_PATH/wp-content/plugins/$p"
      else
        rm -rf "$WP_PATH/wp-content/plugins/$p"
      fi
    done

    if [[ "$ORIG_MARKER_EXISTED" -eq 1 && -f "$BACKUP_DIR/meta/deployed-commit" ]]; then
      cp -a "$BACKUP_DIR/meta/deployed-commit" "$WP_PATH/.commerce-platform-deployed-commit"
      chown "$WEB_USER:$WEB_GROUP" "$WP_PATH/.commerce-platform-deployed-commit"
      chmod 644 "$WP_PATH/.commerce-platform-deployed-commit"
    else
      rm -f "$WP_PATH/.commerce-platform-deployed-commit"
    fi

    if [[ -n "$ORIG_STYLESHEET" ]]; then
      wp theme activate "$ORIG_STYLESHEET" --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
    fi

    for p in "${CONTROLLED_PLUGINS[@]}"; do
      if [[ "${ORIG_PLUGIN_ACTIVE[$p]:-0}" -eq 1 ]]; then
        wp plugin activate "$p" --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
      elif wp plugin is-installed "$p" --path="$WP_PATH" --allow-root 2>/dev/null; then
        wp plugin deactivate "$p" --path="$WP_PATH" --allow-root >/dev/null 2>&1 || true
      fi
    done

    flush_wp_caches
    echo "ROLLBACK COMPLETE: Restored pre-deploy controlled module files, theme/plugin states, and marker." >&2
  fi

  rm -rf "$WORK_DIR"
  exit "$exit_code"
}
trap cleanup_and_rollback EXIT

# Export clean commit snapshot via git archive
git archive "$COMMIT_HASH" | tar -x -C "$EXPORT_DIR"

# Verify commit contains at least one controlled module
PRESENT_THEMES=()
ABSENT_THEMES=()
for t in "${CONTROLLED_THEMES[@]}"; do
  if [[ -d "$EXPORT_DIR/themes/$t" ]]; then
    PRESENT_THEMES+=("$t")
  else
    ABSENT_THEMES+=("$t")
  fi
done

PRESENT_PLUGINS=()
ABSENT_PLUGINS=()
for p in "${CONTROLLED_PLUGINS[@]}"; do
  if [[ -d "$EXPORT_DIR/plugins/$p" ]]; then
    PRESENT_PLUGINS+=("$p")
  else
    ABSENT_PLUGINS+=("$p")
  fi
done

if [[ "${#PRESENT_THEMES[@]}" -eq 0 && "${#PRESENT_PLUGINS[@]}" -eq 0 ]]; then
  echo "ERROR: Commit ${COMMIT_SHORT} contains none of the 5 controlled modules. Refusing to deploy." >&2
  exit 1
fi

# 6. Snapshot current controlled modules and activation state before mutating anything
ORIG_STYLESHEET="$(wp option get stylesheet --path="$WP_PATH" --allow-root)"
ORIG_TEMPLATE="$(wp option get template --path="$WP_PATH" --allow-root)"
echo "INFO: Pre-deploy theme: stylesheet=${ORIG_STYLESHEET}, template=${ORIG_TEMPLATE}"

for t in "${CONTROLLED_THEMES[@]}"; do
  if [[ -d "$WP_PATH/wp-content/themes/$t" ]]; then
    ORIG_THEME_EXISTED[$t]=1
    rsync -a "$WP_PATH/wp-content/themes/$t/" "$BACKUP_DIR/themes/$t/"
  else
    ORIG_THEME_EXISTED[$t]=0
  fi
done

for p in "${CONTROLLED_PLUGINS[@]}"; do
  if [[ -d "$WP_PATH/wp-content/plugins/$p" ]]; then
    ORIG_PLUGIN_EXISTED[$p]=1
    rsync -a "$WP_PATH/wp-content/plugins/$p/" "$BACKUP_DIR/plugins/$p/"
  else
    ORIG_PLUGIN_EXISTED[$p]=0
  fi
  if wp plugin is-active "$p" --path="$WP_PATH" --allow-root 2>/dev/null; then
    ORIG_PLUGIN_ACTIVE[$p]=1
  else
    ORIG_PLUGIN_ACTIVE[$p]=0
  fi
done

if [[ -f "$WP_PATH/.commerce-platform-deployed-commit" ]]; then
  ORIG_MARKER_EXISTED=1
  cp -a "$WP_PATH/.commerce-platform-deployed-commit" "$BACKUP_DIR/meta/deployed-commit"
fi

# 7. Mutate test site (protected by automatic rollback trap until parity verified)
DEPLOY_MUTATING=1

DEPLOYED_ITEMS=()
ABSENT_REMOVED=()

# 7a. Deactivate and remove controlled plugins ABSENT from target commit (preserves all DB data)
for p in "${ABSENT_PLUGINS[@]}"; do
  if wp plugin is-active "$p" --path="$WP_PATH" --allow-root 2>/dev/null; then
    wp plugin deactivate "$p" --path="$WP_PATH" --allow-root
    echo "OK: Deactivated absent controlled plugin (DB data preserved) -> $p"
  fi
  if [[ -d "$WP_PATH/wp-content/plugins/$p" ]]; then
    rm -rf "$WP_PATH/wp-content/plugins/$p"
    ABSENT_REMOVED+=("plugin:$p")
    echo "OK: Removed absent controlled plugin directory -> $p"
  fi
done

# 7b. Sync controlled themes PRESENT in target commit
for t in "${PRESENT_THEMES[@]}"; do
  mkdir -p "$WP_PATH/wp-content/themes/$t"
  rsync -a --delete "$EXPORT_DIR/themes/$t/" "$WP_PATH/wp-content/themes/$t/"
  chown -R "$WEB_USER:$WEB_GROUP" "$WP_PATH/wp-content/themes/$t"
  DEPLOYED_ITEMS+=("theme:$t")
  echo "OK: Synced theme -> $t"
done

# 7c. Switch away from any active theme ABSENT in target commit, then remove absent controlled themes
CUR_STYLESHEET="$(wp option get stylesheet --path="$WP_PATH" --allow-root)"
CUR_TEMPLATE="$(wp option get template --path="$WP_PATH" --allow-root)"
NEED_THEME_SWITCH=0
for t in "${ABSENT_THEMES[@]}"; do
  if [[ "$CUR_STYLESHEET" == "$t" || "$CUR_TEMPLATE" == "$t" ]]; then
    NEED_THEME_SWITCH=1
    break
  fi
done

if [[ "$NEED_THEME_SWITCH" -eq 1 ]]; then
  FALLBACK_THEME=""
  for candidate in commerce-general commerce-base "${PRESENT_THEMES[@]}"; do
    for pt in "${PRESENT_THEMES[@]}"; do
      if [[ "$pt" == "$candidate" ]]; then
        FALLBACK_THEME="$candidate"
        break 2
      fi
    done
  done
  if [[ -z "$FALLBACK_THEME" ]]; then
    echo "ERROR: Active theme ($CUR_STYLESHEET) is absent in commit ${COMMIT_SHORT} and no fallback controlled theme exists in commit." >&2
    exit 1
  fi
  wp theme activate "$FALLBACK_THEME" --path="$WP_PATH" --allow-root
  echo "OK: Switched active theme from $CUR_STYLESHEET -> $FALLBACK_THEME before removing absent theme"
fi

for t in "${ABSENT_THEMES[@]}"; do
  if [[ -d "$WP_PATH/wp-content/themes/$t" ]]; then
    rm -rf "$WP_PATH/wp-content/themes/$t"
    ABSENT_REMOVED+=("theme:$t")
    echo "OK: Removed absent controlled theme directory -> $t"
  fi
done

# 7d. Sync controlled plugins PRESENT in target commit and ensure active
for p in "${PRESENT_PLUGINS[@]}"; do
  mkdir -p "$WP_PATH/wp-content/plugins/$p"
  rsync -a --delete "$EXPORT_DIR/plugins/$p/" "$WP_PATH/wp-content/plugins/$p/"
  chown -R "$WEB_USER:$WEB_GROUP" "$WP_PATH/wp-content/plugins/$p"
  if ! wp plugin is-active "$p" --path="$WP_PATH" --allow-root 2>/dev/null; then
    wp plugin activate "$p" --path="$WP_PATH" --allow-root
  fi
  DEPLOYED_ITEMS+=("plugin:$p")
  echo "OK: Synced & verified active plugin -> $p"
done

# 8. Strict 5-module parity verification (files + entrypoint hash/version + WP boot)
MODULE_VERSIONS=()
for t in "${CONTROLLED_THEMES[@]}"; do
  src_dir="$EXPORT_DIR/themes/$t"
  dst_dir="$WP_PATH/wp-content/themes/$t"
  if [[ -d "$src_dir" ]]; then
    if [[ ! -d "$dst_dir" || ! -f "$dst_dir/style.css" ]]; then
      echo "ERROR: Parity failure — missing deployed theme or style.css: $t" >&2
      exit 1
    fi
    if ! diff -qr "$src_dir" "$dst_dir" >/dev/null; then
      echo "ERROR: Parity failure — deployed theme files diverge from commit ${COMMIT_SHORT}: $t" >&2
      exit 1
    fi
    src_ver="$(extract_header_version "$src_dir/style.css")"
    dst_ver="$(extract_header_version "$dst_dir/style.css")"
    if [[ -z "$src_ver" || "$src_ver" != "$dst_ver" ]]; then
      echo "ERROR: Parity failure — theme $t Version mismatch (commit='$src_ver', deployed='$dst_ver')" >&2
      exit 1
    fi
    MODULE_VERSIONS+=("theme:${t}@${dst_ver}")
  else
    if [[ -e "$dst_dir" ]]; then
      echo "ERROR: Parity failure — absent controlled theme still exists on disk: $t" >&2
      exit 1
    fi
  fi
done

for p in "${CONTROLLED_PLUGINS[@]}"; do
  src_dir="$EXPORT_DIR/plugins/$p"
  dst_dir="$WP_PATH/wp-content/plugins/$p"
  entry_file="${p}.php"
  if [[ -d "$src_dir" ]]; then
    if [[ ! -d "$dst_dir" || ! -f "$dst_dir/$entry_file" ]]; then
      echo "ERROR: Parity failure — missing deployed plugin or entrypoint: $p/$entry_file" >&2
      exit 1
    fi
    if ! diff -qr "$src_dir" "$dst_dir" >/dev/null; then
      echo "ERROR: Parity failure — deployed plugin files diverge from commit ${COMMIT_SHORT}: $p" >&2
      exit 1
    fi
    src_ver="$(extract_header_version "$src_dir/$entry_file")"
    dst_ver="$(extract_header_version "$dst_dir/$entry_file")"
    if [[ -z "$src_ver" || "$src_ver" != "$dst_ver" ]]; then
      echo "ERROR: Parity failure — plugin $p Version mismatch (commit='$src_ver', deployed='$dst_ver')" >&2
      exit 1
    fi
    MODULE_VERSIONS+=("plugin:${p}@${dst_ver}")
  else
    if [[ -e "$dst_dir" ]]; then
      echo "ERROR: Parity failure — absent controlled plugin still exists on disk: $p" >&2
      exit 1
    fi
    if wp plugin is-active "$p" --path="$WP_PATH" --allow-root 2>/dev/null; then
      echo "ERROR: Parity failure — absent controlled plugin is still active: $p" >&2
      exit 1
    fi
  fi
done

# Verify WordPress runtime boots cleanly with zero Fatal Errors
BOOT_CHECK="$(wp eval 'echo "WP_BOOT_OK";' --path="$WP_PATH" --allow-root)"
if [[ "$BOOT_CHECK" != "WP_BOOT_OK" ]]; then
  echo "ERROR: WordPress boot verification failed after deployment (output: $BOOT_CHECK)" >&2
  exit 1
fi
echo "OK: 5-module parity & WP runtime boot verified (${MODULE_VERSIONS[*]})"

# 9. Record deployed commit & flush caches (only after parity verification passes)
cat > "$WP_PATH/.commerce-platform-deployed-commit" <<EOF
COMMIT=${COMMIT_HASH}
DEPLOYED_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
ITEMS=${DEPLOYED_ITEMS[*]:-none}
ABSENT_REMOVED=${ABSENT_REMOVED[*]:-none}
VERSIONS=${MODULE_VERSIONS[*]:-none}
EOF
chown "$WEB_USER:$WEB_GROUP" "$WP_PATH/.commerce-platform-deployed-commit"
chmod 644 "$WP_PATH/.commerce-platform-deployed-commit"

flush_wp_caches
DEPLOY_SUCCEEDED=1

echo "=== Deployment Summary ==="
cat "$WP_PATH/.commerce-platform-deployed-commit"
wp theme list --fields=name,status,version --path="$WP_PATH" --allow-root
wp plugin list --fields=name,status,version --path="$WP_PATH" --allow-root
