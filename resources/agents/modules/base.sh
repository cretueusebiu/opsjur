#!/bin/bash
# OpsJur Module — Base system metrics
# Collects: disk, CPU, memory, uptime, load average, failed services
set -euo pipefail

source /opt/opsjur/lib/sanitize.sh

# Disk usage (root partition %)
disk_usage_percent() {
    df -h / | awk 'NR==2 {gsub(/%/,""); print $5}'
}

# Memory usage %
memory_usage_percent() {
    free | awk '/^Mem:/ {printf "%.1f", ($3/$2)*100}'
}

# CPU usage % (1-second sample)
cpu_usage_percent() {
    top -bn1 | grep "Cpu(s)" | awk '{printf "%.1f", $2 + $4}'
}

# Uptime since (boot time)
uptime_since() {
    uptime -s 2>/dev/null || who -b | awk '{print $3, $4}'
}

# Load average (1, 5, 15 min)
load_average() {
    cat /proc/loadavg | awk '{print $1, $2, $3}'
}

# Number of failed systemd services
failed_services() {
    systemctl --failed --no-legend 2>/dev/null | wc -l
}

# Failed service names (if any)
failed_service_names() {
    local names
    names=$(systemctl --failed --no-legend 2>/dev/null | awk '{print $1}' | tr '\n' ',' | sed 's/,$//')
    echo "${names:-none}"
}

# Total processes
total_processes() {
    ps aux --no-headers 2>/dev/null | wc -l
}

# Build JSON output
cat <<EOF
{
    "disk_usage_percent": $(disk_usage_percent),
    "memory_usage_percent": $(memory_usage_percent),
    "cpu_usage_percent": $(cpu_usage_percent),
    "uptime_since": "$(sanitize "$(uptime_since)")",
    "load_average": "$(load_average)",
    "failed_services": $(failed_services),
    "failed_service_names": "$(failed_service_names)",
    "total_processes": $(total_processes)
}
EOF
