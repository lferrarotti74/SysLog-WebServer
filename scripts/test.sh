#!/bin/bash
# Runs the PHPUnit tests in the same PHP version as the web image; only Docker is needed.
# Writes the coverage report read by SonarQube to coverage/clover.xml.
# Arguments go to PHPUnit, for example: scripts/test.sh --filter LogFilterTest
set -euo pipefail
cd "$(dirname "$0")/.."

docker build -q -t syslog-webserver-tests - >/dev/null <<'DOCKERFILE'
FROM php:8.4-cli
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
RUN apt-get update && apt-get install -y --no-install-recommends unzip \
    && docker-php-ext-install mysqli \
    && pecl install pcov && docker-php-ext-enable pcov
DOCKERFILE

mkdir -p coverage
# The project is mounted at its own path, so the report names files as SonarQube sees them
docker run --rm --user "$(id -u):$(id -g)" -e HOME=/tmp -v "$PWD:$PWD" -w "$PWD/web-frontend" \
  syslog-webserver-tests sh -c '
  composer install --quiet --no-interaction --no-progress
  vendor/bin/phpunit --coverage-clover ../coverage/clover.xml --coverage-text --only-summary-for-coverage-text "$@"
' sh "$@"
