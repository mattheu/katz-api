#!/usr/bin/env bash
# Nightly snapshot of the SQLite database into storage/backups, keeping the newest 14.
# Uses sqlite3's online backup, so it is safe while the app is writing.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"

DB="${DB_PATH:-}"
if [ -z "$DB" ] && [ -f "$ROOT/.env" ]; then
    DB="$(sed -n 's/^DB_PATH=//p' "$ROOT/.env" | tail -n 1 | tr -d "\"'")"
fi
DB="${DB:-storage/katz.sqlite}"
case "$DB" in
    /*) ;;
    *) DB="$ROOT/$DB" ;;
esac

if [ ! -f "$DB" ]; then
    echo "backup: no database at $DB" >&2
    exit 1
fi

DEST="$ROOT/storage/backups"
mkdir -p "$DEST"
OUT="$DEST/katz-$(date +%Y%m%d-%H%M).sqlite"

sqlite3 "$DB" ".backup '$OUT'"
# The copy inherits WAL mode; switch it back so it is one self-contained file.
sqlite3 "$OUT" 'PRAGMA journal_mode=DELETE;' > /dev/null
# sqlite3 doesn't always exit non-zero when a dot-command fails, so check the copy.
if [ "$(sqlite3 "$OUT" 'PRAGMA quick_check;')" != "ok" ]; then
    echo "backup: $OUT failed its integrity check" >&2
    rm -f "$OUT" "$OUT-wal" "$OUT-shm"
    exit 1
fi
# quick_check passes on an empty file, so also prove the schema came across.
if [ ! -s "$OUT" ] || ! sqlite3 "$OUT" 'SELECT count(*) FROM schema_migrations;' > /dev/null; then
    echo "backup: $OUT is empty or missing the schema" >&2
    rm -f "$OUT" "$OUT-wal" "$OUT-shm"
    exit 1
fi
# Some builds (macOS's) leave an empty -shm behind even after leaving WAL mode.
rm -f "$OUT-wal" "$OUT-shm"

# Names sort by date, so everything after the 14th newest goes.
ls -1 "$DEST"/katz-*.sqlite | sort -r | tail -n +15 | while read -r old; do
    rm -f "$old"
done

echo "backup: wrote $OUT"
