#!/usr/bin/env bash
# restore-latest-backup.sh — pull the newest forgedesk DB backup, and the cutflow
# DB backup from the same run, from the backup server and restore them into the
# DEV databases (forgedesk-dev_postgres).
#
# Read-only on the backup server: it only lists and copies files.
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
CUTFLOW_DB_NAME="${CUTFLOW_DB_NAME:-cutflow}"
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

# backup.sh gives every file of one run the same tag. Only that cutflow dump will do: cutflow's
# migrations are recorded in the forgedesk database, so the two have to come from the same run.
CUTFLOW_LATEST="$BACKUP_DIR/cutflow_$(basename "$LATEST" | sed 's/^forgedesk_//')"
CUTFLOW_FILE="$LOCAL_DIR/$(basename "$CUTFLOW_LATEST")"

# download <remote path> <local file>
download() {
    if [[ -s "$2" ]]; then
        log "Already downloaded: $(basename "$2")"
    else
        log "Downloading $BACKUP_SSH:$1"
        scp "${SSH_OPTS[@]}" "$BACKUP_SSH:$1" "$2.part"
        mv "$2.part" "$2"
    fi
    gzip -t "$2" || { log "ERROR: $2 is not a valid gzip"; rm -f "$2"; exit 1; }
}

# pg_sql <sql>...  (each statement runs on its own, against the maintenance database)
pg_sql() {
    local args=() sql
    for sql in "$@"; do args+=(-c "$sql"); done
    docker exec "$DEV_PG_CONTAINER" psql -U "$DB_USER" -d postgres -q -v ON_ERROR_STOP=1 "${args[@]}" >/dev/null
}

# load <dump> <database>: load into <database>_restore, leaving the live dev database alone.
load() {
    log "Loading $(basename "$1")"
    pg_sql "DROP DATABASE IF EXISTS ${2}_restore;" "CREATE DATABASE ${2}_restore OWNER $DB_USER;"
    gunzip -c "$1" | docker exec -i "$DEV_PG_CONTAINER" psql -U "$DB_USER" -d "${2}_restore" -q -v ON_ERROR_STOP=1 >/dev/null
}

# swap <database>: replace the live dev database with the loaded copy.
swap() {
    log "Replacing database $1"
    pg_sql "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE datname IN ('$1', '${1}_restore') AND pid<>pg_backend_pid();" \
        "DROP DATABASE IF EXISTS $1;" \
        "ALTER DATABASE ${1}_restore RENAME TO $1;"
}

# save <database> <file>: safety copy of the current dev database (pruned with the downloads below).
save() {
    log "Saving current dev $1 to $2"
    docker exec "$DEV_PG_CONTAINER" pg_dump -U "$DB_USER" -d "$1" | gzip > "$2"
}

download "$LATEST" "$FILE"
WITH_CUTFLOW=1
if ssh "${SSH_OPTS[@]}" "$BACKUP_SSH" "test -s '$CUTFLOW_LATEST'"; then
    download "$CUTFLOW_LATEST" "$CUTFLOW_FILE"
else
    # backup.sh treats a failed cutflow dump as non-fatal, so one can be missing.
    log "WARNING: no $(basename "$CUTFLOW_LATEST") on the backup server; dev cutflow is left as it is"
    WITH_CUTFLOW=0
fi

STAMP=$(date +%F_%H-%M-%S)
save "$DB_NAME" "$LOCAL_DIR/dev_pre-restore_$STAMP.sql.gz"
[[ "$WITH_CUTFLOW" == 0 ]] || save "$CUTFLOW_DB_NAME" "$LOCAL_DIR/dev_pre-restore_cutflow_$STAMP.sql.gz"

# vos_sync: prod's read-only role for the user sync; the dump GRANTs to it.
# Created NOLOGIN here so the grants apply without giving it access to dev.
pg_sql "DO \$\$BEGIN IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname='vos_sync') THEN CREATE ROLE vos_sync NOLOGIN; END IF; END\$\$;"

load "$FILE" "$DB_NAME"
[[ "$WITH_CUTFLOW" == 0 ]] || load "$CUTFLOW_FILE" "$CUTFLOW_DB_NAME"

log "Stopping dev app and queue"
trap 'log "Restarting dev app and queue"; docker start "$DEV_APP_CONTAINER" "$DEV_QUEUE_CONTAINER" >/dev/null' EXIT
docker stop "$DEV_APP_CONTAINER" "$DEV_QUEUE_CONTAINER" >/dev/null 2>&1 || true

# Both are replaced before the app starts: its migrations cover both databases.
swap "$DB_NAME"
[[ "$WITH_CUTFLOW" == 0 ]] || swap "$CUTFLOW_DB_NAME"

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

# Keep only the newest KEEP_LOCAL of each kind of dump.
prune() { ls -1t "$@" 2>/dev/null | tail -n +$((KEEP_LOCAL + 1)) | xargs -r rm -f; }
prune "$LOCAL_DIR"/forgedesk_*.sql.gz || true
prune "$LOCAL_DIR"/cutflow_*.sql.gz || true
prune "$LOCAL_DIR"/dev_pre-restore_[0-9]*.sql.gz || true
prune "$LOCAL_DIR"/dev_pre-restore_cutflow_*.sql.gz || true

if [[ "$WITH_CUTFLOW" == 1 ]]; then
    log "Done: dev now holds $(basename "$FILE") and $(basename "$CUTFLOW_FILE")"
else
    log "Done: dev now holds $(basename "$FILE"); cutflow was NOT updated"
fi
