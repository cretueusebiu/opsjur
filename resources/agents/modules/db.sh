#!/bin/bash
# OpsJur Module — Database metrics
# Collects: slow queries, replication status, connections, DB sizes
set -euo pipefail

source /opt/opsjur/lib/sanitize.sh

# Detect database engine
detect_db() {
    if systemctl is-active --quiet mysql 2>/dev/null || systemctl is-active --quiet mariadb 2>/dev/null; then
        echo "mysql"
    elif systemctl is-active --quiet postgresql 2>/dev/null; then
        echo "postgresql"
    else
        echo "none"
    fi
}

# DB service status
db_status() {
    local db
    db=$(detect_db)
    if [ "$db" = "none" ]; then
        echo "not_installed"
        return
    fi

    if [ "$db" = "mysql" ]; then
        systemctl is-active mysql 2>/dev/null || systemctl is-active mariadb 2>/dev/null || echo "inactive"
    else
        systemctl is-active postgresql 2>/dev/null || echo "inactive"
    fi
}

# Slow queries count (MySQL)
mysql_slow_queries() {
    mysql -e "SHOW GLOBAL STATUS LIKE 'Slow_queries'" -sN 2>/dev/null | awk '{print $2}' || echo "0"
}

# Active connections
mysql_connections() {
    mysql -e "SHOW GLOBAL STATUS LIKE 'Threads_connected'" -sN 2>/dev/null | awk '{print $2}' || echo "0"
}

# Max connections
mysql_max_connections() {
    mysql -e "SHOW VARIABLES LIKE 'max_connections'" -sN 2>/dev/null | awk '{print $2}' || echo "0"
}

# Replication status (MySQL)
mysql_replication_lag() {
    local lag
    lag=$(mysql -e "SHOW SLAVE STATUS\G" -sN 2>/dev/null | grep "Seconds_Behind_Master" | awk '{print $2}')
    echo "${lag:-null}"
}

# PostgreSQL active connections
pg_connections() {
    sudo -u postgres psql -tAc "SELECT count(*) FROM pg_stat_activity WHERE state = 'active'" 2>/dev/null || echo "0"
}

# PostgreSQL max connections
pg_max_connections() {
    sudo -u postgres psql -tAc "SHOW max_connections" 2>/dev/null || echo "0"
}

# PostgreSQL replication lag
pg_replication_lag() {
    local lag
    lag=$(sudo -u postgres psql -tAc "SELECT CASE WHEN pg_is_in_recovery() THEN EXTRACT(EPOCH FROM (now() - pg_last_xact_replay_timestamp()))::int ELSE 0 END" 2>/dev/null)
    echo "${lag:-null}"
}

# Database sizes (top 5 by size)
mysql_db_sizes() {
    local sizes
    sizes=$(mysql -e "SELECT table_schema AS db, ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size_mb FROM information_schema.tables GROUP BY table_schema ORDER BY size_mb DESC LIMIT 5" -sN 2>/dev/null | awk '{printf "{\"name\":\"%s\",\"size_mb\":%s},", $1, $2}' | sed 's/,$//')
    echo "[${sizes}]"
}

pg_db_sizes() {
    local sizes
    sizes=$(sudo -u postgres psql -tAc "SELECT datname, pg_database_size(datname)/1024/1024 AS size_mb FROM pg_database WHERE datistemplate = false ORDER BY size_mb DESC LIMIT 5" 2>/dev/null | awk -F'|' '{printf "{\"name\":\"%s\",\"size_mb\":%s},", $1, $2}' | sed 's/,$//')
    echo "[${sizes}]"
}

# Build JSON based on detected DB
db_type=$(detect_db)

if [ "$db_type" = "mysql" ]; then
    cat <<EOF
{
    "engine": "mysql",
    "status": "$(db_status)",
    "slow_queries": $(mysql_slow_queries),
    "active_connections": $(mysql_connections),
    "max_connections": $(mysql_max_connections),
    "replication_lag_seconds": $(mysql_replication_lag),
    "database_sizes": $(mysql_db_sizes)
}
EOF
elif [ "$db_type" = "postgresql" ]; then
    cat <<EOF
{
    "engine": "postgresql",
    "status": "$(db_status)",
    "active_connections": $(pg_connections),
    "max_connections": $(pg_max_connections),
    "replication_lag_seconds": $(pg_replication_lag),
    "database_sizes": $(pg_db_sizes)
}
EOF
else
    cat <<EOF
{
    "engine": "none",
    "status": "not_installed"
}
EOF
fi
