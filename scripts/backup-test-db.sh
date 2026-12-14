#!/usr/bin/env bash
# Commerce Platform — Test Database Backup Script (P1-01)
# Exports compressed MariaDB/MySQL snapshots for the designated test site,
# keeping baseline snapshots permanently and rotating rolling snapshots.

set -euo pipefail

WP_PATH="${WP_PATH:-/var/www/wordpress}"
BACKUP_ROOT="${BACKUP_ROOT:-/var/backups/commerce-platform-test}"
MAX_SNAPSHOTS="${MAX_SNAPSHOTS:-5}"
MODE="snapshot"
LABEL=""

usage() {
  cat <<'EOF'
Usage: scripts/backup-test-db.sh [--baseline] [--label <name>|--label=<name>] [--wp-path <path>|--wp-path=<path>]

Options:
  --baseline            Save/update the clean baseline snapshot (baseline/clean-baseline.sql.gz)
  --label <name>        Optional label appended to snapshot filename (e.g. pre-reset)
  --label=<name>        Same as --label <name>
  --wp-path <path>      WordPress path (default: /var/www/wordpress)
  --wp-path=<path>      Same as --wp-path <path>
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --baseline)
      MODE="baseline"
      shift
      ;;
    --label)
      if [[ $# -lt 2 || -z "${2:-}" || "${2:-}" == --* ]]; then
        echo "ERROR: --label requires a non-empty value." >&2
        usage >&2
        exit 1
      fi
      LABEL="$2"
      shift 2
      ;;
    --label=*)
      LABEL="${1#--label=}"
      if [[ -z "$LABEL" ]]; then
        echo "ERROR: --label= requires a non-empty value." >&2
        usage >&2
        exit 1
      fi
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

if [[ ! -f "$WP_PATH/wp-config.php" ]]; then
  echo "ERROR: wp-config.php not found at $WP_PATH" >&2
  exit 1
fi

if ! command -v wp >/dev/null 2>&1; then
  echo "ERROR: wp-cli is not installed or not in PATH" >&2
  exit 1
fi

mkdir -p "$BACKUP_ROOT/baseline" "$BACKUP_ROOT/snapshots"

TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"
SAFE_LABEL=""
if [[ -n "$LABEL" ]]; then
  SAFE_LABEL="-$(printf '%s' "$LABEL" | tr -cd 'A-Za-z0-9_-')"
fi

if [[ "$MODE" == "baseline" ]]; then
  OUT_FILE="$BACKUP_ROOT/baseline/clean-baseline.sql.gz"
  TMP_FILE="${OUT_FILE}.tmp.${TIMESTAMP}"
  wp db export - --path="$WP_PATH" --allow-root | gzip -9 > "$TMP_FILE"
  if [[ ! -s "$TMP_FILE" ]]; then
    rm -f "$TMP_FILE"
    echo "ERROR: Baseline backup file is empty" >&2
    exit 1
  fi
  mv "$TMP_FILE" "$OUT_FILE"
  echo "OK: Baseline DB snapshot saved -> $OUT_FILE ($(du -h "$OUT_FILE" | cut -f1))"
else
  OUT_FILE="$BACKUP_ROOT/snapshots/db-${TIMESTAMP}${SAFE_LABEL}.sql.gz"
  TMP_FILE="${OUT_FILE}.tmp"
  wp db export - --path="$WP_PATH" --allow-root | gzip -9 > "$TMP_FILE"
  if [[ ! -s "$TMP_FILE" ]]; then
    rm -f "$TMP_FILE"
    echo "ERROR: Snapshot backup file is empty" >&2
    exit 1
  fi
  mv "$TMP_FILE" "$OUT_FILE"
  echo "OK: Rolling DB snapshot saved -> $OUT_FILE ($(du -h "$OUT_FILE" | cut -f1))"

  # Retention: keep only the newest $MAX_SNAPSHOTS rolling snapshots
  mapfile -t OLD_FILES < <(ls -1t "$BACKUP_ROOT/snapshots/"db-*.sql.gz 2>/dev/null | tail -n +"$((MAX_SNAPSHOTS + 1))" || true)
  if [[ "${#OLD_FILES[@]}" -gt 0 ]]; then
    for f in "${OLD_FILES[@]}"; do
      rm -f "$f"
      echo "INFO: Pruned old snapshot -> $f"
    done
  fi
fi
