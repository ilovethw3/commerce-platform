#!/usr/bin/env bash
# Commerce Platform — Strict 5-Package Release ZIP Builder (Linux/macOS)
# Builds all 5 independent WordPress installable ZIP packages strictly from a
# committed Git revision, verifies internal version parity, and outputs
# SHA256SUMS.txt, VERSIONS.txt, and .build-commit.

set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"
PLATFORM_RELEASE="v2.1.0"
COMMIT_REF=""

usage() {
  cat <<'EOF'
Usage: scripts/build-zips.sh [--commit <git-ref> | --commit=<git-ref>]

Strict 5-package release mode:
  Exports ALL 5 independent ZIP packages into release/ directly from a committed
  Git tree via `git archive --format=zip`:
    1. commerce-base.zip
    2. commerce-general.zip
    3. commerce-fashion.zip
    4. cozy-multi-language.zip
    5. commerce-core.zip

Rules:
  - Missing ANY of the 5 packages fails immediately (never silently skips).
  - Verifies each component's Header Version, PHP constant, and readme.txt Stable tag match.
  - Generates release/SHA256SUMS.txt, release/VERSIONS.txt, and release/.build-commit.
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

# Format: name|repo_path|header_file|const_file|const_name
TARGETS=(
  "commerce-base|themes/commerce-base|themes/commerce-base/style.css|themes/commerce-base/functions.php|CP_BASE_VERSION"
  "commerce-general|themes/commerce-general|themes/commerce-general/style.css|themes/commerce-general/functions.php|CP_GENERAL_VERSION"
  "commerce-fashion|themes/commerce-fashion|themes/commerce-fashion/style.css|themes/commerce-fashion/functions.php|CP_FASHION_VERSION"
  "cozy-multi-language|plugins/cozy-multi-language|plugins/cozy-multi-language/cozy-multi-language.php|plugins/cozy-multi-language/cozy-multi-language.php|CINDYNOW_ML_VERSION"
  "commerce-core|plugins/commerce-core|plugins/commerce-core/commerce-core.php|plugins/commerce-core/commerce-core.php|CP_CORE_VERSION"
)

BUILT=()
VERSION_LINES=()

for entry in "${TARGETS[@]}"; do
  IFS='|' read -r NAME REPO_PATH HEADER_FILE CONST_FILE CONST_NAME <<< "$entry"

  if [[ -z "$(git ls-tree -d "$COMMIT_HASH" "$REPO_PATH")" ]]; then
    echo "ERROR: Strict 5-package release mode failed — missing '$REPO_PATH' in commit $COMMIT_SHORT." >&2
    rm -rf "$RELEASE_DIR"
    exit 1
  fi

  # Extract & cross-check component version parity from committed tree
  HEADER_VER="$(git show "${COMMIT_HASH}:${HEADER_FILE}" | grep -m1 -E '^[[:space:]\*]*Version:[[:space:]]*' | sed -E 's/^[[:space:]\*]*Version:[[:space:]]*//; s/[[:space:]]*$//')"
  CONST_VER="$(git show "${COMMIT_HASH}:${CONST_FILE}" | grep -m1 -E "define\([[:space:]]*'${CONST_NAME}'" | sed -E "s/.*'${CONST_NAME}'[[:space:]]*,[[:space:]]*'([^']+)'.*/\1/")"
  README_VER="$(git show "${COMMIT_HASH}:${REPO_PATH}/readme.txt" | grep -m1 -E '^Stable tag:[[:space:]]*' | sed -E 's/^Stable tag:[[:space:]]*//; s/[[:space:]]*$//')"

  if [[ -z "$HEADER_VER" || "$HEADER_VER" != "$CONST_VER" || "$HEADER_VER" != "$README_VER" ]]; then
    echo "ERROR: Version mismatch in ${NAME} at commit ${COMMIT_SHORT} (header='${HEADER_VER}', ${CONST_NAME}='${CONST_VER}', readme='${README_VER}')." >&2
    rm -rf "$RELEASE_DIR"
    exit 1
  fi

  OUT_ZIP="$RELEASE_DIR/${NAME}.zip"
  git archive --format=zip --prefix="${NAME}/" -o "$OUT_ZIP" "${COMMIT_HASH}:${REPO_PATH}"
  unzip -tqq "$OUT_ZIP"

  SHA256="$(sha256sum "$OUT_ZIP" | awk '{print $1}')"
  SIZE_H="$(du -h "$OUT_ZIP" | cut -f1)"
  BUILT+=("$NAME")
  VERSION_LINES+=("${NAME}	${HEADER_VER}	${NAME}.zip	${SIZE_H}	${SHA256}")
  echo "OK: Built ${OUT_ZIP} (v${HEADER_VER}, ${SIZE_H}, sha256:${SHA256:0:12}...)"
done

if [[ "${#BUILT[@]}" -ne 5 ]]; then
  echo "ERROR: Expected exactly 5 release packages, built ${#BUILT[@]}." >&2
  rm -rf "$RELEASE_DIR"
  exit 1
fi

(
  cd "$RELEASE_DIR"
  sha256sum commerce-base.zip commerce-general.zip commerce-fashion.zip cozy-multi-language.zip commerce-core.zip > SHA256SUMS.txt
)

{
  echo "PLATFORM_RELEASE=${PLATFORM_RELEASE}"
  echo "COMMIT=${COMMIT_HASH}"
  echo "BUILT_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)"
  echo "PACKAGE_COUNT=${#BUILT[@]}"
  echo ""
  echo "# component	version	archive	size	sha256"
  for line in "${VERSION_LINES[@]}"; do
    echo "$line"
  done
} > "$RELEASE_DIR/VERSIONS.txt"

cat > "$RELEASE_DIR/.build-commit" <<EOF
PLATFORM_RELEASE=${PLATFORM_RELEASE}
COMMIT=${COMMIT_HASH}
BUILT_AT=$(date -u +%Y-%m-%dT%H:%M:%SZ)
PACKAGES=${BUILT[*]}
EOF

echo "=== Strict 5-package release build complete (${PLATFORM_RELEASE} @ ${COMMIT_SHORT}) ==="
cat "$RELEASE_DIR/VERSIONS.txt"
