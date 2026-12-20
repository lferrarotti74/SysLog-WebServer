# SysLog-WebServer

[![CI](https://github.com/lferrarotti74/SysLog-WebServer/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/lferrarotti74/SysLog-WebServer/actions/workflows/ci.yml)
[![Publish images](https://github.com/lferrarotti74/SysLog-WebServer/actions/workflows/publish.yml/badge.svg?branch=main)](https://github.com/lferrarotti74/SysLog-WebServer/actions/workflows/publish.yml)
[![CodeQL](https://github.com/lferrarotti74/SysLog-WebServer/actions/workflows/github-code-scanning/codeql/badge.svg?branch=main)](https://github.com/lferrarotti74/SysLog-WebServer/security/code-scanning)
[![Release](https://img.shields.io/github/v/release/lferrarotti74/SysLog-WebServer)](https://github.com/lferrarotti74/SysLog-WebServer/releases)
[![License](https://img.shields.io/github/license/lferrarotti74/SysLog-WebServer)](LICENSE)

[![Server image pulls](https://img.shields.io/docker/pulls/lferrarotti74/syslog-server?label=server%20pulls)](https://hub.docker.com/r/lferrarotti74/syslog-server)
[![Server image size](https://img.shields.io/docker/image-size/lferrarotti74/syslog-server/latest?label=server%20image%20size)](https://hub.docker.com/r/lferrarotti74/syslog-server)
[![Web image pulls](https://img.shields.io/docker/pulls/lferrarotti74/syslog-web?label=web%20pulls)](https://hub.docker.com/r/lferrarotti74/syslog-web)
[![Web image size](https://img.shields.io/docker/image-size/lferrarotti74/syslog-web/latest?label=web%20image%20size)](https://hub.docker.com/r/lferrarotti74/syslog-web)

[![Quality Gate Status](https://sonarcloud.io/api/project_badges/measure?project=lferrarotti74_SysLog-WebServer&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=lferrarotti74_SysLog-WebServer)
[![Security Rating](https://sonarcloud.io/api/project_badges/measure?project=lferrarotti74_SysLog-WebServer&metric=security_rating)](https://sonarcloud.io/summary/new_code?id=lferrarotti74_SysLog-WebServer)
[![Maintainability Rating](https://sonarcloud.io/api/project_badges/measure?project=lferrarotti74_SysLog-WebServer&metric=sqale_rating)](https://sonarcloud.io/summary/new_code?id=lferrarotti74_SysLog-WebServer)
[![Reliability Rating](https://sonarcloud.io/api/project_badges/measure?project=lferrarotti74_SysLog-WebServer&metric=reliability_rating)](https://sonarcloud.io/summary/new_code?id=lferrarotti74_SysLog-WebServer)
[![Coverage](https://sonarcloud.io/api/project_badges/measure?project=lferrarotti74_SysLog-WebServer&metric=coverage)](https://sonarcloud.io/summary/new_code?id=lferrarotti74_SysLog-WebServer)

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

1. Create `.env` from the example, then set your own passwords and, for TLS, the names or IPs your
   devices use. Each setting is explained in the file.
   ```bash
   cp .env.example .env && chmod 600 .env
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

## Run the published images
No source code is needed, only a folder with two files: `docker-compose.yml` and `.env`.
```bash
base=https://raw.githubusercontent.com/lferrarotti74/SysLog-WebServer/main
curl -fsSLO $base/docker-compose.yml
curl -fsSL -o .env $base/.env.example && chmod 600 .env
# edit .env: passwords, TLS names and TAG (the version to run)
docker compose up -d
```
To upgrade, change `TAG`, download the compose file again, then
`docker compose pull && docker compose up -d`. Images are also on `ghcr.io/lferrarotti74`: set
`IMAGE_SYSLOG` and `IMAGE_WEB` in `.env` to use them.

## Services
| Service         | Image                  | Ports                     | Purpose                        |
|-----------------|------------------------|---------------------------|--------------------------------|
| `certs`         | `syslog-server`        | none                      | Creates and renews certificates, provides the database setup files, then exits |
| `mysql`         | `mysql:26.10`          | none                      | Storage                        |
| `syslog-server` | Alpine 3.25 (built)    | 514/udp, 514/tcp, 1514/tcp | `rsyslog`, including TLS      |
| `web-frontend`  | PHP 8.4 Apache (built) | 8080                      | Web viewer                     |

## Project structure
- `syslog-server/`: syslog image and database scripts
- `web-frontend/`: PHP application and its images
- `certs/manual/`: your own certificates, if you use them (ignored by git)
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
`CHANGELOG.md` entries under the new version and merge into `main`: the images are then published
(an existing version is never overwritten, and the repository variable `ENABLE_PUSH` must be `true`).
Then run **Actions → Create Release**
with the same tag (dry run first). To show the version in the footer of a local build:
```bash
TAG=$(cat VERSION) docker compose up -d --build
```
`TAG` is required: `.env` sets it, and with `TAG=dev` the footer shows `dev`.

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
