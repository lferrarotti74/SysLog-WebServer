#!/bin/sh
# Creates the private CAs and server certificates, unique to this installation:
#   - MySQL (used between rsyslog and the database)
#   - syslog over TLS on port 1514 (devices need its public CA certificate)
# Safe to run on every start: it only does something when a certificate is missing,
# expires within 30 days, or SYSLOG_TLS_NAMES has changed.
set -eu
umask 077
MONTH=2592000

command -v openssl >/dev/null || apk add --no-cache -q openssl

valid() {
  cert=$1
  [ -f "$cert" ] && openssl x509 -checkend "$MONTH" -noout -in "$cert" >/dev/null
}

# make_ca <dir> <common name> <server cert to drop if the CA is new>
make_ca() {
  ca_dir=$1 ca_name=$2 old_server=$3
  if ! valid "$ca_dir/ca.pem" || [ ! -f "$ca_dir/ca.key" ]; then
    echo "certs: creating CA '$ca_name'"
    openssl req -x509 -newkey rsa:4096 -nodes -days 3650 -subj "/CN=$ca_name" \
      -addext "basicConstraints=critical,CA:TRUE" -addext "keyUsage=critical,keyCertSign,cRLSign" \
      -keyout "$ca_dir/ca.key" -out "$ca_dir/ca.pem"
    rm -f "$old_server"
  fi
}

# make_server <CA dir> <output dir> <common name> <subjectAltName list>
make_server() {
  issuer=$1 out=$2 cn=$3 san=$4
  if valid "$out/server.pem" && [ -f "$out/server.key" ] \
     && openssl verify -CAfile "$issuer/ca.pem" "$out/server.pem" >/dev/null 2>&1 \
     && [ "$(cat "$out/names" 2>/dev/null)" = "$san" ]; then
    return 0
  fi
  echo "certs: creating server certificate for $san"
  printf 'subjectAltName=%s\nextendedKeyUsage=serverAuth\n' "$san" > /tmp/ext
  openssl req -newkey rsa:2048 -nodes -subj "/CN=$cn" -keyout "$out/server.key" -out /tmp/server.csr
  openssl x509 -req -in /tmp/server.csr -CA "$issuer/ca.pem" -CAkey "$issuer/ca.key" -CAcreateserial \
    -days 825 -extfile /tmp/ext -out "$out/server.pem"
  printf '%s\n' "$san" > "$out/names"
}

# --- MySQL ---
make_ca /pki/ca "SysLog-WebServer DB CA" /pki/server/server.pem
make_server /pki/ca /pki/server mysql "DNS:mysql,DNS:syslog-mysql,DNS:localhost,IP:127.0.0.1"
cp /pki/ca/ca.pem /pki/server/ca.pem
cp /pki/ca/ca.pem /pki/trust/ca.pem
chmod 644 /pki/server/ca.pem /pki/server/server.pem /pki/trust/ca.pem
chmod 600 /pki/server/server.key
chown 999:999 /pki/server/server.key   # the mysql user in the official image

# --- Syslog over TLS ---
SAN="DNS:syslog-server,DNS:localhost,IP:127.0.0.1"
for name in $(printf '%s' "${SYSLOG_TLS_NAMES:-}" | tr ',' ' '); do
  case "$name" in
    *:*) SAN="$SAN,IP:$name" ;;          # IPv6
    *[!0-9.]*) SAN="$SAN,DNS:$name" ;;   # host name
    *) SAN="$SAN,IP:$name" ;;            # IPv4
  esac
done
make_ca /pki/syslog-ca "SysLog-WebServer Syslog CA" /pki/syslog/server.pem
make_server /pki/syslog-ca /pki/syslog syslog-server "$SAN"
cp /pki/syslog-ca/ca.pem /pki/syslog/ca.pem
chmod 644 /pki/syslog/ca.pem /pki/syslog/server.pem
chmod 600 /pki/syslog/server.key
echo "certs: ready"
