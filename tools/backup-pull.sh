#!/usr/bin/env bash
set -euo pipefail

# AB-Socks off-site backup pull script.
# Pulls daily VPS backups from /home/$VPS_USER/backups/absocks/ to $LOCAL_BACKUP_DIR.
# Usage: bash tools/backup-pull.sh [--install-timer]

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
ENV_FILE="$ROOT_DIR/.env.deploy"

INSTALL_TIMER=false
for arg in "$@"; do
    case "$arg" in
        --install-timer)
            INSTALL_TIMER=true
            ;;
        -h|--help)
            echo "Usage: bash tools/backup-pull.sh [--install-timer]"
            exit 0
            ;;
        *)
            echo "Error: Unknown argument '$arg'" >&2
            echo "Usage: bash tools/backup-pull.sh [--install-timer]" >&2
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

for var in VPS_USER VPS_HOST LOCAL_BACKUP_DIR; do
    if [ -z "${!var:-}" ]; then
        echo "Error: Required variable '$var' is not set in .env.deploy" >&2
        exit 1
    fi
done

if [ "$INSTALL_TIMER" = true ]; then
    SYSTEMD_USER_DIR="${HOME}/.config/systemd/user"
    SERVICE_FILE="${SYSTEMD_USER_DIR}/absocks-backup-pull.service"
    TIMER_FILE="${SYSTEMD_USER_DIR}/absocks-backup-pull.timer"

    mkdir -p "$SYSTEMD_USER_DIR"

    cat > "$SERVICE_FILE" <<EOF
[Unit]
Description=Pull AB-Socks backups from VPS
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=/usr/bin/env bash "${SCRIPT_DIR}/backup-pull.sh"
EOF

    cat > "$TIMER_FILE" <<EOF
[Unit]
Description=Daily off-site pull of AB-Socks VPS backups (04:15)

[Timer]
OnCalendar=*-*-* 04:15:00
Persistent=true

[Install]
WantedBy=timers.target
EOF

    echo "Installed systemd user units:"
    echo "  - $SERVICE_FILE"
    echo "  - $TIMER_FILE"

    if command -v systemctl >/dev/null 2>&1 && systemctl --user status >/dev/null 2>&1; then
        systemctl --user daemon-reload
        systemctl --user enable --now absocks-backup-pull.timer
        echo "Enabled and started absocks-backup-pull.timer (daily at 04:15)."
    else
        echo "Note: systemd user session is not active here. Enable later with:"
        echo "  systemctl --user daemon-reload && systemctl --user enable --now absocks-backup-pull.timer"
    fi

    echo ""
    echo "Alternative cron entry (crontab -e):"
    echo "15 4 * * * /usr/bin/env bash ${SCRIPT_DIR}/backup-pull.sh >> ${LOCAL_BACKUP_DIR}/backup-pull.log 2>&1"
    exit 0
fi

mkdir -p "$LOCAL_BACKUP_DIR"

REMOTE_BACKUP_DIR="${VPS_USER}@${VPS_HOST}:/home/${VPS_USER}/backups/absocks/"
echo "Pulling backups from ${REMOTE_BACKUP_DIR} to ${LOCAL_BACKUP_DIR}/ ..."

if command -v rsync >/dev/null 2>&1; then
    rsync -avz --progress -e "ssh -o BatchMode=yes" "$REMOTE_BACKUP_DIR" "${LOCAL_BACKUP_DIR}/"
else
    echo "Note: local rsync not found; falling back to tar over ssh (install rsync for incremental sync)."
    ssh -o BatchMode=yes "${VPS_USER}@${VPS_HOST}" \
        "tar -cf - -C '/home/${VPS_USER}/backups/absocks' ." \
        | tar -xvf - -C "${LOCAL_BACKUP_DIR}" --skip-old-files
fi

echo "Backup pull completed: ${LOCAL_BACKUP_DIR}/"
