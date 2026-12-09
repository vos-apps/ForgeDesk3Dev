#!/usr/bin/env bash
# restore-latest-backup.sh — pull the newest forgedesk DB backup from the
# backup server and restore it into the DEV database (forgedesk-dev_postgres).
#
# Read-only on the backup server: it only lists and copies a file.
#
# Usage:
#   ./scripts/restore-latest-backup.sh           # restore now
#   ./scripts/restore-latest-backup.sh --cron    # only run if it is 04:xx in New York
#
# The --cron guard lets the host (UTC) crontab fire at both 08:00 and 09:00 UTC
# so the restore lands at 4 AM Eastern year-round, through EST and EDT.

set -euo pipefail
export PATH="/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin:${PATH:-}"

if [[ "${1:-}" == "--cron" ]] && [[ "$(TZ=America/New_York date +%H)" != "04" ]]; then
    exit 0
fi

# ── Configuration ─────────────────────────────────────────────────────────────
BACKUP_SSH="${BACKUP_SSH:-deploy@50.6.250.54}"
BACKUP_DIR="${BACKUP_DIR:-forgedesk/backup/Vos}"     # relative to the remote home
LOCAL_DIR="${LOCAL_DIR:-/mnt/homeNAS/Container/AutoBackup/VPS/dev-restores}"
KEEP_LOCAL="${KEEP_LOCAL:-7}"                       # downloaded dumps to keep

DEV_PG_CONTAINER="${DEV_PG_CONTAINER:-forgedesk-dev_postgres}"
DEV_APP_CONTAINER="${DEV_APP_CONTAINER:-forgedesk-dev_app}"
DEV_QUEUE_CONTAINER="${DEV_QUEUE_CONTAINER:-forgedesk-dev_queue}"
DEV_NGINX_CONTAINER="${DEV_NGINX_CONTAINER:-forgedesk-dev_nginx}"
DB_NAME="${DB_NAME:-forgedesk}"
DB_USER="${DB_USER:-forgedesk}"
# ──────────────────────────────────────────────────────────────────────────────

log() { echo ">>> [$(date '+%F %T %Z')] $*"; }
SSH_OPTS=(-o BatchMode=yes -o ConnectTimeout=15 -o StrictHostKeyChecking=accept-new)

mkdir -p "$LOCAL_DIR"

docker inspect "$DEV_PG_CONTAINER" --format '{{.State.Status}}' | grep -q running \
    || { log "ERROR: $DEV_PG_CONTAINER is not running"; exit 1; }

# Newest forgedesk DB dump (excludes *_storage.tar.gz and other apps' dumps).
LATEST=$(ssh "${SSH_OPTS[@]}" "$BACKUP_SSH" \
    "ls -1t $BACKUP_DIR/forgedesk_*.sql.gz 2>/dev/null | head -1")
[[ -n "$LATEST" ]] || { log "ERROR: no forgedesk_*.sql.gz found on $BACKUP_SSH:$BACKUP_DIR"; exit 1; }
FILE="$LOCAL_DIR/$(basename "$LATEST")"

if [[ -s "$FILE" ]]; then
    log "Already downloaded: $(basename "$FILE")"
else
    log "Downloading $BACKUP_SSH:$LATEST"
    scp "${SSH_OPTS[@]}" "$BACKUP_SSH:$LATEST" "$FILE.part"
    mv "$FILE.part" "$FILE"
fi
gzip -t "$FILE" || { log "ERROR: $FILE is not a valid gzip"; rm -f "$FILE"; exit 1; }

# Timestamped safety copy of the current dev DB (pruned with the downloads below).
SAFETY="$LOCAL_DIR/dev_pre-restore_$(date +%F_%H-%M-%S).sql.gz"
log "Saving current dev DB to $SAFETY"
docker exec "$DEV_PG_CONTAINER" pg_dump -U "$DB_USER" -d "$DB_NAME" | gzip > "$SAFETY"

log "Stopping dev app and queue"
docker stop "$DEV_APP_CONTAINER" "$DEV_QUEUE_CONTAINER" >/dev/null 2>&1 || true
trap 'log "Restarting dev app and queue"; docker start "$DEV_APP_CONTAINER" "$DEV_QUEUE_CONTAINER" >/dev/null' EXIT

log "Recreating database $DB_NAME"
docker exec "$DEV_PG_CONTAINER" psql -U "$DB_USER" -d postgres -q -v ON_ERROR_STOP=1 \
    -c "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname='$DB_NAME' AND pid<>pg_backend_pid();" \
    -c "DROP DATABASE IF EXISTS $DB_NAME;" \
    -c "CREATE DATABASE $DB_NAME OWNER $DB_USER;" \
    -c "DO \$\$BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='vos_sync') THEN CREATE ROLE vos_sync NOLOGIN; END IF; END\$\$;"
# vos_sync: prod's read-only role for the user sync; the dump GRANTs to it.
# Created NOLOGIN here so the grants apply without giving it access to dev.

log "Restoring $(basename "$FILE")"
gunzip -c "$FILE" | docker exec -i "$DEV_PG_CONTAINER" psql -U "$DB_USER" -d "$DB_NAME" -q -v ON_ERROR_STOP=1 >/dev/null

docker start "$DEV_APP_CONTAINER" "$DEV_QUEUE_CONTAINER" >/dev/null
trap - EXIT
for _ in $(seq 1 30); do
    docker exec "$DEV_APP_CONTAINER" php artisan --version &>/dev/null && break
    sleep 2
done

log "Running pending dev migrations"
docker exec "$DEV_APP_CONTAINER" php artisan migrate --force
docker exec "$DEV_APP_CONTAINER" php artisan cache:clear >/dev/null

# The app container may come back on a new IP; make nginx re-resolve it.
docker exec "$DEV_NGINX_CONTAINER" nginx -s reload >/dev/null 2>&1 || docker restart "$DEV_NGINX_CONTAINER" >/dev/null

# Keep only the newest KEEP_LOCAL downloaded dumps.
ls -1t "$LOCAL_DIR"/forgedesk_*.sql.gz 2>/dev/null | tail -n +$((KEEP_LOCAL + 1)) | xargs -r rm -f
ls -1t "$LOCAL_DIR"/dev_pre-restore_*.sql.gz 2>/dev/null | tail -n +$((KEEP_LOCAL + 1)) | xargs -r rm -f

log "Done: dev now holds $(basename "$FILE")"
