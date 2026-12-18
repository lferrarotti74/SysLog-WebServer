# SysLog-WebServer

A web-based syslog server and viewer with MySQL backend.

## Project Structure

- `syslog-server/`: Contains the syslog server components
- `web-frontend/`: Contains the PHP web application
- `docker-compose.yml`: Production Docker Compose configuration
- `docker-compose.dev.yml`: Development Docker Compose configuration
- `dev-setup.sh`: Development environment setup script

## Development Environment

### Setup

To set up the development environment:

```bash
./dev-setup.sh start
```

This will:
1. Create the debug_helper.php file if it doesn't exist
2. Start the containers using docker-compose.dev.yml
3. Mount the web directory as a volume for hot reloading

### Debug Helper

The `debug_helper.php` file is automatically created and used only in the development environment. It provides:

- Enhanced error reporting
- Debug logging functions
- Debug panel in the web interface

To manually create or update the debug helper:

```bash
./dev-setup.sh debug-helper
```

### Development Features

- Hot reloading of PHP files
- Debug panel with session, request, and database information
- Auto-prepended debug helper
- Xdebug support

## Production Environment

### Deployment

To deploy the production environment:

```bash
docker-compose up -d
```

### Production Features

- Optimized Docker images
- No debugging overhead
- Secure file permissions
- Health checks

### Important Notes

- The `debug_helper.php` file is excluded from version control via .gitignore
- The production Dockerfile explicitly excludes debug_helper.php
- Debug mode is disabled in production

## Database, TLS and log data

The database connection uses TLS with certificates created automatically on start.
For manual certificates, upgrading from MySQL 8.0, export/import and test datasets see
[docs/database-and-tls.md](docs/database-and-tls.md).

## Configuration

Environment variables can be set in the `.env` file:

- `MYSQL_USER`: MySQL username
- `MYSQL_PASSWORD`: MySQL password
- `MYSQL_DATABASE`: MySQL database name
- `MYSQL_ROOT_PASSWORD`: MySQL root password
- `TZ`: Timezone

## Security

- Config files have restricted permissions (chmod 600)
- Debug tools are only available in development
- Session security settings are enforced