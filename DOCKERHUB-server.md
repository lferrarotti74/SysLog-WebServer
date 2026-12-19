# SysLog-WebServer: syslog server

The `rsyslog` image of [SysLog-WebServer](https://github.com/lferrarotti74/SysLog-WebServer), a self-hosted syslog server with a web viewer.
It receives messages and stores them in MySQL.

It is meant to run with MySQL and the web viewer
[lferrarotti74/syslog-web](https://hub.docker.com/r/lferrarotti74/syslog-web), using the project's compose
file. Run both images with the same version tag.

## Features
- Syslog over UDP and TCP (514) and TLS (1514)
- TLS to MySQL, and certificates created per installation: the image contains no key
- Based on Alpine Linux, for `amd64` and `arm64`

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
| `MYSQL_USER`, `MYSQL_PASSWORD` | Database account, letters and digits only |
| `MYSQL_DATABASE` | Keep `syslog` |
| `TZ` | Time zone, e.g. `Europe/Vienna` |

`SYSLOG_TLS_NAMES`, the names and IP addresses of your server, is read by the compose file's `certs`
service, which runs from this image.

## Ports
| Port | Purpose |
|------|---------|
| 514/udp, 514/tcp | Syslog |
| 1514/tcp | Syslog over TLS |

## Volumes
| Path | Content |
|------|---------|
| `/var/log/rsyslog` | Log files |
| `/etc/rsyslog.d` | Extra `rsyslog` configuration |

## Running it without the compose file
- A MySQL server reachable as both `mysql` and `syslog-mysql`, with TLS enabled
- Its CA certificate mounted at `/db-trust/ca.pem`: the container does not start without it
- A certificate for port 1514 mounted as `/syslog-tls/server.pem` and `/syslog-tls/server.key`

## Links
- Source and full documentation: [https://github.com/lferrarotti74/SysLog-WebServer](https://github.com/lferrarotti74/SysLog-WebServer)
- [Database, TLS and upgrades](https://github.com/lferrarotti74/SysLog-WebServer/blob/main/docs/database-and-tls.md)
- [Security notes](https://github.com/lferrarotti74/SysLog-WebServer/blob/main/SECURITY.md)
- [Changelog](https://github.com/lferrarotti74/SysLog-WebServer/blob/main/CHANGELOG.md)
- Also published on GHCR, under `ghcr.io/lferrarotti74`
