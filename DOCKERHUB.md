# SysLog-WebServer

Self-hosted syslog server and web viewer: `rsyslog` + MySQL + PHP.

> **Draft: no images are published yet.**

## Images
- **syslog-server** (Alpine 3.25): `rsyslog` on 514/udp and 514/tcp, TLS on 1514/tcp
- **web** (PHP 8.4, Apache): web viewer on port 80

They work together with MySQL and are meant to be run with the project's `docker-compose.yml`.

## Quick start
In the project folder, create `.env` (see the README), then:
```bash
docker compose up -d --build
```
Open <http://localhost:8080>, sign in as `admin` / `admin123`; you must set your own password before you can continue.

## Environment variables
| Image           | Variables |
|-----------------|-----------|
| `syslog-server` | `MYSQL_USER`, `MYSQL_PASSWORD`, `MYSQL_DATABASE` (keep `syslog`), `TZ` |
| `web`           | `DB_HOST` (default `mysql`), `DB_USER`, `DB_PASSWORD`, `DB_NAME`, `TZ` |

## Requirements of `syslog-server`
- A MySQL server reachable as both `mysql` and `syslog-mysql`, with TLS enabled
- Its CA certificate mounted at `/db-trust/ca.pem`: the container does not start without it
- A certificate for port 1514 mounted as `/syslog-tls/server.pem` and `/syslog-tls/server.key`: the
  image contains no key. `certs/generate.sh` in the repository creates one per installation

## Volumes
The web container reads public certificates from `/syslog-public`, a volume it shares (read-only)
with `syslog-server`.

| Path                | Content |
|---------------------|---------|
| `/var/log/rsyslog`  | Log files |
| `/etc/rsyslog.d`    | Extra `rsyslog` configuration |
| `/var/lib/mysql`    | Database (MySQL container) |

## Behind HTTPS
The web interface is plain HTTP. Behind an HTTPS reverse proxy the session cookie is not marked `secure`
unless `session_cookie_secure` is set in `config.php`; see
[SECURITY.md](https://github.com/lferrarotti74/SysLog-WebServer/blob/main/SECURITY.md).
