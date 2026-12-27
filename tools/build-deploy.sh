#!/usr/bin/env bash
set -euo pipefail

# Determine script and repository root directories
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"

DEPLOY_DIR="$ROOT_DIR/deploy"
DIST_DIR="$ROOT_DIR/dist"
BOOTSTRAP="$ROOT_DIR/app/bootstrap.php"

# Parse version parameter or extract from app/bootstrap.php
VERSION="${1:-}"
if [ "$VERSION" = "-v" ] || [ "$VERSION" = "--version" ]; then
    VERSION="${2:-}"
fi

if [ -z "$VERSION" ]; then
    if [ ! -f "$BOOTSTRAP" ]; then
        echo "Error: app/bootstrap.php not found at $BOOTSTRAP" >&2
        exit 1
    fi
    VERSION=$(sed -nE "s/.*APP_VERSION',\s*'([^']+)'.*/\1/p" "$BOOTSTRAP" | head -n 1)
    if [ -z "$VERSION" ]; then
        echo "Error: APP_VERSION not found in app/bootstrap.php" >&2
        exit 1
    fi
fi

# Reset build and distribution directories
rm -rf "$DEPLOY_DIR" "$DIST_DIR"
mkdir -p "$DEPLOY_DIR" "$DIST_DIR"

# Copy function to mirror repo paths into deploy tree
copy_path() {
    local relative="$1"
    local src="$ROOT_DIR/$relative"
    local dst="$DEPLOY_DIR/$relative"

    if [ ! -e "$src" ]; then
        echo "Error: Required production path missing: $relative" >&2
        exit 1
    fi

    mkdir -p "$(dirname "$dst")"
    cp -a "$src" "$dst"
}

# Explicit production allowlist. Do not change this to "copy everything".
# Dev-only directories such as _dev_temp/, docs/, tools/, and tests are strictly excluded.
ALLOWLIST=(
    "admin"
    "ajax"
    "app"
    "assets"
    "payment"
    "views"
    "index.php"
    "robots.php"
    "sitemap.php"
    "img.php"
    "img-batch.php"
    ".htaccess"
    "favicon.ico"
    "favicon-16x16.png"
    "favicon-32x32.png"
    "favicon-48x48.png"
    "android-chrome-192x192.png"
    "android-chrome-512x512.png"
    "apple-touch-icon.png"
    "site.webmanifest"
    "config/.htaccess"
    "config/config.example.php"
)

for item in "${ALLOWLIST[@]}"; do
    copy_path "$item"
done

# Runtime upload directories are never copied. Only preserve empty structure files.
UPLOAD_STRUCTURES=(
    "uploads/.htaccess"
    "uploads/products/.gitkeep"
    "uploads/branding/.gitkeep"
)

for item in "${UPLOAD_STRUCTURES[@]}"; do
    if [ -e "$ROOT_DIR/$item" ]; then
        copy_path "$item"
    fi
done

# Create ZIP archive (Arch Linux / generic Linux toolchain)
ZIP_FILE="$DIST_DIR/AB-Socks-v${VERSION}-deploy.zip"

if command -v bsdtar >/dev/null 2>&1; then
    (
        cd "$DEPLOY_DIR"
        shopt -s dotglob
        bsdtar -a -c -f "$ZIP_FILE" *
    )
elif command -v zip >/dev/null 2>&1; then
    (
        cd "$DEPLOY_DIR"
        zip -q -r "$ZIP_FILE" .
    )
elif command -v 7z >/dev/null 2>&1; then
    (
        cd "$DEPLOY_DIR"
        shopt -s dotglob
        7z a -tzip -mx=5 "$ZIP_FILE" * >/dev/null
    )
elif command -v python3 >/dev/null 2>&1; then
    python3 - "$DEPLOY_DIR" "$ZIP_FILE" <<'PY'
import sys, os, zipfile
src_dir = sys.argv[1]
zip_path = sys.argv[2]
with zipfile.ZipFile(zip_path, "w", zipfile.ZIP_DEFLATED) as zf:
    for root, dirs, files in os.walk(src_dir):
        for file in files:
            full_path = os.path.join(root, file)
            rel_path = os.path.relpath(full_path, src_dir)
            zf.write(full_path, rel_path)
PY
else
    echo "Error: No suitable compression tool found (bsdtar, zip, 7z, or python3 required)." >&2
    exit 1
fi

# Copy only the release migration as a separate, non-web artifact.
shopt -s nullglob
migrations=("$ROOT_DIR"/database/migrations/*_v"${VERSION}"*.sql)
shopt -u nullglob

if [ "${#migrations[@]}" -eq 1 ]; then
    cp -f "${migrations[0]}" "$DIST_DIR/"
    echo "Database migration: $(basename "${migrations[0]}")"
elif [ "${#migrations[@]}" -gt 1 ]; then
    echo "Error: More than one migration matched version $VERSION." >&2
    exit 1
else
    echo "Database migration: None required for v$VERSION"
fi

echo "Deployment package created: $ZIP_FILE"
echo "Deployment directory: $DEPLOY_DIR"
