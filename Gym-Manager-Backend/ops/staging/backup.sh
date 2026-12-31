#!/usr/bin/env bash
set -euo pipefail
umask 077

if [[ $# -ne 2 || ! -r "$1" || ! -d "$2" ]]; then
    printf 'Usage: bash %s STAGING_ENV_FILE EXISTING_BACKUP_DIR\n' "$0" >&2
    exit 2
fi

here=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
backup=$(mktemp "$2/gym-manager-$(date -u +%Y%m%dT%H%M%SZ)-XXXXXXXX")
trap 'rm -f -- "$backup"' EXIT

docker compose --env-file "$1" -f "$here/compose.yml" exec -T db sh -ec '
    export MYSQL_PWD="$MYSQL_PASSWORD"
    exec mysqldump --user="$MYSQL_USER" --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --skip-add-drop-table -- "$MYSQL_DATABASE"
' | gzip -c > "$backup"
gzip -t "$backup"
mv -- "$backup" "$backup.sql.gz"
printf '%s\n' "$backup.sql.gz"
