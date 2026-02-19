# OpsJur — Agent System

## Overview

Agents are lightweight bash scripts that run on monitored servers via cron. They collect system data through a modular plugin system and push JSON reports to the central app over HTTPS. Agents are self-updating and report-only — they never accept commands.

## Agent Structure on Server

```
/opt/opsjur/
├── agent.sh              # Core orchestrator (self-update, run modules, send report)
├── agent.conf            # Config (API key, server ID, central URL, modules list)
├── lib/
│   └── sanitize.sh       # Shared secret redaction library
└── modules/
    ├── base.sh           # Disk, CPU, memory, uptime, load, processes
    ├── web.sh            # Nginx/Apache status, SSL certs, error logs
    ├── db.sh             # Slow queries, replication, connections, DB sizes
    └── security.sh       # SSH attempts, open ports, updates, file changes
```

## Core Agent Script (agent.sh)

The core agent does 4 things on each run:

1. **Self-update** — checks remote version, downloads + verifies checksum, replaces itself
2. **Update libraries** — checks sanitize.sh checksum, downloads if changed
3. **Update + run modules** — for each assigned module: check checksum, update if needed, run and capture JSON
4. **Send report** — POST combined JSON to central app

Key implementation details:
- Uses `set -euo pipefail` for strict error handling
- All curl calls include `Authorization: Bearer` and `Accept: application/json` headers
- Supports `CURL_INSECURE` config flag for self-signed certs (adds `-k` to all curl calls)
- SHA256 checksum verification for all downloads (agent, modules, libs)
- Logs to `/var/log/opsjur-agent.log` with UTC timestamps

## Agent Config (agent.conf)

```bash
AGENT_VERSION="1.0.0"
SERVER_ID="4"
API_KEY="hex-token-generated-at-registration"
CENTRAL_URL="https://your-opsjur-instance.com"
MODULES="base web security"
CURL_INSECURE=""   # Set to "1" for self-signed certs (local dev)
```

Written once during bootstrap. The `MODULES` list determines which module scripts run on each cycle.

## Module Format

Each module is a standalone bash script that outputs a JSON object to stdout:

```bash
#!/bin/bash
set -euo pipefail
source /opt/opsjur/lib/sanitize.sh

# ... helper functions ...

cat <<EOF
{
    "metric_name": $(helper_function),
    "string_value": "$(sanitize "$(another_function)")"
}
EOF
```

### Implemented Modules

| Module | What it collects |
|--------|-----------------|
| **base.sh** | Disk usage %, memory usage %, CPU usage %, uptime since, load average (1/5/15 min), failed systemd services count + names, total processes |
| **web.sh** | Web server detection (nginx/apache/none), service status, SSL cert days remaining, error log tail (last 20 lines, sanitized), failed auth attempts (401/403 from access log), active connections |
| **db.sh** | Database detection (MySQL/PostgreSQL/none), service status, slow queries count, active/max connections, replication lag seconds, top 5 database sizes |
| **security.sh** | Failed SSH attempts (24h), top 10 attacker IPs, failed sudo attempts (24h), open listening ports, pending system updates, pending security updates, suspicious file changes in /etc /usr/bin /usr/sbin (last 24h), root logins (24h) |

## Bootstrap Script

Generated per-server by the `GET /api/agent/bootstrap` endpoint. Embeds server-specific config (server ID, central URL, modules, report frequency). The bootstrap:

1. Checks for `API_KEY` environment variable
2. Creates `/opt/opsjur/modules` and `/opt/opsjur/lib` directories
3. Writes `agent.conf` with embedded config + `CURL_INSECURE` if set
4. Downloads agent.sh, sanitize.sh, and all assigned modules (with checksum verification)
5. Creates `opsjur` system user (no-login shell)
6. Sets up cron job (default every 5 minutes)
7. Creates log file with correct ownership
8. Registers agent with central app (sends hostname + IP + version)

Usage (production):
```bash
curl -sf -H "Authorization: Bearer <API_KEY>" \
    https://opsjur.example.com/api/agent/bootstrap \
    | API_KEY=<key> bash
```

Usage (local dev with Valet / self-signed certs):
```bash
curl -ksf -H "Authorization: Bearer <API_KEY>" \
    https://opsjur.test/api/agent/bootstrap \
    | API_KEY=<key> CURL_INSECURE=1 bash
```

## Module Update Flow

1. On each agent run, agent checks module checksums via `/api/agent/checksum?type=module&name=<name>`
2. Compares remote checksum to local `sha256sum` of the module file
3. If different, downloads new module from `/api/agent/download?type=module&name=<name>`
4. Verifies downloaded file's checksum matches remote
5. If valid, replaces module file; if mismatch, logs error and keeps old version
6. Updated module runs on the same cycle

Module scripts are stored in the `agent_modules` database table and seeded from `resources/agents/` files via the `AgentModuleSeeder`.

## Secret Filtering (Critical)

Agents collect logs and config data that may accidentally contain passwords, tokens, API keys, and secrets. These must **never** reach the central server or the LLM. Filtering happens at two layers:

### Layer 1: Agent-side (before sending)

All modules source `/opt/opsjur/lib/sanitize.sh` which provides `sanitize()` and `sanitize_file()` functions:

```bash
sanitize() {
    local input="$1"
    # Password/token patterns: password=xxx, token=xxx, secret=xxx
    input=$(echo "$input" | sed -E 's/(password|passwd|pwd|secret|token)=\S+/\1=***REDACTED***/gi')
    # JWT tokens: eyJ...
    input=$(echo "$input" | sed -E 's/eyJ[A-Za-z0-9_-]+\.eyJ[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+/***REDACTED***/g')
    # AWS access keys: AKIA...
    input=$(echo "$input" | sed -E 's/AKIA[0-9A-Z]{16}/***REDACTED***/g')
    # AWS secret keys (40 chars base64-like)
    input=$(echo "$input" | sed -E 's/[A-Za-z0-9/+=]{40}/***REDACTED***/g')
    # API keys: sk-..., sk_live_..., sk_test_...
    input=$(echo "$input" | sed -E 's/sk[-_][A-Za-z0-9_-]{20,}/***REDACTED***/g')
    # GitHub tokens: ghp_, gho_, ghs_, ghr_
    input=$(echo "$input" | sed -E 's/gh[posr]_[A-Za-z0-9_]{36,}/***REDACTED***/g')
    # Authorization headers
    input=$(echo "$input" | sed -E 's/(Authorization:\s*)(Bearer|Basic|Token)\s+\S+/\1\2 ***REDACTED***/gi')
    # Database connection strings
    input=$(echo "$input" | sed -E 's/(mysql|postgres|postgresql|redis|mongodb):\/\/[^@]+@/\1:\/\/***REDACTED***@/g')
    # Custom patterns from agent.conf REDACT_PATTERNS
    ...
    echo "$input"
}
```

### Layer 2: Server-side (before storing + before LLM)

The `ReportSanitizer` service runs a second pass on received report data:

```php
final class ReportSanitizer
{
    private const PATTERNS = [
        '/(?:password|passwd|pwd|secret|token|api_key|apikey|auth)[=: ]+\S+/i',
        '/eyJ[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+/',  // JWT
        '/AKIA[A-Z0-9]{16}/',                                       // AWS
        '/sk-[a-zA-Z0-9]{20,}/',                                    // API keys
        '/ghp_[a-zA-Z0-9]{36}/',                                    // GitHub
    ];
}
```

**Why two layers:**
- Agent-side: prevents secrets from ever leaving the server
- Server-side: catches anything the agent missed (defense in depth)
- Before LLM: final check so secrets never enter Claude's context

### Custom patterns per server

Users can add custom redaction patterns via agent.conf:

```bash
REDACT_PATTERNS="STRIPE_KEY|SENDGRID|MY_CUSTOM_SECRET"
```

### What modules should NEVER collect
- Full `.env` files
- Config files containing credentials
- Database dumps or query results with user data
- Private keys or certificate files
- Full request/response bodies from application logs

Modules should only collect **aggregated metrics** and **error messages**, never raw config or data.

## API Endpoints

| Endpoint | Method | Purpose |
|----------|--------|---------|
| `/api/agent/register` | POST | Register agent (sends hostname, IP, version) |
| `/api/agent/report` | POST | Submit metrics report (rate limited: 1/min/server) |
| `/api/agent/version` | GET | Check latest agent version |
| `/api/agent/download` | GET | Download script (`type=agent\|module\|lib`, `name=<name>`) |
| `/api/agent/checksum` | GET | Get SHA256 checksum (`type=agent\|module\|lib`, `name=<name>`) |
| `/api/agent/bootstrap` | GET | Get server-specific bootstrap bash script |

All endpoints require `Authorization: Bearer <api_key>` header.

## Report JSON Format

What the central app receives from each agent:

```json
{
    "server_id": "4",
    "timestamp": "2026-02-19T14:23:33Z",
    "modules": {
        "base": {
            "disk_usage_percent": 58,
            "memory_usage_percent": 5.3,
            "cpu_usage_percent": 4.1,
            "uptime_since": "2026-02-17 05:20:04",
            "load_average": "0.80 0.74 0.73",
            "failed_services": 0,
            "failed_service_names": "none",
            "total_processes": 35
        },
        "web": {
            "webserver": "nginx",
            "webserver_status": "active",
            "ssl_cert_days_remaining": -1,
            "error_log_tail": [],
            "failed_auth_attempts_24h": 0,
            "active_connections": -1
        },
        "security": {
            "failed_ssh_attempts_24h": 3,
            "ssh_attacker_ips": ["192.168.1.100", "172.16.0.10", "10.0.0.50"],
            "failed_sudo_attempts_24h": 0,
            "open_ports": [22, 80, 443],
            "pending_updates": 0,
            "pending_security_updates": 0,
            "suspicious_file_changes": [],
            "root_logins_24h": 0
        }
    }
}
```

## Security Layers

| Layer | What it protects against |
|-------|------------------------|
| **Secret filtering (agent)** | Secrets leaking from logs to central server |
| **Secret filtering (server)** | Secrets reaching storage or LLM (defense in depth) |
| SHA256 checksum verification | Corrupted or tampered downloads |
| GPG signature (Phase 2) | Tampered scripts even if server is compromised |
| Dedicated `opsjur` user | Limits blast radius if agent is exploited |
| Per-server API key (hashed) | Unauthorized agents, allows individual revocation |
| HTTPS only | Man-in-the-middle attacks |
| One-way data flow | Eliminates remote code execution entirely |
| Module whitelist | Agent only runs modules listed in config |
| Rate limiting | 1 report per minute per server |

## Test Server (Docker)

For testing the agent end-to-end without a real server, a Docker container simulates a Linux environment:

```bash
# Start the test server container
docker compose -f docker-compose.test-server.yml up -d

# Create a test server in the app (run locally, not in Docker)
php artisan opsjur:create-test-server

# Bootstrap the agent inside the container
docker compose -f docker-compose.test-server.yml exec test-server bash -c \
    "curl -ksf -H 'Authorization: Bearer <KEY>' https://opsjur.test/api/agent/bootstrap \
    | API_KEY=<KEY> CURL_INSECURE=1 bash"

# Run the agent manually
docker compose -f docker-compose.test-server.yml exec test-server bash /opt/opsjur/agent.sh
```

The test container (Ubuntu 22.04) includes: curl, jq, cron, procps, sysstat, iproute2, net-tools, nginx, openssh-server, openssl. It uses `extra_hosts: opsjur.test:host-gateway` to reach the Valet app on the host machine. A fake systemctl shim handles systemd calls that don't work in Docker.

See `scripts/test-agent.sh` for a helper script with `setup`, `bootstrap`, `run`, `logs`, `shell`, and `stop` subcommands.
