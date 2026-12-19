#!/bin/bash
# Builds and starts a throwaway copy of the stack, checks it end to end and removes it.
# The stack is started from a copy of docker-compose.yml alone, as on a host without the source.
# Safe next to a running installation: own project name, image names, volumes and ports.
set -euo pipefail
cd "$(dirname "$0")/.."

PROJECT="syslog-smoke-$$"
WEB="http://127.0.0.1:${SMOKE_WEB_PORT:-18080}"
TMP=$(mktemp -d)
# Long on purpose: with the network name it exceeds 60 characters
SENDER="smoke-$$-sender-with-a-long-name"
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 16)
MYSQL_PASSWORD=$(openssl rand -hex 16)
export MYSQL_ROOT_PASSWORD MYSQL_PASSWORD MYSQL_USER=sysloguser
export MYSQL_DATABASE=syslog TZ=UTC SYSLOG_TLS_NAMES=""
APP_VERSION=$(cat VERSION)
export APP_VERSION
export IMAGE_SYSLOG="$PROJECT/syslog-server" IMAGE_WEB="$PROJECT/syslog-web"

cat > "$TMP/override.yml" <<YML
services:
  syslog-server:
    container_name: !reset null
    ports: !reset []
  mysql:
    container_name: !reset null
    networks:
      syslog-network:
        aliases: [syslog-mysql]
  web-frontend:
    container_name: !reset null
    ports: !override ["127.0.0.1:${SMOKE_WEB_PORT:-18080}:80"]
YML
mkdir "$TMP/host"
cp docker-compose.yml "$TMP/host/"
dc() { docker compose -p "$PROJECT" -f "$TMP/host/docker-compose.yml" -f "$TMP/override.yml" "$@"; }

cleanup() {
  status=$?
  [[ "$status" -eq 0 ]] || dc logs --tail 40 || true
  dc down -v >/dev/null 2>&1 || true
  docker image rm "$IMAGE_SYSLOG:$APP_VERSION" "$IMAGE_WEB:$APP_VERSION" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT
fail() { echo "FAIL: $*"; exit 1; }
ok() { echo "ok: $*"; }

docker compose -p "$PROJECT" build
dc up -d --no-build --wait

# --- receiving logs, from a separate container as a device would ---
dc cp syslog-server:/syslog-tls/ca.pem "$TMP/ca.pem"
chmod 644 "$TMP/ca.pem"
docker run --rm --network "${PROJECT}_syslog-network" --name "$SENDER" \
  -v "$TMP/ca.pem:/ca.pem:ro" alpine:3.25 sh -c '
  apk add -q openssl
  msg() { kind=$1; echo "<14>$(date "+%b %e %T") probehost smoke: SMOKE-$kind"; }
  (msg tcp; sleep 1) | timeout 5 nc syslog-server 514 || true
  echo "<14>$(date "+%b %e %T") probehost smoke-application-with-a-tag-much-longer-than-sixty-characters-in-total: SMOKE-longtag" \
    | timeout 5 nc syslog-server 514 || true
  msg udp | timeout 3 nc -u -w 1 syslog-server 514 || true
  (msg tls; sleep 2) | timeout 10 openssl s_client -quiet -no_ign_eof \
    -connect syslog-server:1514 -CAfile /ca.pem -verify_return_error 2>/dev/null'
# Wait for all three to reach the database
for _ in $(seq 15); do
  sleep 2
  rows=$(dc exec -T mysql sh -c 'MYSQL_PWD=$MYSQL_ROOT_PASSWORD mysql -N -uroot syslog -e \
  "SELECT TRIM(Message), FromHost FROM SystemEvents WHERE Message LIKE \"%SMOKE-%\""')
  [[ "$(grep -c SMOKE- <<<"$rows")" -lt 4 ]] || break
done
for kind in tcp udp tls longtag; do
  line=$(grep "SMOKE-$kind" <<<"$rows") || fail "message over $kind was not stored. Stored: ${rows:-nothing}"
  grep -q "$SENDER" <<<"$line" || fail "wrong sender for $kind: $line"
  ok "message over $kind stored with the sender's address"
done

# --- web interface ---
jar="$TMP/jar"
web() { curl -s -c "$jar" -b "$jar" "$@"; }
token() { local path=$1; web "$WEB$path" | sed -n 's/.*name="csrf_token" value="\([^"]*\)".*/\1/p' | head -1; }
where() { local path=$1; web -o /dev/null -w '%{http_code} %{redirect_url}' "$WEB$path"; }

web -o /dev/null -d "csrf_token=$(token /login.php)" -d login=admin -d password=admin123 "$WEB/login.php"
[[ $(where /) == *action=change_password ]] || fail "default password was not forced to change"
ok "default password has to be changed"

web -o /dev/null -d "csrf_token=$(token '/?action=change_password')" -d current_password=admin123 \
  -d new_password=Smoke-test-pass1 -d confirm_password=Smoke-test-pass1 "$WEB/?action=change_password"
[[ $(where /) == 200* ]] || fail "dashboard not reachable after the password change"
grep -q SMOKE-tls <<<"$(web "$WEB/")" || fail "dashboard does not show the received message"
ok "dashboard shows received messages"
grep -qF "SysLog-WebServer $APP_VERSION" <<<"$(web "$WEB/")" || fail "footer does not show $APP_VERSION"
ok "footer shows the version"

web "$WEB/?action=tls_download&file=ca" > "$TMP/download.pem"
cmp -s <(openssl x509 -in "$TMP/ca.pem" -noout -fingerprint) \
       <(openssl x509 -in "$TMP/download.pem" -noout -fingerprint) || fail "downloaded CA differs"
! grep -q PRIVATE "$TMP/download.pem" || fail "download contains a private key"
ok "CA certificate download"

dc exec -T web-frontend test ! -e /var/www/html/debug_helper.php || fail "debug helper in the image"
ok "production image has no debug helper"
