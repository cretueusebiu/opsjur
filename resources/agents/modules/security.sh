#!/bin/bash
# OpsJur Module — Security metrics
# Collects: failed SSH, sudo attempts, open ports, pending updates, suspicious changes
set -euo pipefail

source /opt/opsjur/lib/sanitize.sh

# Failed SSH attempts in last 24h
failed_ssh_attempts_24h() {
    local count=0

    if [ -f "/var/log/auth.log" ]; then
        # Debian/Ubuntu
        count=$(grep "$(date -d '24 hours ago' '+%b %e' 2>/dev/null || date '+%b %e')" /var/log/auth.log 2>/dev/null | grep -c "Failed password" || true)
    elif [ -f "/var/log/secure" ]; then
        # RHEL/CentOS
        count=$(grep "$(date -d '24 hours ago' '+%b %e' 2>/dev/null || date '+%b %e')" /var/log/secure 2>/dev/null | grep -c "Failed password" || true)
    elif command -v journalctl &>/dev/null; then
        count=$(journalctl -u sshd --since "24 hours ago" --no-pager 2>/dev/null | grep -c "Failed password" || true)
    fi

    echo "${count:-0}"
}

# Top SSH attacker IPs (up to 10)
ssh_attacker_ips() {
    local ips=""

    if [ -f "/var/log/auth.log" ]; then
        ips=$(grep "Failed password" /var/log/auth.log 2>/dev/null | grep -oP 'from \K[0-9.]+' | sort | uniq -c | sort -rn | head -10 | awk '{printf "\"%s\"," , $2}' | sed 's/,$//')
    elif [ -f "/var/log/secure" ]; then
        ips=$(grep "Failed password" /var/log/secure 2>/dev/null | grep -oP 'from \K[0-9.]+' | sort | uniq -c | sort -rn | head -10 | awk '{printf "\"%s\"," , $2}' | sed 's/,$//')
    elif command -v journalctl &>/dev/null; then
        ips=$(journalctl -u sshd --since "24 hours ago" --no-pager 2>/dev/null | grep "Failed password" | grep -oP 'from \K[0-9.]+' | sort | uniq -c | sort -rn | head -10 | awk '{printf "\"%s\"," , $2}' | sed 's/,$//')
    fi

    echo "[${ips}]"
}

# Failed sudo attempts in last 24h
failed_sudo_attempts_24h() {
    local count=0

    if [ -f "/var/log/auth.log" ]; then
        count=$(grep "$(date -d '24 hours ago' '+%b %e' 2>/dev/null || date '+%b %e')" /var/log/auth.log 2>/dev/null | grep -c "authentication failure.*sudo" || true)
    elif command -v journalctl &>/dev/null; then
        count=$(journalctl --since "24 hours ago" --no-pager 2>/dev/null | grep -c "authentication failure.*sudo" || true)
    fi

    echo "${count:-0}"
}

# Open listening ports
open_ports() {
    local ports
    ports=$(ss -tlnp 2>/dev/null | awk 'NR>1 {split($4, a, ":"); print a[length(a)]}' | sort -un | awk '{printf "%s,", $1}' | sed 's/,$//')
    echo "[${ports}]"
}

# Pending system updates
pending_updates() {
    local count
    if command -v apt-get &>/dev/null; then
        count=$(apt-get -s upgrade 2>/dev/null | grep -c "^Inst" || true)
    elif command -v yum &>/dev/null; then
        count=$(yum check-update --quiet 2>/dev/null | grep -c "." || true)
    elif command -v dnf &>/dev/null; then
        count=$(dnf check-update --quiet 2>/dev/null | grep -c "." || true)
    fi
    echo "${count:-0}"
}

# Security updates specifically
pending_security_updates() {
    local count
    if command -v apt-get &>/dev/null; then
        count=$(apt-get -s upgrade 2>/dev/null | grep -c "^Inst.*security" || true)
    elif command -v yum &>/dev/null; then
        count=$(yum updateinfo list security 2>/dev/null | grep -c "/" || true)
    fi
    echo "${count:-0}"
}

# Recently modified files in sensitive directories (last 24h)
suspicious_file_changes() {
    local changes
    changes=$(find /etc /usr/bin /usr/sbin -mtime -1 -type f 2>/dev/null | head -20 | awk '{printf "\"%s\",", $0}' | sed 's/,$//')
    echo "[${changes}]"
}

# Root login count in last 24h
root_logins_24h() {
    local count=0
    if command -v last &>/dev/null; then
        count=$(last -s "$(date -d '24 hours ago' '+%Y-%m-%d %H:%M' 2>/dev/null || date '+%Y-%m-%d %H:%M')" root 2>/dev/null | grep -c "root" || true)
    fi
    echo "${count:-0}"
}

# Build JSON output
cat <<EOF
{
    "failed_ssh_attempts_24h": $(failed_ssh_attempts_24h),
    "ssh_attacker_ips": $(ssh_attacker_ips),
    "failed_sudo_attempts_24h": $(failed_sudo_attempts_24h),
    "open_ports": $(open_ports),
    "pending_updates": $(pending_updates),
    "pending_security_updates": $(pending_security_updates),
    "suspicious_file_changes": $(suspicious_file_changes),
    "root_logins_24h": $(root_logins_24h)
}
EOF
