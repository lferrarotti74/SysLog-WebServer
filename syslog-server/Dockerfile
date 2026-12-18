# Version tag, not "latest": bump on purpose and test
FROM alpine:3.25

ARG TZ=UTC
ENV TZ=${TZ}

# Install required packages
RUN apk --no-cache update && apk --no-cache upgrade && apk --update --no-cache add \
    rsyslog \
    rsyslog-mysql \
    stunnel \
    openssl \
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

# Create CA private key
RUN openssl genrsa -out /tmp/ca-key.pem 4096

# Create CA certificate
RUN openssl req -new -x509 -days 3650 -key /tmp/ca-key.pem \
    -out /usr/local/share/ca-certificates/Luca_Ferrarotti_CA.crt \
    -subj "/CN=Luca Ferrarotti CA/O=Luca Ferrarotti/OU=Security Department/C=AT"

# Update CA certificates store
RUN update-ca-certificates

# Generate private key for the server certificate
RUN openssl genrsa -out /tmp/server-key.pem 2048

# Create OpenSSL configuration file with extensions
RUN printf '%s\n' \
    '[req]' \
    'distinguished_name = req_distinguished_name' \
    'req_extensions = v3_req' \
    'prompt = no' \
    '' \
    '[req_distinguished_name]' \
    'CN = syslog-server' \
    'O = Luca Ferrarotti' \
    'OU = Security Department' \
    'C = AT' \
    '' \
    '[v3_req]' \
    'keyUsage = critical, digitalSignature, nonRepudiation, keyEncipherment, keyAgreement' \
    'extendedKeyUsage = serverAuth' \
    'subjectAltName = @alt_names' \
    '' \
    '[alt_names]' \
    'DNS.1 = syslog-server' \
    'DNS.2 = localhost' \
    'IP.1 = 127.0.0.1' \
    > /tmp/server.conf

# Create certificate signing request (CSR)
RUN openssl req -new -key /tmp/server-key.pem \
    -out /tmp/server.csr \
    # -subj "/CN=syslog-server/O=Luca Ferrarotti/OU=Security Department/C=AT"
    -config /tmp/server.conf

# Sign the certificate with our CA
RUN openssl x509 -req -in /tmp/server.csr \
    -CA /usr/local/share/ca-certificates/Luca_Ferrarotti_CA.crt \
    -CAkey /tmp/ca-key.pem \
    -CAcreateserial \
    -out /tmp/server.crt \
    -days 1825 \
    -extensions v3_req \
    -extfile /tmp/server.conf

# Combine certificate and private key for stunnel
RUN cat /tmp/server.crt /tmp/server-key.pem > /etc/stunnel/stunnel.pem && \
    chmod 600 /etc/stunnel/stunnel.pem

# Clean up temporary files (optional but recommended)
RUN rm -f /tmp/ca-key.pem /tmp/server-key.pem /tmp/server.csr /tmp/server.crt /tmp/server.conf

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