FROM php:8.6-apache

ARG TZ=UTC
ENV TZ=${TZ}

# Install required PHP extensions
# and configure PHP error logging, with its log file
RUN docker-php-ext-install mysqli pdo pdo_mysql \
    && echo "log_errors = On" >> /usr/local/etc/php/php.ini \
    && echo "error_log = /var/log/php_errors.log" >> /usr/local/etc/php/php.ini \
    && echo "display_errors = Off" >> /usr/local/etc/php/php.ini \
    && echo "error_reporting = E_ALL" >> /usr/local/etc/php/php.ini \
    && touch /var/log/php_errors.log \
    && chown www-data:www-data /var/log/php_errors.log \
    && chmod 644 /var/log/php_errors.log

WORKDIR /var/www/html

# Copy web files excluding debug_helper.php
COPY web/assets /var/www/html/assets/
COPY web/controllers /var/www/html/controllers/
COPY web/models /var/www/html/models/
COPY web/views /var/www/html/views/
COPY web/logs /var/www/html/logs/
COPY web/*.php /var/www/html/

# Remove debug_helper.php if it was copied, make config files readable only by owner
RUN rm -f debug_helper.php \
    && chmod 600 config.php functions.php \
    && chmod 644 models/*.php \
    && chmod 755 . models \
    && chown -R www-data:www-data /var/www/html/*

# Add health check
HEALTHCHECK --interval=120s --timeout=10s --start-period=30s --retries=3 \
    CMD php -r "echo file_get_contents('http://localhost:80/');" > /dev/null || exit 1

EXPOSE 80
# Limits for log import and export (see 'upload' in config.php), and PHP on the same time as TZ
RUN printf '%s\n' 'upload_max_filesize=50M' 'post_max_size=55M' 'memory_limit=256M' 'max_execution_time=300' \
    'date.timezone=${TZ}' \
    > /usr/local/etc/php/conf.d/zz-limits.ini

# Release information, passed by the build. Kept last so a new version reuses the cache above
ARG VERSION=dev
ARG VCS_REF=unknown
ARG BUILD_DATE=unknown
# Shown in the page footer
ENV APP_VERSION=${VERSION}
LABEL org.opencontainers.image.title="syslog-web" \
      org.opencontainers.image.description="Web interface of SysLog-WebServer" \
      org.opencontainers.image.version="${VERSION}" \
      org.opencontainers.image.revision="${VCS_REF}" \
      org.opencontainers.image.created="${BUILD_DATE}" \
      org.opencontainers.image.source="https://github.com/lferrarotti74/SysLog-WebServer" \
      org.opencontainers.image.licenses="MIT"
