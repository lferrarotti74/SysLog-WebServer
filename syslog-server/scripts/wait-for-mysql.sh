#!/bin/bash
set -e

host="mysql"  # Service name in docker-compose
backup_host="syslog-mysql"  # Container name as fallback
user=${MYSQL_USER:-sysloguser}
password=${MYSQL_PASSWORD:-syslogpassword}
database=${MYSQL_DATABASE:-syslog}
max_retries=120
counter=0

echo "Waiting for MySQL to be available..."

while [[ $counter -lt $max_retries ]]; do
  echo "Attempt $counter/$max_retries: Trying primary hostname ($host)..."
  
  if mariadb -h "$host" -u "$user" -p"$password" --connect-timeout=5 -e "SELECT 1;" >/dev/null 2>&1; then
    echo "Success! Connected to MySQL at $host"
    exit 0
  fi
  
  echo "Trying backup hostname ($backup_host)..."
  if mariadb -h "$backup_host" -u "$user" -p"$password" --connect-timeout=5 -e "SELECT 1;" >/dev/null 2>&1; then
    echo "Success! Connected to MySQL at $backup_host"
    # Set an environment variable so other scripts know which hostname worked
    export MYSQL_HOST="$backup_host"
    exit 0
  fi
  
  counter=$((counter+1))
  echo "MySQL not ready yet, waiting 5 seconds before retry..."
  sleep 5
done

echo "Error: MySQL not available after $max_retries attempts, giving up" >&2
exit 1