#!/bin/sh
# Creates the private CA and the MySQL server certificate. Safe to run on every start:
# it only does something when a certificate is missing or expires within 30 days.
set -eu
CA=/pki/ca          # CA key, only this service can see it
SERVER=/pki/server  # read by MySQL
TRUST=/pki/trust    # public CA certificate, read by clients
MONTH=2592000

command -v openssl >/dev/null || apk add --no-cache -q openssl

valid() { [ -f "$1" ] && openssl x509 -checkend "$MONTH" -noout -in "$1" >/dev/null; }

if ! valid "$CA/ca.pem" || [ ! -f "$CA/ca.key" ]; then
  echo "certs: creating CA"
  openssl req -x509 -newkey rsa:4096 -nodes -days 3650 -subj "/CN=SysLog-WebServer DB CA" \
    -addext "basicConstraints=critical,CA:TRUE" -addext "keyUsage=critical,keyCertSign,cRLSign" \
    -keyout "$CA/ca.key" -out "$CA/ca.pem"
  chmod 600 "$CA/ca.key"
  rm -f "$SERVER/server.pem"
fi

if ! valid "$SERVER/server.pem" || ! openssl verify -CAfile "$CA/ca.pem" "$SERVER/server.pem" >/dev/null 2>&1; then
  echo "certs: creating MySQL server certificate"
  printf 'subjectAltName=DNS:mysql,DNS:syslog-mysql,DNS:localhost,IP:127.0.0.1\nextendedKeyUsage=serverAuth\n' > /tmp/ext
  openssl req -newkey rsa:2048 -nodes -subj "/CN=mysql" -keyout "$SERVER/server.key" -out /tmp/server.csr
  openssl x509 -req -in /tmp/server.csr -CA "$CA/ca.pem" -CAkey "$CA/ca.key" -CAcreateserial \
    -days 825 -extfile /tmp/ext -out "$SERVER/server.pem"
fi

cp "$CA/ca.pem" "$SERVER/ca.pem"
cp "$CA/ca.pem" "$TRUST/ca.pem"
chmod 644 "$SERVER/ca.pem" "$SERVER/server.pem" "$TRUST/ca.pem"
chmod 600 "$SERVER/server.key"
chown 999:999 "$SERVER/server.key"   # the mysql user in the official image
echo "certs: ready"
