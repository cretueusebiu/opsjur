#!/bin/bash
set -e

echo "==> Starting OpsJur test server..."

# Start nginx
nginx &
echo "    Nginx started"

# Start SSH daemon
/usr/sbin/sshd &
echo "    SSHD started"

# Start cron daemon
cron &
echo "    Cron started"

# Generate some fake auth.log entries so the security module has data to parse
generate_fake_logs() {
    local auth_log="/var/log/auth.log"
    local date_prefix
    date_prefix=$(date '+%b %e %H:%M:%S')

    # Simulate a few failed SSH login attempts
    echo "${date_prefix} test-server sshd[1234]: Failed password for invalid user admin from 192.168.1.100 port 54321 ssh2" >> "$auth_log"
    echo "${date_prefix} test-server sshd[1235]: Failed password for invalid user root from 10.0.0.50 port 54322 ssh2" >> "$auth_log"
    echo "${date_prefix} test-server sshd[1236]: Failed password for invalid user test from 172.16.0.10 port 54323 ssh2" >> "$auth_log"

    # Simulate a successful login
    echo "${date_prefix} test-server sshd[1237]: Accepted publickey for ubuntu from 10.0.1.1 port 54324 ssh2" >> "$auth_log"

    # Add some nginx error log entries
    echo "$(date '+%Y/%m/%d %H:%M:%S') [error] 999#999: *1 open() \"/var/www/html/missing\" failed (2: No such file or directory)" >> /var/log/nginx/error.log
}

generate_fake_logs
echo "    Fake log entries generated"

echo "==> Test server ready. Waiting for agent bootstrap..."
echo "    To install agent: docker compose exec test-server bash -c \\"
echo "      \"curl -sf -H 'Authorization: Bearer <KEY>' http://nginx/api/agent/bootstrap | API_KEY=<KEY> bash\""

# Keep container alive
exec tail -f /dev/null
