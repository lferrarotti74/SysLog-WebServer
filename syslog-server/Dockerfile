# Version tag, not "latest": bump on purpose and test
FROM alpine:3.25

ARG TZ=UTC
ENV TZ=${TZ}

# Install required packages
RUN apk --no-cache update && apk --no-cache upgrade && apk --update --no-cache add \
    rsyslog \
    rsyslog-mysql \
    stunnel \
    tzdata \
    supervisor \
    mariadb-client \
    ca-certificates \
    tzdata \
    netcat-openbsd

# Install timezone data and set timezone
RUN ln -snf /usr/share/zoneinfo/$TZ /etc/localtime \
    && echo $TZ > /etc/timezone

# Create directories for stunnel and rsyslog with proper permissions
RUN mkdir -p /etc/stunnel /var/run/stunnel /var/log/stunnel /var/log/rsyslog /var/log/supervisor && \
    chmod 755 /var/run/stunnel /var/log/stunnel /var/log/rsyslog /var/log/supervisor

# Configure stunnel
COPY scripts/stunnel.conf /etc/stunnel/stunnel.conf

# Configure rsyslog
COPY scripts/rsyslog.conf /etc/rsyslog.conf
COPY scripts/mysql-schema.sql /tmp/mysql-schema.sql

# Configure supervisord
COPY scripts/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Create startup script for proper initialization
COPY scripts/start.sh /start.sh
COPY scripts/wait-for-mysql.sh /wait-for-mysql.sh
RUN chmod +x /start.sh
RUN chmod +x /wait-for-mysql.sh

# Expose ports
EXPOSE 514/tcp 514/udp 1514/tcp

# Set the entrypoint to our startup script
ENTRYPOINT ["/start.sh"]