#!/bin/bash
# Save the log table as a reusable test dataset, or load it back.
#   ./scripts/dataset.sh save [name]     ./scripts/dataset.sh load [name]
# Datasets hold real log data: they stay in datasets/, which git ignores.
set -euo pipefail
cd "$(dirname "$0")/.."
FILE=datasets/${2:-logs}.sql.gz
run() {
  local command=$1
  docker compose exec -T mysql sh -c "export MYSQL_PWD=\"\$MYSQL_ROOT_PASSWORD\"; $command"
}

case "${1:-}" in
  save)
    mkdir -p datasets; umask 077
    run 'mysqldump -uroot --single-transaction --no-create-info --skip-triggers --complete-insert --no-tablespaces --set-gtid-purged=OFF "$MYSQL_DATABASE" SystemEvents' | gzip > "$FILE.tmp"
    mv "$FILE.tmp" "$FILE"
    echo "Saved $FILE ($(du -h "$FILE" | cut -f1))" ;;
  load)
    [[ -f "$FILE" ]] || { echo "No dataset at $FILE"; exit 1; }
    read -rp "This REPLACES all log entries in this database with $FILE. Type yes: " answer
    [[ "$answer" = yes ]] || exit 1
    { echo 'TRUNCATE TABLE SystemEvents;'; gunzip -c "$FILE"; } | run 'mysql -uroot "$MYSQL_DATABASE"'
    run 'mysql -uroot "$MYSQL_DATABASE" -e "SELECT COUNT(*) AS entries FROM SystemEvents"' ;;
  *) echo "Usage: $0 save|load [name]"; exit 1 ;;
esac
