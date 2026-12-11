#!/usr/bin/env bash
# Commerce Platform — Release ZIP Packaging Script (Linux/macOS companion to build-zips.ps1)
# Builds independent WordPress installable ZIP packages strictly from a committed Git Commit.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
COMMIT_REF=""

usage() {
  cat <<'EOF'
Usage: scripts/build-zips.sh [--commit <git-ref>]

Exports independent ZIP packages into release/ directly from a committed Git tree
using `git archive --format=zip`, generating SHA256SUMS.txt and .build-commit.
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --commit)
      COMMIT_REF="${2:-}"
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

cd "$REPO_ROOT"
if [[ -z "$COMMIT_REF" ]]; then
  if [[ -n "$(git status --porcelain)" ]]; then
    echo "ERROR: Git working tree has uncommitted changes. Commit first or pass --commit <hash>." >&2
    exit 1
  fi
  COMMIT_REF="HEAD"
fi

COMMIT_HASH="$(git rev-parse --verify "${COMMIT_REF}^{commit}")"
COMMIT_SHORT="$(git rev-parse --short "$COMMIT_HASH")"

RELEASE_DIR="$REPO_ROOT/release"
rm -rf "$RELEASE_DIR"
mkdir -p "$RELEASE_DIR"

TARGETS=(
  "commerce-base:themes/commerce-base"
  "commerce-general:themes/commerce-general"
  "commerce-fashion:themes/commerce-fashion"
  "cozy-multi-language:plugins/cozy-multi-language"
  "commerce-core:plugins/commerce-core"
)

BUILT=()
for entry in "${TARGETS[@]}"; do
  NAME="${entry%%:*}"
  REPO_PATH="${entry#*:}"

  if [[ -z "$(git ls-tree -d "$COMMIT_HASH" "$REPO_PATH")" ]]; then
    echo "SKIP: $REPO_PATH does not exist in commit $COMMIT_SHORT"
    continue
  fi

  OUT_ZIP="$RELEASE_DIR/${NAME}.zip"
  git archive --format=zip --prefix="${NAME}/" -o "$OUT_ZIP" "${COMMIT_HASH}:${REPO_PATH}"
  # Verify archive readability
  unzip -tqq "$OUT_ZIP"
  BUILT+=("$NAME")
  echo "OK: Built $OUT_ZIP ($(du -h "$OUT_ZIP" | cut -f1))"
done

if [[ "${#BUILT[@]}" -eq 0 ]]; then
  echo "ERROR: No deliverable packages found in commit $COMMIT_SHORT." >&2
  exit 1
fi

(
  cd "$RELEASE_DIR"
  sha256sum *.zip > SHA256SUMS.txt
)

cat > "$RELEASE_DIR/.build-commit" <<EOF
COMMIT=${COMMIT_HASH}
BUILT_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
PACKAGES=${BUILT[*]}
EOF

echo "=== Release build complete for commit ${COMMIT_SHORT} ==="
cat "$RELEASE_DIR/SHA256SUMS.txt"
