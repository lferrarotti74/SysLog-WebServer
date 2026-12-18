#!/bin/bash
# Upgrades an existing MySQL 8.0 data volume step by step: 8.0 -> 8.4 -> 9.7 -> 26.10.
# Not needed for new installations. Run from the project directory: ./scripts/upgrade-mysql.sh
set -euo pipefail
cd "$(dirname "$0")/.."
set -a; . ./.env; set +a
: "${MYSQL_ROOT_PASSWORD:?}" "${MYSQL_USER:?}" "${MYSQL_PASSWORD:?}"

PROJECT=${COMPOSE_PROJECT_NAME:-$(basename "$PWD" | tr '[:upper:]' '[:lower:]')}
VOLUME=${1:-${PROJECT}_mysql-data}
STAMP=$(date +%Y%m%d-%H%M%S)
BACKUP=$HOME/syslog-db-backup-$STAMP
TMP=syslog-mysql-upgrade

docker volume inspect "$VOLUME" >/dev/null || { echo "Volume $VOLUME not found"; exit 1; }
current=$(docker run --rm -v "$VOLUME":/d:ro alpine:3.25 sh -c \
  'grep -o "\"version\":\"[0-9]*\.[0-9]*" /d/mysql_upgrade_history 2>/dev/null | tail -1 | cut -d\" -f4')
current=${current:-8.0}
echo "Data volume $VOLUME is at MySQL $current"
[[ "$current" = 26.10 ]] && { echo "Nothing to do"; exit 0; }

trap 'docker rm -f $TMP >/dev/null 2>&1 || true' EXIT
sql() { docker exec -i $TMP sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot -N'; }
start() {
  local version=$1
  echo "== starting MySQL $version"
  docker run -d --name $TMP -e MYSQL_ROOT_PASSWORD -v "$VOLUME":/var/lib/mysql mysql:"$version" >/dev/null
  for _ in $(seq 180); do
    [[ "$(docker inspect -f '{{.State.Running}}' $TMP)" = true ]] || { docker logs --tail 30 $TMP; exit 1; }
    echo 'select 1' | sql >/dev/null 2>&1 && return 0
    sleep 2
  done
  docker logs --tail 30 $TMP; echo "MySQL $version did not become ready"; exit 1
}
stop() { echo 'set global innodb_fast_shutdown=0' | sql; docker stop -t 300 $TMP >/dev/null; docker rm $TMP >/dev/null; }

export MYSQL_ROOT_PASSWORD
docker compose stop syslog-server mysql

echo "== copying the volume to ${VOLUME}-backup-$STAMP"
docker run --rm -v "$VOLUME":/from:ro -v "${VOLUME}-backup-$STAMP":/to alpine:3.25 cp -a /from/. /to/

if [[ "$current" = 8.0 ]]; then
  start 8.0
  mkdir -p "$BACKUP" && chmod 700 "$BACKUP"
  docker exec $TMP sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqldump -uroot --all-databases --single-transaction --routines --triggers --events' | gzip > "$BACKUP/all.sql.gz"
  echo "== SQL dump written to $BACKUP"
  # MySQL 9 removed mysql_native_password, so move the accounts while 8.0 still runs
  sql <<SQL
ALTER USER IF EXISTS 'root'@'localhost' IDENTIFIED WITH caching_sha2_password BY '$MYSQL_ROOT_PASSWORD';
ALTER USER IF EXISTS 'root'@'%' IDENTIFIED WITH caching_sha2_password BY '$MYSQL_ROOT_PASSWORD';
ALTER USER IF EXISTS '$MYSQL_USER'@'%' IDENTIFIED WITH caching_sha2_password BY '$MYSQL_PASSWORD';
SQL
  left=$(echo "select concat(user,'@',host) from mysql.user where plugin='mysql_native_password'" | sql)
  [[ -z "$left" ]] || { echo "Move these accounts to caching_sha2_password first: $left"; exit 1; }
  stop
  current=8.4_next
fi

for version in 8.4 9.7 26.10; do
  case "$current:$version" in
    9.7:8.4|9.7:9.7|8.4:8.4) continue ;;
    *) ;;
  esac
  start "$version"; stop
done

echo "Upgrade finished. Start the stack with: docker compose up -d --build"
