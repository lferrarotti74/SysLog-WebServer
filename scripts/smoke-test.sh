#!/bin/bash
# Builds and starts a throwaway copy of the stack, checks it end to end and removes it.
# The stack is started from a copy of docker-compose.yml alone, as on a host without the source.
# Safe next to a running installation: own project name, image names, volumes and ports.
# With --coverage it also records which PHP lines ran, into coverage/clover-e2e.xml
# (run scripts/test.sh first: it installs the library that writes the report).
set -euo pipefail
cd "$(dirname "$0")/.."
COVERAGE=${1:-}
PASSWORD_PAGE='/?action=change_password'

PROJECT="syslog-smoke-$$"
WEB="http://127.0.0.1:${SMOKE_WEB_PORT:-18080}"
TMP=$(mktemp -d)
# Long on purpose: with the network name it exceeds 60 characters
SENDER="smoke-$$-sender-with-a-long-name"
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 16)
MYSQL_PASSWORD=$(openssl rand -hex 16)
export MYSQL_ROOT_PASSWORD MYSQL_PASSWORD MYSQL_USER=sysloguser
# Not UTC, so that a time zone PHP does not follow shows up
export MYSQL_DATABASE=syslog TZ=Europe/Vienna SYSLOG_TLS_NAMES=""
TAG=$(cat VERSION)
export TAG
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
if [[ "$COVERAGE" == --coverage ]]; then
  cat >> "$TMP/override.yml" <<YML
    volumes:
      - $PWD/web-frontend/tests/coverage-prepend.php:/coverage-prepend.php:ro
YML
fi
mkdir "$TMP/host"
cp docker-compose.yml "$TMP/host/"
dc() { docker compose -p "$PROJECT" -f "$TMP/host/docker-compose.yml" -f "$TMP/override.yml" "$@"; }

cleanup() {
  status=$?
  [[ "$status" -eq 0 ]] || dc logs --tail 40 || true
  dc down -v >/dev/null 2>&1 || true
  docker image rm "$IMAGE_SYSLOG:$TAG" "$IMAGE_WEB:$TAG" >/dev/null 2>&1 || true
  rm -rf "$TMP"
}
trap cleanup EXIT
fail() { echo "FAIL: $*"; exit 1; }
ok() { echo "ok: $*"; }

docker compose -p "$PROJECT" build
if [[ "$COVERAGE" == --coverage ]]; then
  # The same web image, plus the coverage driver
  docker build -q -t "$IMAGE_WEB:$TAG" - >/dev/null <<DOCKERFILE
FROM $IMAGE_WEB:$TAG
RUN pecl install pcov && docker-php-ext-enable pcov && install -d -o www-data /coverage \\
    && printf '%s\\n' pcov.directory=/var/www/html auto_prepend_file=/coverage-prepend.php \\
       > /usr/local/etc/php/conf.d/zz-coverage.ini
DOCKERFILE
fi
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

web -o /dev/null -d "csrf_token=$(token "$PASSWORD_PAGE")" -d current_password=admin123 \
  -d new_password=Smoke-test-pass1 -d confirm_password=Smoke-test-pass1 "$WEB/?action=change_password"
[[ $(where /) == 200* ]] || fail "dashboard not reachable after the password change"
grep -q SMOKE-tls <<<"$(web "$WEB/")" || fail "dashboard does not show the received message"
ok "dashboard shows received messages"
grep -qF "SysLog-WebServer $TAG" <<<"$(web "$WEB/")" || fail "footer does not show $TAG"
ok "footer shows the version"

web "$WEB/?action=tls_download&file=ca" > "$TMP/download.pem"
cmp -s <(openssl x509 -in "$TMP/ca.pem" -noout -fingerprint) \
       <(openssl x509 -in "$TMP/download.pem" -noout -fingerprint) || fail "downloaded CA differs"
! grep -q PRIVATE "$TMP/download.pem" || fail "download contains a private key"
ok "CA certificate download"

# --- upload, export, cleanup and accounts ---
USERS='/?action=manage_users'
page() { local path=$1; shift; web -L "$WEB$path" "$@"; }
has() { local text=$1 wanted=$2 problem=$3; grep -qF -- "$wanted" <<<"$text" || fail "$problem"; }

cat > "$TMP/import.log" <<'LOG'
<14>1 2026-03-01T10:00:00+00:00 importhost app - - - UPLOAD-one
2026-03-01 10:00:01 importhost UPLOAD-two
<15>Mar  1 10:00:02 importhost app: UPLOAD-debug
LOG
upload() { local file=$1; page '/?action=upload' -F "csrf_token=$(token '/?action=upload')" -F "logfile=@$file"; }
has "$(upload "$TMP/import.log")" 'processed 3 log entries. Skipped: 0 entries from 4 total lines' "upload"
cp "$TMP/import.log" "$TMP/import.csv"
has "$(upload "$TMP/import.csv")" 'Invalid file extension' "wrong extension accepted"
ok "log upload"

export_as() { local format=$1; web "$WEB/?action=export&format=$format&search=UPLOAD-"; }
exported=$(export_as log)
[[ $(grep -c '^<1[45]>1 2026-03-01T1[01]:00:0.* importhost .*UPLOAD-' <<<"$exported") -eq 3 ]] || fail "log export: $exported"
grep -q '2026-03-01T11:00:00+01:00 importhost .*UPLOAD-one' <<<"$exported" || fail "time zone ignored: $exported"
csv=$(export_as csv)
has "$csv" 'ReceivedAt,DeviceReportedTime,Facility,Severity,Host,Program,Message' "CSV header"
[[ $(grep -c importhost <<<"$csv") -eq 3 ]] || fail "CSV export: $csv"
ok "export as log and CSV"

cleanup_logs() { local action=$1; web -d "csrf_token=$(token '/?action=upload')" -d "cleanup_action=$action" "$WEB/"; }
upload "$TMP/import.log" >/dev/null
has "$(cleanup_logs duplicates)" 'Deleted 3 duplicate records' "remove duplicates"
has "$(cleanup_logs debug)" 'debug-level records' "remove debug records"
[[ $(export_as log | grep -c UPLOAD-) -eq 2 ]] || fail "wrong entries left after cleanup"
has "$(cleanup_logs older_180d)" 'older than 6 months' "remove old records"
has "$(cleanup_logs nonsense)" 'Unknown cleanup action' "unknown cleanup"
ok "cleanup"

add_user() {
  local name=$1 email=$2 password=$3 confirm=$4
  web -o /dev/null -d "csrf_token=$(token "$USERS")" -d "username=$name" -d "email=$email" \
    -d "password=$password" -d "confirm_password=$confirm" -d role=viewer "$WEB/?action=create_user"
  page "$USERS"
}
has "$(add_user '' '' x x)" 'Username and password are required' "empty user accepted"
has "$(add_user bob not-an-address x x)" 'Invalid email format' "bad address accepted"
has "$(add_user bob '' one two)" 'Passwords do not match' "mismatch accepted"
users=$(add_user bob '' Bob-password1 Bob-password1)
has "$users" 'created successfully' "user not created"
has "$(add_user bob '' Bob-password1 Bob-password1)" 'Failed to create user' "duplicate user"
ok "user creation"

change() {
  local current=$1 new=$2 confirm=$3
  page "$PASSWORD_PAGE" -d "csrf_token=$(token "$PASSWORD_PAGE")" -d "current_password=$current" \
    -d "new_password=$new" -d "confirm_password=$confirm"
}
has "$(change '' x x)" 'All fields are required' "empty password form"
has "$(change Smoke-test-pass1 Another-pass-1 Another-pass-2)" 'New passwords do not match' "mismatch"
has "$(change Smoke-test-pass1 short short)" 'at least 8 characters' "short password"
has "$(change Smoke-test-pass1 Smoke-test-pass1 Smoke-test-pass1)" 'Choose a new password' "same password"
has "$(change wrong-password Another-pass-1 Another-pass-1)" 'Current password is incorrect' "wrong password"
ok "password change is validated"

admin_jar=$jar
jar="$TMP/viewer"
web -o /dev/null -d "csrf_token=$(token /login.php)" -d login=bob -d password=Bob-password1 "$WEB/login.php"
[[ $(where /) == 200* ]] || fail "new user cannot sign in"
[[ $(where '/?action=export') == 302* ]] || fail "viewer can export"
jar=$admin_jar
ok "viewer can read but not export"

bob_id=$(page "$USERS" | grep -o 'name="user_id" value="[0-9]*"' | grep -o '[0-9]*' | tail -1)
remove_user() {
  local id=$1
  web -o /dev/null -d "csrf_token=$(token "$USERS")" -d "user_id=$id" "$WEB/?action=delete_user"
  page "$USERS"
}
has "$(remove_user "$bob_id")" 'User deleted successfully' "user not deleted"
has "$(remove_user 1)" 'Failed to delete user' "admin deleted"
has "$(remove_user 0)" 'Invalid user ID' "bad id"
ok "user deletion"

has "$(cleanup_logs all)" 'All syslog data has been deleted' "delete all"
ok "delete all data"

# --- browsing, access rules and failures ---
view() { local query=$1; page "/?$query"; }
upload "$TMP/import.log" >/dev/null
upload "$TMP/import.log" >/dev/null
filtered=$(view 'search=UPLOAD-&facility=1&level=6&host=importhost&program=app&date_from=2026-03-01&date_to=2026-03-01&sort=asc&sort_field=ReceivedAt&per_page=25&page=1')
has "$filtered" 'UPLOAD-one' "filtered view"
! grep -qF UPLOAD-debug <<<"$filtered" || fail "severity filter"
for kept in 'value="UPLOAD-"' '<option value="6" selected' '<option value="importhost" selected' 'value="2026-03-01"'; do
  has "$filtered" "$kept" "search form not filled in: $kept"
done
has "$(view 'duplicates=1')" 'UPLOAD-two' "duplicates view"
has "$(view 'level=0')" '<option value="0" selected' "emergency filter not selected"
ok "filters, sorting and pagination"

upload_form=$(page '/?action=upload')
has "$upload_form" 'name="logfile"' "upload form"
has "$(page '/?action=tls')" 'ownload' "TLS page"
[[ $(where '/?action=tls_download&file=server.key') == 404* ]] || fail "private key download"
[[ $(where '/?action=tls_download&file[]=ca') == 404* ]] || fail "array as file name"
for format in csv log; do web -o /dev/null "$WEB/?action=export&format=$format"; done
ok "upload form and TLS page"

jar="$TMP/visitor"
[[ $(where /) == 302*login.php ]] || fail "anonymous visitor not sent to sign in"
sign_in() { local name=$1 password=$2; page /login.php -d "csrf_token=$(token /login.php)" -d "login=$name" -d "password=$password"; }
has "$(sign_in admin wrong-password)" 'Invalid' "wrong password accepted"
has "$(sign_in '' '')" 'name="password"' "empty sign-in"
page /login.php -d csrf_token=wrong -d login=admin -d password=Smoke-test-pass1 >/dev/null
[[ $(where /) == 302* ]] || fail "sign-in without a valid token"
sign_in admin Smoke-test-pass1 >/dev/null
[[ $(where /) == 200* ]] || fail "cannot sign in again"
page /logout.php >/dev/null
[[ $(where /) == 302* ]] || fail "still signed in after logout"
[[ $(where /change_password.php) == 30* ]] || fail "change_password.php does not redirect"
ok "sign-in, failures and sign-out"

jar="$TMP/viewer2"
jar_admin() { jar=$admin_jar; sign_in admin Smoke-test-pass1 >/dev/null; }
jar_admin
has "$(add_user carol carol@example.org Carol-password1 Carol-password1)" 'created successfully' "second viewer"
jar="$TMP/viewer2"
sign_in carol@example.org Carol-password1 >/dev/null
[[ $(where '/?action=manage_users') == 302* ]] || fail "viewer can manage users"
[[ $(where '/?action=tls') == 302* ]] || fail "viewer can open the TLS page"
[[ $(where '/?action=create_user') == 302* ]] || fail "viewer can create users"
ok "viewer is kept out of administration"

jar=$admin_jar
form_token=$(token "$PASSWORD_PAGE")
[[ $(web -o /dev/null -w '%{http_code}' -d csrf_token=wrong -d cleanup_action=all "$WEB/") == 403 ]] \
  || fail "cleanup without a valid token"
page "$PASSWORD_PAGE" -d "csrf_token=$form_token" -d current_password=Smoke-test-pass1 \
  -d new_password=Another-pass-1 -d confirm_password=Another-pass-1 | grep -qF 'successfully updated' \
  || fail "password change"
ok "password change and token checks"

# Without the database the pages still answer, without details of the failure
dc stop mysql >/dev/null 2>&1
for path in / /login.php "$PASSWORD_PAGE" /logout.php; do
  answer=$(web -w '\n%{http_code}' "$WEB$path" || true)
  ! grep -qE 'Stack trace|Fatal error|/var/www' <<<"$answer" || fail "details shown without database on $path"
done
ok "no details shown without the database"

if [[ "$COVERAGE" == --coverage ]]; then
  dc cp web-frontend:/coverage "$TMP/recordings" >/dev/null 2>&1
  mkdir -p coverage
  docker run --rm --user "$(id -u):$(id -g)" -v "$TMP/recordings:/recordings:ro" \
    -v "$PWD:$PWD:ro" --entrypoint php "$IMAGE_WEB:$TAG" -d auto_prepend_file='' \
    "$PWD/web-frontend/tests/coverage-clover.php" /recordings /var/www/html "$PWD/web-frontend/web" \
    > coverage/clover-e2e.xml
  ok "coverage of $(grep -c '<file ' coverage/clover-e2e.xml) PHP files"
fi

dc exec -T web-frontend test ! -e /var/www/html/debug_helper.php || fail "debug helper in the image"
ok "production image has no debug helper"
