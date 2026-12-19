# Database, TLS, upgrades and log data

## Versions
MySQL 26.10 (Innovation release) and Alpine 3.25, pinned by tag. To move on, change the tag,
rebuild with `docker compose build --pull`, send a test message and check it reaches the database.
MySQL data cannot be downgraded, so back it up before changing the MySQL tag.
Innovation releases have short support; MySQL 9.7 is the long-term support line, but data that
has been opened by 26.10 cannot go back to it.

## Database TLS: automatic (default)
Nothing to do. On every `docker compose up` the `certs` service checks the certificates and
creates or renews them when missing or within 30 days of expiry.

| Volume     | Content                           | Used by            |
|------------|-----------------------------------|--------------------|
| `db-ca`    | CA certificate and private key    | `certs` only       |
| `db-tls`   | server certificate and key        | `mysql`            |
| `db-trust` | CA certificate (public)           | `syslog-server`    |

After a renewal, restart to load it: `docker compose restart mysql syslog-server`.
To start over: `docker compose down`, remove the `db-ca`, `db-tls` and `db-trust` volumes, `up` again.

`rsyslog` connects with TLS. The web app connects over the internal Docker network without it.

## Database TLS: manual (your own certificates)
On a host without the source, first download the override file you need from `docs/` in the repository.
The server certificate must name `mysql` and `syslog-mysql`.

```bash
mkdir -p certs/manual && cd certs/manual
openssl req -x509 -newkey rsa:4096 -nodes -days 3650 -subj "/CN=My DB CA" \
  -addext "basicConstraints=critical,CA:TRUE" -addext "keyUsage=critical,keyCertSign,cRLSign" \
  -keyout ca.key -out ca.pem
printf 'subjectAltName=DNS:mysql,DNS:syslog-mysql,DNS:localhost\nextendedKeyUsage=serverAuth\n' > ext
openssl req -newkey rsa:2048 -nodes -subj "/CN=mysql" -keyout server.key -out server.csr
openssl x509 -req -in server.csr -CA ca.pem -CAkey ca.key -CAcreateserial -days 825 -extfile ext -out server.pem
rm server.csr ext
# MySQL gets its certificate and key, clients only the public CA certificate
mkdir server trust && cp ca.pem trust/ && cp ca.pem server/ && mv server.pem server.key server/
chmod 644 */*.pem && sudo chown 999:999 server/server.key && sudo chmod 600 server/server.key
cd ../..
docker compose -f docker-compose.yml -f docs/manual-certificates.yml up -d
```
Keep `ca.key` somewhere safe. Renewal is up to you.

## Syslog over TLS (port 1514)
The `certs` service creates a CA and server certificate unique to each installation. They are kept
in the `syslog-ca` (CA key) and `syslog-tls` volumes, so restarts and image updates reuse them.
No key is stored in the image.

1. Put the names or IPs your devices use in `.env`, then `docker compose up -d`:
   `SYSLOG_TLS_NAMES=logs.example.lan,192.0.2.10`
2. Install the public CA certificate on your devices. Admins can download it in the web UI
   (**TLS Certificate**), which also shows names, expiry and fingerprint. Or from a terminal:
   `docker compose cp syslog-server:/syslog-tls/ca.pem ./syslog-ca.pem`
3. Check it (use one of your names):
   `openssl s_client -connect logs.example.lan:1514 -CAfile syslog-ca.pem -verify_return_error </dev/null`

The server certificate lasts 825 days and is renewed from the same CA within 30 days of expiry,
so devices need no change. This happens only on `docker compose up`, followed by
`docker compose restart syslog-server`; on a long-running server do both now and then.
The CA lasts 10 years.

**New keys on purpose** (every device then needs the new CA certificate):
```bash
docker compose run --rm certs sh -c 'rm -f /pki/syslog-ca/* /pki/syslog/*; sh /generate.sh'
docker compose restart syslog-server
```

The web UI reads the `syslog-public` volume, where `syslog-server` puts public certificates only.

**Your own certificate:** put `server.pem`, `server.key` and, to offer it for download, `ca.pem` in `certs/manual/syslog/`, then
`docker compose -f docker-compose.yml -f docs/manual-syslog-certificate.yml up -d`.

## New installation
Create `.env` (see README), then `docker compose up -d --build`. The first login is the `admin`
account created by `syslog-server/scripts/mysql-schema.sql`: you must set a new password at first sign-in.

## Upgrading an existing MySQL 8.0 installation
1. Back up the project folder.
2. Copy in the new files. If your `docker-compose.yml` uses `external: true` volumes, keep those names.
3. Run `./scripts/upgrade-mysql.sh` (optionally with the data volume name). It copies the volume,
   writes a SQL dump to `~/syslog-db-backup-*`, moves the accounts to `caching_sha2_password`
   and upgrades 8.0 -> 8.4 -> 9.7 -> 26.10.
4. `docker compose up -d --build`, then send a test message.

To go back: restore the old project files and copy the `*-backup-*` volume over the data volume.
Messages received during the upgrade are lost.

## Export and import (admin)
- **Export .log** / **Export CSV**, next to Search, export what the current filters select.
- `.log` (RFC5424) can be imported again on the upload page. Limit 50 MB per file.
- An import sets "Received At" to the import time and keeps the device time. Tick **Keep original times**
  to restore "Received At" from an exported `.log` (older exports fall back to the device time). Messages are cut at
  1000 characters. Importing into a database that already has the entries duplicates them.

## Test dataset
`./scripts/dataset.sh save [name]` and `./scripts/dataset.sh load [name]` keep an exact copy of the
log table in `datasets/` (ignored by git). It contains real data: do not share it.
