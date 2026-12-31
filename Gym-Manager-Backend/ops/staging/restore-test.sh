#!/usr/bin/env bash
set -euo pipefail

if [[ $# -ne 1 || ! -f "$1" ]]; then
    printf 'Usage: bash %s SNAPSHOT.sql.gz\n' "$0" >&2
    exit 2
fi
gzip -t -- "$1"

restore_password=$(openssl rand -hex 24)
docker_id=$(MYSQL_ROOT_PASSWORD="$restore_password" docker run --rm -d --network none -e MYSQL_ROOT_PASSWORD \
    -e MYSQL_DATABASE=gym_manager_restore_test mysql:8.4)
trap 'docker stop "$docker_id" >/dev/null 2>&1 || true' EXIT

ready=false
for attempt in {1..60}; do
    if docker exec "$docker_id" sh -ec '
        export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"
        exec mysql --protocol=TCP -h 127.0.0.1 -u root gym_manager_restore_test -e "SELECT 1"
    ' >/dev/null 2>&1; then
        ready=true
        break
    fi
    sleep 2
done
if [[ "$ready" != true ]]; then
    printf 'The isolated MySQL instance did not become ready.\n' >&2
    exit 1
fi

gzip -dc -- "$1" | docker exec -i "$docker_id" sh -ec '
    export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"
    exec mysql -u root gym_manager_restore_test
'
docker exec "$docker_id" sh -ec '
    export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"
    exec mysql -u root gym_manager_restore_test --batch \
        -e "SELECT COUNT(*) AS migrations FROM migrations; SELECT COUNT(*) AS restored_users FROM users;"
'
