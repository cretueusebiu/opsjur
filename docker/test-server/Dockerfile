FROM ubuntu:22.04

ENV DEBIAN_FRONTEND=noninteractive

RUN apt-get update && apt-get install -y --no-install-recommends \
    curl \
    jq \
    cron \
    procps \
    sysstat \
    iproute2 \
    net-tools \
    nginx \
    openssh-server \
    openssl \
    ca-certificates \
    && rm -rf /var/lib/apt/lists/*

# Create directories and log files the agent modules expect
RUN mkdir -p /var/log/nginx /run/sshd /opt/opsjur \
    && touch /var/log/auth.log /var/log/nginx/error.log

# Generate a self-signed SSL cert so the web module can check cert expiry
RUN openssl req -x509 -nodes -days 90 -newkey rsa:2048 \
    -keyout /etc/ssl/private/test.key \
    -out /etc/ssl/certs/test.crt \
    -subj "/CN=test-server.opsjur.local"

# Configure nginx with SSL for the web module to inspect
RUN echo 'server { \n\
    listen 80 default_server; \n\
    listen 443 ssl default_server; \n\
    ssl_certificate /etc/ssl/certs/test.crt; \n\
    ssl_certificate_key /etc/ssl/private/test.key; \n\
    root /var/www/html; \n\
    index index.html; \n\
    server_name _; \n\
    location / { try_files $uri $uri/ =404; } \n\
}' > /etc/nginx/sites-available/default

# Fake systemctl shim (Docker doesn't run systemd)
COPY docker/test-server/fake-systemctl.sh /usr/local/bin/systemctl
RUN sed -i 's/\r$//' /usr/local/bin/systemctl && chmod +x /usr/local/bin/systemctl

COPY docker/test-server/entrypoint.sh /entrypoint.sh
RUN sed -i 's/\r$//' /entrypoint.sh && chmod +x /entrypoint.sh

ENTRYPOINT ["/entrypoint.sh"]
