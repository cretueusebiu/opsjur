#!/bin/bash
# OpsJur Agent — Core orchestrator
# Checks for updates, runs assigned modules, sends report to central server.
set -euo pipefail

AGENT_DIR="/opt/opsjur"
CONF_FILE="${AGENT_DIR}/agent.conf"
LOG_FILE="/var/log/opsjur-agent.log"

# Load config
if [ ! -f "$CONF_FILE" ]; then
    echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) ERROR: Config file not found: ${CONF_FILE}" >> "$LOG_FILE"
    exit 1
fi
source "$CONF_FILE"

# Load sanitize library
source "${AGENT_DIR}/lib/sanitize.sh"

# Logging helper
log() {
    echo "$(date -u +%Y-%m-%dT%H:%M:%SZ) $1" >> "$LOG_FILE"
}

# Headers for API calls
AUTH_HEADER="Authorization: Bearer ${API_KEY}"
ACCEPT_HEADER="Accept: application/json"

# Skip TLS verification if configured (for self-signed certs in local dev)
CURL_K=""
if [ -n "${CURL_INSECURE:-}" ]; then
    CURL_K="-k"
fi

# --- Self-update ---
self_update() {
    log "INFO: Checking for updates..."

    local remote_version
    remote_version=$(curl $CURL_K -sf -H "$AUTH_HEADER" "${CENTRAL_URL}/api/agent/version" 2>/dev/null | grep -o '"version":"[^"]*"' | cut -d'"' -f4)

    if [ -z "$remote_version" ]; then
        log "WARN: Could not check remote version"
        return
    fi

    if [ "$remote_version" = "$AGENT_VERSION" ]; then
        log "INFO: Agent is up to date (v${AGENT_VERSION})"
        return
    fi

    log "INFO: Update available: v${AGENT_VERSION} -> v${remote_version}"

    # Download new agent
    local tmp_agent
    tmp_agent=$(mktemp)
    curl $CURL_K -sf -H "$AUTH_HEADER" "${CENTRAL_URL}/api/agent/download?type=agent" -o "$tmp_agent"

    # Verify checksum
    local expected_checksum
    expected_checksum=$(curl $CURL_K -sf -H "$AUTH_HEADER" "${CENTRAL_URL}/api/agent/checksum?type=agent" 2>/dev/null | grep -o '"checksum":"[^"]*"' | cut -d'"' -f4)

    local actual_checksum
    actual_checksum=$(sha256sum "$tmp_agent" | awk '{print $1}')

    if [ "$expected_checksum" != "$actual_checksum" ]; then
        log "ERROR: Checksum mismatch for agent update. Expected: ${expected_checksum}, Got: ${actual_checksum}"
        rm -f "$tmp_agent"
        return
    fi

    # Replace agent script
    cp "$tmp_agent" "${AGENT_DIR}/agent.sh"
    chmod +x "${AGENT_DIR}/agent.sh"
    rm -f "$tmp_agent"

    # Update version in config
    sed -i "s/^AGENT_VERSION=.*/AGENT_VERSION=\"${remote_version}\"/" "$CONF_FILE"

    log "INFO: Agent updated to v${remote_version}"
}

# --- Module update ---
update_module() {
    local module_name="$1"
    local module_file="${AGENT_DIR}/modules/${module_name}.sh"

    # Get remote checksum
    local remote_checksum
    remote_checksum=$(curl $CURL_K -sf -H "$AUTH_HEADER" "${CENTRAL_URL}/api/agent/checksum?type=module&name=${module_name}" 2>/dev/null | grep -o '"checksum":"[^"]*"' | cut -d'"' -f4)

    if [ -z "$remote_checksum" ]; then
        log "WARN: Could not get checksum for module ${module_name}"
        return
    fi

    # Check local checksum
    local local_checksum=""
    if [ -f "$module_file" ]; then
        local_checksum=$(sha256sum "$module_file" | awk '{print $1}')
    fi

    if [ "$remote_checksum" = "$local_checksum" ]; then
        return  # Module is up to date
    fi

    log "INFO: Updating module: ${module_name}"

    local tmp_module
    tmp_module=$(mktemp)
    curl $CURL_K -sf -H "$AUTH_HEADER" "${CENTRAL_URL}/api/agent/download?type=module&name=${module_name}" -o "$tmp_module"

    local actual_checksum
    actual_checksum=$(sha256sum "$tmp_module" | awk '{print $1}')

    if [ "$remote_checksum" != "$actual_checksum" ]; then
        log "ERROR: Checksum mismatch for module ${module_name}"
        rm -f "$tmp_module"
        return
    fi

    cp "$tmp_module" "$module_file"
    chmod +x "$module_file"
    rm -f "$tmp_module"

    log "INFO: Module ${module_name} updated"
}

# --- Update shared libraries ---
update_lib() {
    local lib_name="$1"
    local lib_file="${AGENT_DIR}/lib/${lib_name}.sh"

    local remote_checksum
    remote_checksum=$(curl $CURL_K -sf -H "$AUTH_HEADER" "${CENTRAL_URL}/api/agent/checksum?type=lib&name=${lib_name}" 2>/dev/null | grep -o '"checksum":"[^"]*"' | cut -d'"' -f4)

    if [ -z "$remote_checksum" ]; then
        return
    fi

    local local_checksum=""
    if [ -f "$lib_file" ]; then
        local_checksum=$(sha256sum "$lib_file" | awk '{print $1}')
    fi

    if [ "$remote_checksum" = "$local_checksum" ]; then
        return
    fi

    log "INFO: Updating library: ${lib_name}"
    local tmp_lib
    tmp_lib=$(mktemp)
    curl $CURL_K -sf -H "$AUTH_HEADER" "${CENTRAL_URL}/api/agent/download?type=lib&name=${lib_name}" -o "$tmp_lib"
    cp "$tmp_lib" "$lib_file"
    chmod +x "$lib_file"
    rm -f "$tmp_lib"
}

# --- Run a module and capture output as JSON ---
run_module() {
    local module_name="$1"
    local module_file="${AGENT_DIR}/modules/${module_name}.sh"

    if [ ! -f "$module_file" ]; then
        log "WARN: Module not found: ${module_name}"
        echo "{}"
        return
    fi

    local output
    output=$(bash "$module_file" 2>&1) || true

    echo "$output"
}

# --- Main ---
main() {
    log "INFO: Agent run started"

    # Self-update check
    self_update

    # Update shared libraries
    update_lib "sanitize"

    # Reload sanitize lib in case it was updated
    source "${AGENT_DIR}/lib/sanitize.sh"

    # Update and run each module
    local timestamp
    timestamp=$(date -u +%Y-%m-%dT%H:%M:%SZ)
    local modules_json="{"
    local first=true

    for module_name in $MODULES; do
        update_module "$module_name"

        local module_output
        module_output=$(run_module "$module_name")

        if [ "$first" = true ]; then
            first=false
        else
            modules_json+=","
        fi
        modules_json+="\"${module_name}\":${module_output}"
    done
    modules_json+="}"

    # Build report payload
    local payload
    payload=$(cat <<EOF
{
    "server_id": "${SERVER_ID}",
    "timestamp": "${timestamp}",
    "modules": ${modules_json}
}
EOF
)

    # Send report
    local response
    response=$(curl $CURL_K -sf -X POST \
        -H "$AUTH_HEADER" \
        -H "$ACCEPT_HEADER" \
        -H "Content-Type: application/json" \
        -d "$payload" \
        "${CENTRAL_URL}/api/agent/report" 2>&1) || true

    if echo "$response" | grep -q '"status":"received"'; then
        log "INFO: Report sent successfully"
    else
        log "ERROR: Failed to send report: ${response}"
    fi

    log "INFO: Agent run completed"
}

main "$@"
