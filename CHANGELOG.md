# Changelog

The format follows [Keep a Changelog](https://keepachangelog.com/).

## [Unreleased]

## [0.2.4] - 2026-12-20
### Changed
- Expired sign-in sessions are removed at each sign-in, instead of on one request in a hundred
- The development-only `?debug` page moved into `debug_helper.php`: run
  `rm web-frontend/web/debug_helper.php && ./create-debug-helper.sh` to get it back
- Removed code that could never run, and added tests: SonarQube Cloud coverage is now complete
### Fixed
- The first start no longer fails on slow storage: MySQL gets up to ten minutes to set up, and
  counts as healthy only once it accepts network connections

## [0.2.3] - 2026-12-20
### Changed
- **Set `TAG` in `.env`**: it replaces `APP_VERSION` and is now required by `docker-compose.yml`

### Fixed
- The web interface ran in UTC whatever `TZ` said: imported times were shifted, and exported
  times carried the wrong offset

## [0.2.2] - 2026-12-19
### Fixed
- The search form stays filled in after a search: it was emptied every time, so the fix listed in
  0.2.1 for the selected severity did not work

### Changed
- SonarQube Cloud also counts the lines the smoke test runs, and unused code was removed
- More unit tests, mostly of what happens when the database fails

## [0.2.1] - 2026-12-19
### Added
- Docker Hub repository descriptions, published from `DOCKERHUB-server.md` and `DOCKERHUB-web.md`
- Docker Scout scans of both images, on pull requests and weekly
- PHPUnit tests with coverage in SonarQube Cloud (`scripts/test.sh`)
- PR-Agent review of pull requests, with free OpenRouter models

### Changed
- Simplified the functions SonarQube Cloud flagged and removed unused code

### Fixed
- Filtering by the `kern` facility or the `Emergency` severity showed every message
- The chosen severity is shown as selected after filtering
- Creating a user whose name or email is taken showed an error page instead of a message
- PHP errors are logged and no longer shown in the web page

## [0.2.0] - 2026-12-19
### Added
- Images `syslog-server` and `syslog-web`, published to Docker Hub and GHCR from `main`
- `.env.example`, listing every setting
- `docker-compose.yml` also runs on a host that has no source code, using the published images

### Changed
- The `certs` service runs from the `syslog-server` image and provides the database setup files:
  nothing is mounted from the source tree any more
- The certificate generator moved from `certs/` to `syslog-server/scripts/generate-certs.sh`

## [0.1.0] - 2026-12-19
### Added
- The version, kept in the `VERSION` file: shown in the page footer, set on the images and
  checked when creating a release
- GitHub workflows (CI, SonarQube, releases, branch sync), Dependabot and a stack smoke test
- "TLS Certificate" page for admins: public certificate download, names, expiry, fingerprint, port
- Export to `.log` (RFC5424) and CSV; "Keep original times" on import
- "Only duplicates" filter and "Remove all duplicates"
- Auto refresh, items per page above and below the table
- Automatic TLS certificates for the database, MySQL upgrade script, test dataset script
- Confirmation prompts for database cleanup

### Changed
- SonarCloud clean-up: escaped debug output, integrity checks on CDN files, field labels, a darker
  green for readable contrast, "secure" session cookie over HTTPS, and code style fixes
- The default password must be replaced at sign-in, and is no longer shown on the login page
- Removed leftover test scripts and a schema copy
- The port 1514 certificate is no longer built into the image: each installation creates its own.
  Devices that trust the old one need the new CA certificate
- MySQL 8.0 to 26.10, Alpine pinned to 3.25
- Compact pagination; import limit 50 MB
- Duplicates now include the device time, so repeated events are no longer deleted

### Fixed
- `session_cookie_secure` now also applies to pages served through `index.php`
- Messages from hosts or programs with names longer than 60 characters were silently dropped.
  Existing databases are updated when `syslog-server` starts
- Messages received over TLS were all recorded as coming from `localhost`: `rsyslog` now handles
  port 1514 itself, and `stunnel` is gone
- Viewer accounts got an endless redirect instead of the dashboard
- Upload page showed "No direct script access allowed"
- Large imports ran out of memory in development
- "Reset Cleanup" ran the selected cleanup
