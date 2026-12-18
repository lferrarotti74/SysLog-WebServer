#!/bin/sh
set -e

USER=${MYSQL_USER:-sysloguser}
PASSWORD=${MYSQL_PASSWORD:-syslogpassword}
DATABASE=${MYSQL_DATABASE:-syslog}

echo "Starting syslog server..."

# Trust the CA that signed the MySQL certificate
cp /db-trust/ca.pem /usr/local/share/ca-certificates/syslog-db-ca.crt
update-ca-certificates >/dev/null 2>&1

# Port 1514 certificate, created by the "certs" service (or mounted by you)
if [ ! -s /syslog-tls/server.pem ] || [ ! -s /syslog-tls/server.key ]; then
  echo "Error: /syslog-tls/server.pem and server.key are required" >&2
  exit 1
fi

# Copy the public certificates (never the key) to the volume the web UI reads
mkdir -p /syslog-public
rm -f /syslog-public/*.pem
certificates() { awk '/^-----BEGIN CERTIFICATE-----/{p=1} p{print} /^-----END CERTIFICATE-----/{p=0}' "$@"; }
certificates /syslog-tls/server.pem | awk '{print} /^-----END/{exit}' > /syslog-public/server.pem
certificates /syslog-tls/server.pem > /syslog-public/fullchain.pem
if [ -s /syslog-tls/ca.pem ]; then
  certificates /syslog-tls/ca.pem > /syslog-public/ca.pem
  cat /syslog-public/ca.pem >> /syslog-public/fullchain.pem
fi
chmod 755 /syslog-public
chmod 644 /syslog-public/*.pem

# Create necessary directories
mkdir -p /var/log/rsyslog
chmod 755 /var/log/rsyslog

# Wait for MySQL to be ready
echo "Waiting for MySQL to be ready..."
MAX_RETRIES=120  # Increased from 60 to 120
counter=0
MYSQL_UP=false

wait_for_mysql() {
  local retries=0
  local max_local_retries=3
  
  while [ $retries -lt $max_local_retries ]; do
    if mariadb -h syslog-mysql -u ${MYSQL_USER:-sysloguser} -p${MYSQL_PASSWORD:-syslogpassword} --connect-timeout=5 -e "SELECT 1;" >/dev/null 2>&1; then
      return 0
    fi
    retries=$((retries+1))
    sleep 2
  done
  return 1
}

while [ $counter -lt $MAX_RETRIES ] && [ "$MYSQL_UP" = false ]; do
  echo "Attempt $counter/$MAX_RETRIES: Checking MySQL connection..."
  
  if wait_for_mysql; then
    echo "MySQL is ready!"
    MYSQL_UP=true
    break
  fi
  
  counter=$((counter+1))
  echo "MySQL not ready yet, waiting 5 seconds before retry..."
  sleep 5
done

if [ "$MYSQL_UP" = false ]; then
  echo "Error: MySQL not available after $MAX_RETRIES attempts, giving up" >&2
  exit 1
fi

# Verify database exists
echo "Verifying database exists..."
if ! mariadb -h syslog-mysql -u ${USER} -p${PASSWORD} -e "USE $DATABASE;" >/dev/null 2>&1; then
  echo "Database $DATABASE does not exist. Creating..."
  mariadb -h syslog-mysql -u ${USER} -p${PASSWORD} -e "CREATE DATABASE IF NOT EXISTS $DATABASE;"
fi

# Make sure the database schema is properly applied
echo "Verifying database schema..."
if ! mariadb -h syslog-mysql -u ${USER} -p${PASSWORD} syslog -e "DESCRIBE SystemEvents;" >/dev/null 2>&1; then
  echo "Table not found, creating schema..."
  mariadb -h syslog-mysql -u ${USER} -p${PASSWORD} syslog < /tmp/mysql-schema.sql
fi

# Databases created by earlier versions have 60-character columns, which made MySQL reject
# messages from long host names or tags. Widen them once.
for column in FromHost SysLogTag ProgramName; do
  short=$(mariadb -h syslog-mysql -u ${USER} -p${PASSWORD} -N syslog -e "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'SystemEvents' AND COLUMN_NAME = '$column' AND CHARACTER_MAXIMUM_LENGTH < 255;")
  if [ "$short" = "1" ]; then
    echo "Widening SystemEvents.$column to 255 characters..."
    mariadb -h syslog-mysql -u ${USER} -p${PASSWORD} syslog -e "ALTER TABLE SystemEvents MODIFY $column varchar(255) NULL;"
  fi
done

# Replace placeholders in rsyslog.conf with environment variables

sed -i "s/DB_NAME/${MYSQL_DATABASE}/g" /etc/rsyslog.conf
sed -i "s/DB_USER/${MYSQL_USER}/g" /etc/rsyslog.conf
sed -i "s/DB_PASSWORD/${MYSQL_PASSWORD}/g" /etc/rsyslog.conf

# rsyslog needs a CA file: with your own certificate and no ca.pem, the certificate itself will do
TLS_CA_FILE=/syslog-tls/ca.pem
[ -s "$TLS_CA_FILE" ] || TLS_CA_FILE=/syslog-tls/server.pem
sed -i "s|TLS_CA_FILE|$TLS_CA_FILE|g" /etc/rsyslog.conf

# Add a brief pause to ensure everything is ready
echo "Database verification complete. Pausing briefly before starting services..."
sleep 5

# Start supervisord
echo "Starting services..."
exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/supervisord.conf