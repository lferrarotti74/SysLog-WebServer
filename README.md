# SysLog-WebServer

A self-hosted syslog server with a web viewer: `rsyslog` receives messages, MySQL stores them,
and a PHP application lets you search and manage them.

## Features
- Syslog over UDP and TCP (514) and TLS (1514)
- Search and filters (text, facility, program, host, severity, dates, only duplicates)
- Compact pagination and optional auto refresh (page 1, stops after 10 minutes)
- Admin tools: import, export (`.log` and CSV), cleanup, duplicate removal, user management
- Admin page to download the public TLS certificates and check names, expiry and fingerprint
- TLS between `rsyslog` and MySQL and on port 1514, with certificates created per installation

## Quick start
Requires Docker with Compose v2.

1. Create `.env` in the project folder, with your own passwords:
   ```ini
   MYSQL_ROOT_PASSWORD=change-me
   MYSQL_USER=sysloguser
   MYSQL_PASSWORD=change-me-too
   MYSQL_DATABASE=syslog
   TZ=Europe/Vienna
   # Names and/or IPs your devices use for TLS on port 1514, comma separated (IP only is fine)
   SYSLOG_TLS_NAMES=logs.example.lan,192.168.1.50
   ```
2. Start the stack:
   ```bash
   docker compose up -d --build
   ```
3. Open <http://localhost:8080>, sign in as `admin` / `admin123`. You must set your own password before you can continue.
4. Send a test message:
   ```bash
   logger -n 127.0.0.1 -P 514 -d "hello syslog"
   ```

> Keep `MYSQL_DATABASE=syslog`: parts of the setup still expect that name.

## Services
| Service         | Image                  | Ports                     | Purpose                        |
|-----------------|------------------------|---------------------------|--------------------------------|
| `certs`         | `alpine:3.25`          | none                      | Creates and renews certificates, then exits |
| `mysql`         | `mysql:26.10`          | none                      | Storage                        |
| `syslog-server` | Alpine 3.25 (built)    | 514/udp, 514/tcp, 1514/tcp | `rsyslog`, including TLS      |
| `web-frontend`  | PHP 8.4 Apache (built) | 8080                      | Web viewer                     |

## Project structure
- `syslog-server/`: syslog image and database scripts
- `web-frontend/`: PHP application and its images
- `certs/`: certificate generator
- `scripts/`: `upgrade-mysql.sh`, `dataset.sh`
- `docs/`: database, TLS, upgrade, export/import and dataset guide
- `docker-compose.yml`: production; `docker-compose.dev.yml`: development override

## Development
```bash
./dev-setup.sh start
```
or open the folder in VS Code and choose **Reopen in Container**. The web code is mounted live.
The development override lets you keep `admin` / `admin123`; production forces a new password.

`debug_helper.php` (ignored by git) adds error reporting and a debug panel. `config.php` loads it
when present, and the production image removes it. `./dev-setup.sh debug-helper` creates it.

## Versioning
The version is kept only in the `VERSION` file (`vX.Y.Z`). To release: set it, move the
`CHANGELOG.md` entries under the new version, merge into `main`, then run **Actions → Create Release**
with the same tag (dry run first). To show the version in the footer of a local build:
```bash
APP_VERSION=$(cat VERSION) docker compose up -d --build
```
Without it the footer shows `dev`.

## Data, TLS and upgrades
See [docs/database-and-tls.md](docs/database-and-tls.md). Upgrading from MySQL 8.0 needs a script:
do not just change the image.

## Security
The setup is meant for a trusted network: the web interface is plain HTTP. Read
[SECURITY.md](SECURITY.md) before exposing it, especially before putting it behind an HTTPS reverse
proxy: the session cookie then needs a setting to be marked `secure`.

## Contributing and license
See [CONTRIBUTING.md](CONTRIBUTING.md) and [CODE_OF_CONDUCT.md](CODE_OF_CONDUCT.md).
Released under the [MIT License](LICENSE); bundled components are listed in
[THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).
