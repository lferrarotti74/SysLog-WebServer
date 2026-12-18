# Security Policy

## Supported versions
Only the latest state of `main` is supported.

## Reporting a vulnerability
Do not open a public issue. Email [luca@ferrarotti.it](mailto:luca@ferrarotti.it) with the subject
`[SECURITY] SysLog-WebServer - <short description>`, including what is affected, how to reproduce it
and its impact.

## Deploy with care
- Sign in right after installing: until you do, anyone can use the default `admin` / `admin123`
  login and choose the password. The web interface then forces a change. Also set your own passwords in `.env`
  (the Compose file has public fallback values).
- The web interface is plain HTTP and the session cookie is not marked secure. Put it behind an
  HTTPS reverse proxy, or keep it on a trusted network.
- Ports 514 and 1514 accept messages from anyone who can reach them: restrict them with a firewall.
  Treat log content as untrusted.
- The TLS keys are created per installation and kept in Docker volumes: protect them and their backups.
- Port 1514 does not ask devices for a client certificate.
- The connection from the web app to MySQL is not encrypted; it stays on the Docker network.
- Exports and datasets contain real log data.
