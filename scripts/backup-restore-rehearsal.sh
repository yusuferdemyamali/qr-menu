#!/usr/bin/env bash
# Backup/restore REHEARSAL for Menuvilla (WS-E / REL-002).
#
# Takes a logical pg_dump of a disposable dev/test database plus a tar of
# the local media tree, restores both into a FRESH temporary database and
# an empty directory, and verifies row counts + media checksums. The
# source database is only read; the only writes are to the rehearsal
# database (strictly name-guarded) and a temp workdir that is cleaned up.
# APP_KEY presence is checked without ever printing its value.
#
# This proves the documented procedure on the current dataset size. It is
# NOT a production RTO/RPO measurement: repeat on staging with realistic
# data before relying on restore times (see docs/deployment/backup-restore.md).
#
# Run under the shared heavy lock on multi-lane hosts:
#   flock -x /tmp/opencode/phase-04b-locks/heavy.lock \
#     scripts/backup-restore-rehearsal.sh
#
# Overrides (defaults target the per-lane WS-E dev services):
#   PG_CONTAINER=qrmenu-dev-pg  SOURCE_DB=qrmenu_dev  RESTORE_DB=qrmenu_restore_ws_e
#   PG_USER=qrmenu  MEDIA_DIR=storage/app/private  SOURCE_ENV_FILE=.env
set -euo pipefail

cd "$(dirname "$0")/.."

PG_CONTAINER="${PG_CONTAINER:-qrmenu-dev-pg}"
PG_USER="${PG_USER:-qrmenu}"
SOURCE_DB="${SOURCE_DB:-qrmenu_dev}"
RESTORE_DB="${RESTORE_DB:-qrmenu_restore_ws_e}"
MEDIA_DIR="${MEDIA_DIR:-storage/app/private}"
SOURCE_ENV_FILE="${SOURCE_ENV_FILE:-.env}"

# Safety guards: this script must never touch production or shared data.
case "$RESTORE_DB" in
    qrmenu_restore_*) ;;
    *) echo "REFUSED: RESTORE_DB must match qrmenu_restore_* (got: $RESTORE_DB)" >&2; exit 2 ;;
esac
case "$SOURCE_DB" in
    qrmenu_dev|qrmenu_test|qrmenu_test_*) ;;
    *) echo "REFUSED: SOURCE_DB must be a disposable dev/test database (got: $SOURCE_DB)" >&2; exit 2 ;;
esac
if [ "$RESTORE_DB" = "$SOURCE_DB" ]; then
    echo "REFUSED: RESTORE_DB must differ from SOURCE_DB" >&2; exit 2
fi
if [ "${APP_ENV:-}" = "production" ]; then
    echo "REFUSED: rehearsal does not run with APP_ENV=production" >&2; exit 2
fi

# The rehearsal database is disposable ONLY if this run created it: never
# pre-drop or clean up a database that already exists (it may be another
# operator's restore artifact).
if [ "$(podman exec "$PG_CONTAINER" psql -U "$PG_USER" -d postgres -tAc \
    "select 1 from pg_database where datname = '$RESTORE_DB'")" = "1" ]; then
    echo "REFUSED: RESTORE_DB [$RESTORE_DB] already exists; pick a fresh name" >&2; exit 2
fi

RESTORE_CREATED=0

WORKDIR="$(mktemp -d "${TMPDIR:-/tmp/opencode}/ws-e-rehearsal.XXXXXX")"
cleanup() {
    if [ "$RESTORE_CREATED" = "1" ]; then
        podman exec "$PG_CONTAINER" dropdb --if-exists -U "$PG_USER" "$RESTORE_DB" >/dev/null 2>&1 || true
    fi
    if [ "${KEEP_WORKDIR:-0}" != "1" ]; then
        rm -rf "$WORKDIR"
    else
        echo "KEEP_WORKDIR=1 artifacts kept at: $WORKDIR"
    fi
}
trap cleanup EXIT

now_ms() { date +%s%3N; }
counts() { # $1 = db name -> "tenants users categories products pages"
    podman exec "$PG_CONTAINER" psql -U "$PG_USER" -d "$1" -tAc \
        "select (select count(*) from tenants),(select count(*) from users),(select count(*) from categories),(select count(*) from products),(select count(*) from pages);"
}

echo "== backup =="
T0=$(now_ms)
podman exec "$PG_CONTAINER" pg_dump -U "$PG_USER" --no-owner --no-privileges -d "$SOURCE_DB" > "$WORKDIR/dump.sql"
DUMP_MS=$(( $(now_ms) - T0 ))
(cd "$WORKDIR" && sha256sum dump.sql > dump.sql.sha256)
DUMP_BYTES=$(stat -c%s "$WORKDIR/dump.sql")
echo "dump_bytes=$DUMP_BYTES dump_ms=$DUMP_MS checksum=written"

mkdir -p "$WORKDIR/media-src"
MEDIA_ENTRIES=0
if [ -d "$MEDIA_DIR" ]; then
    tar -czf "$WORKDIR/media.tar.gz" -C "$MEDIA_DIR" .
    MEDIA_ENTRIES=$(tar -tzf "$WORKDIR/media.tar.gz" | wc -l)
    (cd "$MEDIA_DIR" && find . -type f -print0 | sort -z | xargs -0 -r sha256sum > "$WORKDIR/media-source.sha256" 2>/dev/null || true)
fi
echo "media_entries=$MEDIA_ENTRIES"

if [ -f "$SOURCE_ENV_FILE" ] && grep -q '^APP_KEY=base64:' "$SOURCE_ENV_FILE"; then
    echo "app_key_present=1 (value never printed)"
else
    echo "app_key_present=0"
fi

SOURCE_COUNTS="$(counts "$SOURCE_DB")"
echo "source_counts(tenants,users,categories,products,pages)=$SOURCE_COUNTS"

echo "== restore into fresh database =="
podman exec "$PG_CONTAINER" createdb -U "$PG_USER" "$RESTORE_DB"
RESTORE_CREATED=1
T0=$(now_ms)
podman exec -i "$PG_CONTAINER" psql -U "$PG_USER" -d "$RESTORE_DB" -v ON_ERROR_STOP=1 -q < "$WORKDIR/dump.sql"
RESTORE_MS=$(( $(now_ms) - T0 ))
RESTORED_COUNTS="$(counts "$RESTORE_DB")"
echo "restore_ms=$RESTORE_MS restored_counts=$RESTORED_COUNTS"
if [ "$SOURCE_COUNTS" != "$RESTORED_COUNTS" ]; then
    echo "RESULT=FAIL row counts differ" >&2; exit 1
fi

echo "== restore media into empty dir =="
mkdir -p "$WORKDIR/media-restored"
if [ -f "$WORKDIR/media.tar.gz" ]; then
    tar -xzf "$WORKDIR/media.tar.gz" -C "$WORKDIR/media-restored"
    (cd "$WORKDIR/media-restored" && find . -type f -print0 | sort -z | xargs -0 -r sha256sum > "$WORKDIR/media-restored.sha256" 2>/dev/null || true)
    if [ -s "$WORKDIR/media-source.sha256" ]; then
        if diff -q "$WORKDIR/media-source.sha256" "$WORKDIR/media-restored.sha256" >/dev/null; then
            echo "media_checksums=OK (byte-identical)"
        else
            echo "RESULT=FAIL media checksums differ" >&2; exit 1
        fi
    fi
fi

echo "RESULT=PASS dump_bytes=$DUMP_BYTES dump_ms=$DUMP_MS restore_ms=$RESTORE_MS media_entries=$MEDIA_ENTRIES"
echo "NOTE: dev-scale dataset only; production-sized RTO/RPO NOT VERIFIED."
