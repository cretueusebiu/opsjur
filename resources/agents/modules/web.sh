#!/bin/bash
# OpsJur Module — Web server metrics
# Collects: nginx/apache status, SSL cert expiry, error log tail, failed auth
set -euo pipefail

source /opt/opsjur/lib/sanitize.sh

# Detect web server
detect_webserver() {
    if systemctl is-active --quiet nginx 2>/dev/null; then
        echo "nginx"
    elif systemctl is-active --quiet apache2 2>/dev/null; then
        echo "apache"
    elif systemctl is-active --quiet httpd 2>/dev/null; then
        echo "apache"
    else
        echo "none"
    fi
}

# Web server status
webserver_status() {
    local server
    server=$(detect_webserver)
    if [ "$server" = "none" ]; then
        echo "not_installed"
        return
    fi

    if [ "$server" = "nginx" ]; then
        systemctl is-active nginx 2>/dev/null || echo -n "inactive"
    else
        systemctl is-active apache2 2>/dev/null || systemctl is-active httpd 2>/dev/null || echo -n "inactive"
    fi
}

# SSL certificate days remaining for primary domain
ssl_cert_days_remaining() {
    local cert_file=""

    # Check common SSL cert locations
    if [ -d "/etc/letsencrypt/live" ]; then
        cert_file=$(find /etc/letsencrypt/live -name "cert.pem" -type f 2>/dev/null | head -1)
    elif [ -f "/etc/ssl/certs/server.crt" ]; then
        cert_file="/etc/ssl/certs/server.crt"
    fi

    if [ -z "$cert_file" ] || [ ! -f "$cert_file" ]; then
        echo "-1"
        return
    fi

    local expiry
    expiry=$(openssl x509 -enddate -noout -in "$cert_file" 2>/dev/null | cut -d= -f2)
    if [ -z "$expiry" ]; then
        echo "-1"
        return
    fi

    local expiry_epoch
    expiry_epoch=$(date -d "$expiry" +%s 2>/dev/null)
    local now_epoch
    now_epoch=$(date +%s)

    echo $(( (expiry_epoch - now_epoch) / 86400 ))
}

# Error log tail (last 20 lines, sanitized)
error_log_tail() {
    local log_file=""
    local server
    server=$(detect_webserver)

    if [ "$server" = "nginx" ]; then
        log_file="/var/log/nginx/error.log"
    elif [ "$server" = "apache" ]; then
        if [ -f "/var/log/apache2/error.log" ]; then
            log_file="/var/log/apache2/error.log"
        elif [ -f "/var/log/httpd/error_log" ]; then
            log_file="/var/log/httpd/error_log"
        fi
    fi

    if [ -z "$log_file" ] || [ ! -f "$log_file" ]; then
        echo "[]"
        return
    fi

    local lines
    lines=$(tail -20 "$log_file" 2>/dev/null | while IFS= read -r line; do
        local sanitized
        sanitized=$(sanitize "$line")
        printf '%s\n' "$sanitized"
    done | awk 'BEGIN{ORS=","} {gsub(/"/,"\\\""); printf "\"%s\"", $0}' | sed 's/,$//')

    echo "[${lines}]"
}

# Failed auth attempts in last 24h (from access logs)
failed_auth_attempts_24h() {
    local log_file=""
    local server
    server=$(detect_webserver)

    if [ "$server" = "nginx" ]; then
        log_file="/var/log/nginx/access.log"
    elif [ "$server" = "apache" ]; then
        if [ -f "/var/log/apache2/access.log" ]; then
            log_file="/var/log/apache2/access.log"
        elif [ -f "/var/log/httpd/access_log" ]; then
            log_file="/var/log/httpd/access_log"
        fi
    fi

    if [ -z "$log_file" ] || [ ! -f "$log_file" ]; then
        echo "0"
        return
    fi

    # Count 401/403 responses in last 24h
    local yesterday
    yesterday=$(date -d "24 hours ago" +%d/%b/%Y 2>/dev/null || date -v-1d +%d/%b/%Y 2>/dev/null)

    local count
    count=$(grep -c " \(401\|403\) " "$log_file" 2>/dev/null || true)
    echo "${count:-0}"
}

# Active connections
active_connections() {
    local server
    server=$(detect_webserver)

    if [ "$server" = "nginx" ]; then
        # Try nginx status module
        curl -sf http://127.0.0.1/nginx_status 2>/dev/null | awk '/Active/ {print $3}' || echo "-1"
    else
        # Count established connections on port 80/443
        local count
        count=$(ss -tnp 2>/dev/null | grep -c ":80\|:443" || true)
        echo "${count:-0}"
    fi
}

# Build JSON output
cat <<EOF
{
    "webserver": "$(detect_webserver)",
    "webserver_status": "$(webserver_status)",
    "ssl_cert_days_remaining": $(ssl_cert_days_remaining),
    "error_log_tail": $(error_log_tail),
    "failed_auth_attempts_24h": $(failed_auth_attempts_24h),
    "active_connections": $(active_connections)
}
EOF
