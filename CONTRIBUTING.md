# Contributing to SysLog-WebServer

For security problems **do not open a public issue**: see [SECURITY.md](SECURITY.md).

## Branches
- `main`: stable
- `dev`: day-to-day work

```bash
git switch dev && git switch -c feat/my-change     # branch from dev
```
Merge into `dev`, then `dev` into `main` when it is ready.

## Development environment
Use the VS Code Dev Container, or `./dev-setup.sh start`. Create `.env` first (see the README).
PHP, CSS and JavaScript changes show on reload. Changes to a `Dockerfile` or to `syslog-server/`
need `docker compose up -d --build`.

## Before you open a change
Run the unit tests; only Docker is needed:
```bash
scripts/test.sh
```
They cover the log parsers, the filters, users and passwords, and sessions. `scripts/smoke-test.sh`
tests the whole stack. Please also check:
```bash
docker compose -f docker-compose.yml -f docker-compose.dev.yml config -q
docker exec syslog-web php -l /var/www/html/index.php      # repeat for each PHP file you changed
logger -n 127.0.0.1 -P 514 -d "test"                       # the message must appear in the web UI
```
Also try the pages you touched with the production image, which has no debug helper.

## Rules
- Never commit `.env`, log datasets, certificates or keys, or real log data.
- Pin image versions; bump them on purpose and test.
- Update the documentation and [CHANGELOG.md](CHANGELOG.md) with your change.
- Keep commits focused, with a message that says why.

## Testing
`./scripts/smoke-test.sh` builds a throwaway copy of the stack, checks it end to end and removes it.
CI runs it on every push and pull request.
