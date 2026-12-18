#!/bin/bash
set -e

# Set variables to avoid issues with parameter expansion
DB_NAME="${MYSQL_DATABASE:-syslog}"
DB_USER="${MYSQL_USER:-sysloguser}"
DB_PASS="${MYSQL_PASSWORD:-syslogpassword}"

# Use the MYSQL_ROOT_PASSWORD environment variable for authentication
mysql -u root -p"${MYSQL_ROOT_PASSWORD}" << EOF
CREATE DATABASE IF NOT EXISTS ${DB_NAME};
CREATE USER IF NOT EXISTS '${DB_USER}'@'%' IDENTIFIED BY '${DB_PASS}';
GRANT ALL PRIVILEGES ON ${DB_NAME}.* TO '${DB_USER}'@'%';
FLUSH PRIVILEGES;
EOF

echo "MySQL initialization completed successfully"