# SysLog-WebServer: web viewer

The web interface of [SysLog-WebServer](https://github.com/lferrarotti74/SysLog-WebServer), a self-hosted syslog server. Built with PHP and Apache,
it searches and manages the messages stored in MySQL.

It needs the syslog server image
[lferrarotti74/syslog-server](https://hub.docker.com/r/lferrarotti74/syslog-server) and MySQL. Run both
images with the same version tag.

## Features
- Search and filters: text, facility, program, host, severity, dates, only duplicates
- Compact pagination and optional auto refresh
- Admin tools: import, export (`.log` and CSV), cleanup, duplicate removal, user management
- Admin page to download the public TLS certificates and check names, expiry and fingerprint
- For `amd64` and `arm64`

## Quick start
You need Docker with Compose v2, but no source code:
```bash
base=https://raw.githubusercontent.com/lferrarotti74/SysLog-WebServer/main
curl -fsSLO $base/docker-compose.yml
curl -fsSL -o .env $base/.env.example && chmod 600 .env
# edit .env: passwords, TLS names and APP_VERSION (the version to run)
docker compose up -d
```
Open <http://localhost:8080>, sign in as `admin` / `admin123`; you must set your own password before you
can continue.

## Environment variables
| Variable | Purpose |
|----------|---------|
| `DB_HOST` | MySQL host, default `mysql` |
| `DB_USER`, `DB_PASSWORD`, `DB_NAME` | Database account and name |
| `TZ` | Time zone, e.g. `Europe/Vienna` |

The compose file fills these from the `MYSQL_*` settings in `.env`.

## Ports and volumes
The viewer listens on port 80 (8080 on the host with the compose file). It reads the public certificates
from `/syslog-public`, a volume it shares read-only with `syslog-server`.

## Behind HTTPS
The web interface is plain HTTP. Behind an HTTPS reverse proxy the session cookie is not marked `secure`
unless `session_cookie_secure` is set in `config.php`: read the security notes first.

## Links
- Source and full documentation: [https://github.com/lferrarotti74/SysLog-WebServer](https://github.com/lferrarotti74/SysLog-WebServer)
- [Database, TLS and upgrades](https://github.com/lferrarotti74/SysLog-WebServer/blob/main/docs/database-and-tls.md)
- [Security notes](https://github.com/lferrarotti74/SysLog-WebServer/blob/main/SECURITY.md)
- [Changelog](https://github.com/lferrarotti74/SysLog-WebServer/blob/main/CHANGELOG.md)
- Also published on GHCR, under `ghcr.io/lferrarotti74`
