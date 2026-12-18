#!/usr/bin/env bash
# Stop hook (asyncRewake): after each Claude turn, run the full Laravel suite in the background when anything under
# laravel/ changed since the last run. Passing = silent. Failing = exit 2, which wakes Claude with the failures.
#
# Tests run inside forgedesk-dev_app against in-memory SQLite. The container has a cached config that would otherwise
# point them at the dev Postgres, so the cache is bypassed and the connection is checked before anything runs.
set -u
cd "$(dirname "$0")/../.." || exit 0

STATE_DIR="${TMPDIR:-/tmp}/forgedesk-test-hook"
mkdir -p "$STATE_DIR"
LOG="$STATE_DIR/last-run.txt"
STAMP="$STATE_DIR/last-hash"

# Only one run at a time; a turn that ends while tests are running doesn't queue another.
exec 9>"$STATE_DIR/lock"
flock -n 9 || exit 0

# Fingerprint of the code: HEAD plus uncommitted changes and untracked files under laravel/.
hash=$( { git rev-parse HEAD; git diff HEAD -- laravel; git ls-files --others --exclude-standard -z -- laravel | xargs -0 -r sha256sum; } 2>/dev/null | sha256sum | cut -d' ' -f1)
[ -f "$STAMP" ] && [ "$(cat "$STAMP")" = "$hash" ] && exit 0

docker ps --format '{{.Names}}' | grep -qx forgedesk-dev_app || exit 0

ENV=(-e APP_CONFIG_CACHE=/nonexistent/config.php -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e DB_URL=)

db=$(docker exec "${ENV[@]}" forgedesk-dev_app php artisan tinker --execute='echo config("database.default"), "|", config("database.connections.sqlite.database");' 2>/dev/null | tail -1)
if [ "$db" != "sqlite|:memory:" ]; then
  echo "Background test run skipped: the test config resolved to '$db', not in-memory SQLite, so it could hit the dev database." >&2
  exit 2
fi

docker exec "${ENV[@]}" forgedesk-dev_app php artisan test >"$LOG" 2>&1
status=$?
echo "$hash" >"$STAMP"

if [ $status -ne 0 ]; then
  {
    echo "Background test run failed (full log: $LOG):"
    grep -E "FAILED|Tests:" "$LOG" | sed 's/^ *//' | head -30
  } >&2
  exit 2
fi
exit 0
