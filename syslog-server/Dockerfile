# Version tag, not "latest": bump on purpose and test
FROM alpine:3.25

ARG TZ=UTC
ENV TZ=${TZ}

# Install required packages, set the timezone and create the log directories
RUN apk --no-cache update && apk --no-cache upgrade && apk --update --no-cache add \
    ca-certificates \
    mariadb-client \
    netcat-openbsd \
    openssl \
    rsyslog \
    rsyslog-gnutls \
    rsyslog-mysql \
    supervisor \
    tzdata \
    && ln -snf "/usr/share/zoneinfo/$TZ" /etc/localtime \
    && echo "$TZ" > /etc/timezone \
    && mkdir -p /var/log/rsyslog /var/log/supervisor \
    && chmod 755 /var/log/rsyslog /var/log/supervisor

# Configure rsyslog
COPY scripts/rsyslog.conf /etc/rsyslog.conf
COPY scripts/mysql-schema.sql /tmp/mysql-schema.sql

# Configure supervisord
COPY scripts/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Create startup script for proper initialization
COPY scripts/start.sh /start.sh
COPY scripts/wait-for-mysql.sh /wait-for-mysql.sh
RUN chmod +x /start.sh /wait-for-mysql.sh

# For the one-shot "certs" service: certificates, and the files that set up a new database
COPY scripts/generate-certs.sh /generate.sh
COPY scripts/init-stack.sh /init-stack.sh
COPY scripts/mysql-init.sh /opt/db-init/00-init.sh
COPY scripts/mysql-schema.sql /opt/db-init/schema.sql
RUN chmod 755 /opt/db-init /opt/db-init/00-init.sh && chmod 644 /opt/db-init/schema.sql

# Expose ports
EXPOSE 514/tcp 514/udp 1514/tcp

# Release information, passed by the build. Kept last so a new version reuses the cache above
ARG VERSION=dev
ARG VCS_REF=unknown
ARG BUILD_DATE=unknown
LABEL org.opencontainers.image.title="syslog-server" \
      org.opencontainers.image.description="rsyslog server storing messages in MySQL" \
      org.opencontainers.image.version="${VERSION}" \
      org.opencontainers.image.revision="${VCS_REF}" \
      org.opencontainers.image.created="${BUILD_DATE}" \
      org.opencontainers.image.source="https://github.com/lferrarotti74/SysLog-WebServer" \
      org.opencontainers.image.licenses="MIT"

# Set the entrypoint to our startup script
ENTRYPOINT ["/start.sh"]