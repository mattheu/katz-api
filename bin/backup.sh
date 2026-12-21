#!/usr/bin/env bash
# Nightly dump of the MySQL database into storage/backups, keeping the newest 14.
# --single-transaction gives a consistent snapshot without locking the app out.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"

# The app's own config code reads the settings, so .env is parsed exactly as the
# app parses it. It prints the database name, then a MySQL option file.
SETTINGS="$(php -r '
    require $argv[1] . "/vendor/autoload.php";
    Dotenv\Dotenv::createImmutable($argv[1])->safeLoad();
    $db = Katz\Config::db("");
    if ($db["database"] === "" || $db["username"] === "") {
        fwrite(STDERR, "backup: DB_NAME and DB_USER must be set\n");
        exit(1);
    }
    $quote = fn ($v) => "\"" . addcslashes((string) $v, "\\\"") . "\"";
    echo $db["database"], "\n[client]\n",
        "host=", $quote($db["host"]), "\n",
        "port=", $db["port"], "\n",
        "user=", $quote($db["username"]), "\n",
        "password=", $quote($db["password"]), "\n";
' "$ROOT")"
NAME="${SETTINGS%%$'\n'*}"

DEST="$ROOT/storage/backups"
mkdir -p "$DEST"
OUT="$DEST/katz-$(date +%Y%m%d-%H%M%S).sql.gz"

# Credentials go in a private file, not on the command line where ps can see them.
CNF="$(mktemp)"
trap 'rm -f "$CNF"' EXIT
chmod 600 "$CNF"
printf '%s\n' "${SETTINGS#*$'\n'}" > "$CNF"

# --no-tablespaces: Forge's database users lack the PROCESS privilege it would need.
if ! mysqldump --defaults-extra-file="$CNF" --single-transaction --no-tablespaces "$NAME" | gzip > "$OUT"; then
    echo "backup: mysqldump failed" >&2
    rm -f "$OUT"
    exit 1
fi
# mysqldump ends a complete dump with this line, so its absence means a cut-off copy.
if ! gzip -dc "$OUT" | tail -n 1 | grep -q '^-- Dump completed' \
    || ! gzip -dc "$OUT" | grep -q 'CREATE TABLE `schema_migrations`'; then
    echo "backup: $OUT is incomplete or missing the schema" >&2
    rm -f "$OUT"
    exit 1
fi

# Names sort by date, so everything after the 14th newest goes.
ls -1 "$DEST"/katz-*.sql.gz | sort -r | tail -n +15 | while read -r old; do
    rm -f "$old"
done

echo "backup: wrote $OUT"
