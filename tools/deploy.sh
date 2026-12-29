#!/usr/bin/env bash
set -euo pipefail

# AB-Socks automated VPS deployment script.
# Usage: bash tools/deploy.sh [--dry-run]

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
ENV_FILE="$ROOT_DIR/.env.deploy"

DRY_RUN=false
for arg in "$@"; do
    case "$arg" in
        --dry-run)
            DRY_RUN=true
            ;;
        -h|--help)
            echo "Usage: bash tools/deploy.sh [--dry-run]"
            exit 0
            ;;
        *)
            echo "Error: Unknown argument '$arg'" >&2
            echo "Usage: bash tools/deploy.sh [--dry-run]" >&2
            exit 1
            ;;
    esac
done

if [ ! -f "$ENV_FILE" ]; then
    echo "Error: Missing $ENV_FILE" >&2
    echo "Copy .env.deploy.example to .env.deploy and fill in your VPS details." >&2
    exit 1
fi

set -a
# shellcheck source=/dev/null
source "$ENV_FILE"
set +a

for var in VPS_USER VPS_HOST VPS_STACK_DIR SITE_URL; do
    if [ -z "${!var:-}" ]; then
        echo "Error: Required variable '$var' is not set in .env.deploy" >&2
        exit 1
    fi
done

SITE_URL="${SITE_URL%/}"
SSH_TARGET="${VPS_USER}@${VPS_HOST}"
REMOTE_SITE="${SSH_TARGET}:${VPS_STACK_DIR}/site/"

echo "=== AB-Socks VPS Deploy ==="
echo "Target:  ${REMOTE_SITE}"
echo "URL:     ${SITE_URL}"
echo "Dry-run: ${DRY_RUN}"
echo ""

# ---------------------------------------------------------
# Step 1: Local pre-flight quality gate
# ---------------------------------------------------------
echo "[1/6] Running local pre-flight quality gate (php tools/verify.php)..."
php "$ROOT_DIR/tools/verify.php"
echo ""

# ---------------------------------------------------------
# Step 2: Remote pre-deploy backup on VPS
# ---------------------------------------------------------
if [ "$DRY_RUN" = true ]; then
    echo "[2/6] [DRY-RUN] Would run remote backup: ssh $SSH_TARGET \"bash ${VPS_STACK_DIR}/backup.sh\""
else
    echo "[2/6] Running remote pre-deploy backup on VPS..."
    ssh -o BatchMode=yes "$SSH_TARGET" "bash ${VPS_STACK_DIR}/backup.sh"
fi
echo ""

# ---------------------------------------------------------
# Step 3: Stage production allowlist & rsync to VPS
# ---------------------------------------------------------
echo "[3/6] Staging production allowlist..."
STAGE_DIR="$(mktemp -d)"
chmod 755 "$STAGE_DIR"
trap 'rm -rf "$STAGE_DIR"' EXIT

copy_to_stage() {
    local relative="$1"
    local src="$ROOT_DIR/$relative"
    local dst="$STAGE_DIR/$relative"

    if [ ! -e "$src" ]; then
        echo "Error: Required production path missing: $relative" >&2
        exit 1
    fi

    mkdir -p "$(dirname "$dst")"
    cp -a "$src" "$dst"
}

# Explicit production allowlist (mirrors tools/build-deploy.sh + database/.htaccess & migrations)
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
    "database/.htaccess"
    "database/migrations"
)

for item in "${ALLOWLIST[@]}"; do
    copy_to_stage "$item"
done

# Runtime upload directories live in a Docker volume on the VPS and are never synced via rsync.
RSYNC_OPTS=(
    -rlptz
    --delete
    --checksum
    --exclude=/config/config.php
    --exclude=/config/private_content.php
    --exclude=/config/private_content.example.php
    --exclude=/uploads
    --exclude=*.log
)

if [ "$DRY_RUN" = true ]; then
    RSYNC_OPTS+=(--dry-run --itemize-changes)
    echo "[3/6] [DRY-RUN] Previewing rsync changes to ${REMOTE_SITE}..."
else
    echo "[3/6] Syncing staged files to ${REMOTE_SITE}..."
fi

if command -v rsync >/dev/null 2>&1; then
    rsync "${RSYNC_OPTS[@]}" "${STAGE_DIR}/" "${REMOTE_SITE}"
else
    echo "  (Local rsync not found; streaming stage via tar+ssh and running rsync on VPS)"
    REMOTE_STAGE=$(ssh -o BatchMode=yes "$SSH_TARGET" "mktemp -d /tmp/absocks_stage.XXXXXX")
    # shellcheck disable=SC2064
    trap "rm -rf '$STAGE_DIR'; ssh -o BatchMode=yes '$SSH_TARGET' 'rm -rf \"$REMOTE_STAGE\"' >/dev/null 2>&1 || true" EXIT
    tar -czf - -C "$STAGE_DIR" . | ssh -o BatchMode=yes "$SSH_TARGET" "tar -xzf - -C '$REMOTE_STAGE'"
    REMOTE_RSYNC_OPTS=$(printf '%q ' "${RSYNC_OPTS[@]}")
    ssh -o BatchMode=yes "$SSH_TARGET" "rsync ${REMOTE_RSYNC_OPTS} '${REMOTE_STAGE}/' '${VPS_STACK_DIR}/site/'"
    ssh -o BatchMode=yes "$SSH_TARGET" "rm -rf '$REMOTE_STAGE'"
fi

if [ "$DRY_RUN" = true ]; then
    echo "[3/6] [DRY-RUN] Would sync uploads/.htaccess into absocks-web:/var/www/html/uploads/.htaccess"
elif [ -f "$ROOT_DIR/uploads/.htaccess" ]; then
    echo "[3/6] Syncing uploads/.htaccess into absocks-web volume..."
    ssh -o BatchMode=yes "$SSH_TARGET" \
        "docker exec -i absocks-web sh -c 'cat > /var/www/html/uploads/.htaccess && chmod 644 /var/www/html/uploads/.htaccess && chown www-data:www-data /var/www/html/uploads/.htaccess'" \
        < "$ROOT_DIR/uploads/.htaccess"
fi
echo ""

# ---------------------------------------------------------
# Step 4: Run database migrations inside absocks-web via stdin
# ---------------------------------------------------------
if [ "$DRY_RUN" = true ]; then
    echo "[4/6] [DRY-RUN] Checking pending migrations inside absocks-web..."
    ssh -o BatchMode=yes "$SSH_TARGET" \
        "docker exec -i -e ABSOCKS_ROOT=/var/www/html absocks-web php -- --dry-run" \
        < "$ROOT_DIR/tools/migrate.php"
else
    echo "[4/6] Running database migrations inside absocks-web..."
    ssh -o BatchMode=yes "$SSH_TARGET" \
        "docker exec -i -e ABSOCKS_ROOT=/var/www/html absocks-web php" \
        < "$ROOT_DIR/tools/migrate.php"
fi
echo ""

# ---------------------------------------------------------
# Step 5: Reload Apache workers to reset PHP OPcache
# ---------------------------------------------------------
if [ "$DRY_RUN" = true ]; then
    echo "[5/6] [DRY-RUN] Would reload Apache/OPcache: docker exec absocks-web apache2ctl graceful"
else
    echo "[5/6] Reloading Apache workers to reset PHP OPcache..."
    ssh -o BatchMode=yes "$SSH_TARGET" "docker exec absocks-web apache2ctl graceful"
fi
echo ""

# ---------------------------------------------------------
# Step 6: HTTP smoke tests
# ---------------------------------------------------------
if [ "$DRY_RUN" = true ]; then
    echo "[6/6] [DRY-RUN] Skipping post-deploy HTTP smoke tests."
    echo ""
    echo "=== Dry-run completed successfully. No changes were made to the server. ==="
    exit 0
fi

echo "[6/6] Running HTTP smoke tests against ${SITE_URL}..."
SMOKE_FAILED=0

check_http_code() {
    local path="$1"
    local expected_regex="$2"
    local label="$3"
    local code
    code=$(curl -sS -o /dev/null -w "%{http_code}" --max-time 15 "${SITE_URL}${path}" || echo "000")
    if [[ "$code" =~ ^(${expected_regex})$ ]]; then
        echo "  [PASS] ${label} (${path}) -> HTTP ${code}"
    else
        echo "  [FAIL] ${label} (${path}) -> HTTP ${code} (expected: ${expected_regex})" >&2
        SMOKE_FAILED=1
    fi
}

check_http_code "/" "200" "Storefront home"
check_http_code "/database/migrations/" "403" "Database migrations blocked"
check_http_code "/uploads/probe.php" "403" "Uploads script execution blocked"
check_http_code "/admin/" "200|302" "Admin panel"

# Check .webp Content-Type header (avoid matching protocol-relative //host/... inside full URLs)
WEBP_PATH=$(curl -sS --max-time 15 "${SITE_URL}/" | grep -oE '(["'\'' ])(/[^/"'\'' ][^"'\'' ]*\.webp)' | head -n 1 | sed -E 's/^["'\'' ]//' || true)
if [ -z "$WEBP_PATH" ]; then
    WEBP_PATH="/uploads/branding/logo-site-587a.webp"
fi

WEBP_HEADERS=$(curl -sSI --max-time 15 "${SITE_URL}${WEBP_PATH}" || true)
WEBP_STATUS=$(printf '%s\n' "$WEBP_HEADERS" | awk 'NR==1 {print $2}')
WEBP_CT=$(printf '%s\n' "$WEBP_HEADERS" | tr -d '\r' | grep -i '^content-type:' | head -n 1 || true)

if [ "$WEBP_STATUS" = "200" ] && printf '%s' "$WEBP_CT" | grep -qi 'image/webp'; then
    echo "  [PASS] WebP MIME check (${WEBP_PATH}) -> ${WEBP_CT}"
else
    echo "  [FAIL] WebP MIME check (${WEBP_PATH}) -> HTTP ${WEBP_STATUS:-000}, ${WEBP_CT:-missing content-type}" >&2
    SMOKE_FAILED=1
fi

echo ""
if [ "$SMOKE_FAILED" -ne 0 ]; then
    echo "=== Deploy finished WITH SMOKE TEST FAILURES ===" >&2
    exit 1
fi

echo "=== Deploy completed and all smoke tests passed! ==="
