# OpsJur — Phase 1 MVP Build Summary

## What Was Built

OpsJur Phase 1 is a complete server monitoring + LLM analysis platform. Lightweight bash agents run on monitored servers, collect metrics and logs through a modular plugin system, and push JSON reports to a central Laravel app. The app evaluates thresholds, detects anomalies, and feeds daily digests to Claude API for plain-English analysis and alerts.

### Tech Stack
- **Backend:** Laravel 12 (PHP 8.4) + Breeze auth
- **Frontend:** Vue 3 + Inertia.js + TypeScript + Vite
- **UI:** shadcn-vue (reka-ui v2) + Tailwind CSS 4
- **Database:** MySQL 8.0, Redis 7 (cache/queues/sessions)
- **Agents:** Bash scripts (modular, self-updating)
- **LLM:** Claude API (Anthropic) via HTTP facade
- **Notifications:** Slack webhooks + Email
- **Local dev:** Laravel Valet at `https://opsjur.test`

---

## Architecture

### Backend Pattern: Actions + Services
- **Actions** (`app/Actions/`) — one class per operation, single `__invoke` method
- **Services** (`app/Services/`) — shared logic used by multiple actions
- **Controllers** — thin, delegate to Actions, return Inertia responses

### Key Components

| Component | Files | Purpose |
|-----------|-------|---------|
| **Enums** | `app/Enums/` (5 enums) | ServerStatus, ServerType, AlertSeverity, AlertChannel, AnalysisType |
| **Models** | `app/Models/` (4 + User) | Server, AgentReport, Analysis, AgentModule |
| **Server Actions** | `app/Actions/Server/` | AddServer, RemoveServer, RevokeApiKey, RegenerateBootstrap |
| **Agent Actions** | `app/Actions/Agent/` | RegisterAgent, ProcessReport |
| **Analysis Actions** | `app/Actions/Analysis/` | RunDigest |
| **Services** | `app/Services/` | DigestCompiler, ClaudeAnalyzer, ReportSanitizer, ThresholdEvaluator |
| **Jobs** | `app/Jobs/` | ProcessAgentReport, RunAnomalyCheck, RunDailyDigest, SendNotification |
| **Agent Scripts** | `resources/agents/` | agent.sh, lib/sanitize.sh, modules/{base,web,db,security}.sh |

### Data Flow
```
Agent (cron every 5min) → POST /api/agent/report → ProcessReport Action
  → Store AgentReport → ProcessAgentReport Job → ThresholdEvaluator → Update Server Status
    → RunAnomalyCheck Job → Compare to history → Create Analysis if spike detected

Scheduler (daily 07:00) → RunDailyDigest Job → DigestCompiler → ClaudeAnalyzer
  → Store Analysis → SendNotification Job → Email/Slack if severity ≥ warning
```

---

## What Each Module Collects

| Module | Metrics |
|--------|---------|
| **base.sh** | Disk %, memory %, CPU %, uptime, load average, failed systemd services, process count |
| **web.sh** | Web server type (nginx/apache), status, SSL cert days remaining, error log tail, failed auth attempts (401/403), active connections |
| **db.sh** | DB engine (MySQL/PostgreSQL), status, slow queries, active/max connections, replication lag, top 5 database sizes |
| **security.sh** | Failed SSH attempts (24h), top 10 attacker IPs, failed sudo attempts, open ports, pending updates, pending security updates, suspicious file changes in /etc /usr/bin /usr/sbin, root logins |

---

## Agent System Design

- **Self-updating:** Agent checks version + checksums on each run, downloads updates automatically
- **Modular:** Each server gets assigned modules based on its type (web, db, worker, custom)
- **Two-layer secret filtering:** Agent-side sanitize.sh + server-side ReportSanitizer
- **Custom Bearer token auth:** SHA256-hashed per-server API keys (not Sanctum)
- **One-way data flow:** Agents push reports only, never accept commands
- **Bootstrap:** One-liner curl command installs agent, creates cron, registers with central app

### API Endpoints (all require Bearer token)
| Endpoint | Method | Purpose |
|----------|--------|---------|
| `/api/agent/register` | POST | Register agent with hostname/IP |
| `/api/agent/report` | POST | Submit metrics report (rate limited 1/min) |
| `/api/agent/version` | GET | Check latest agent version |
| `/api/agent/download` | GET | Download script (agent/module/lib) |
| `/api/agent/checksum` | GET | Get SHA256 checksum |
| `/api/agent/bootstrap` | GET | Get server-specific bootstrap script |

---

## Frontend Pages

| Page | Route | What it shows |
|------|-------|---------------|
| Dashboard | `/dashboard` | Health overview cards, server grid, latest analysis |
| Server List | `/servers` | All servers with status badges, report counts |
| Add Server | `/servers/create` | Form for name, hostname, type selection |
| Server Detail | `/servers/{id}` | Metrics, report history, bootstrap command, key management |
| Analysis List | `/analyses` | Paginated list, filterable by type/severity |
| Analysis Detail | `/analyses/{id}` | Full LLM analysis with severity, included servers |
| Notification Settings | `/settings/notifications` | Email toggle, Slack webhook URL |

---

## Test Infrastructure

### Test Suite
- **108 tests, 405 assertions** — all passing
- Feature tests for Server, Agent, Analysis, Jobs, Notifications, Settings
- Unit tests for DigestCompiler, ThresholdEvaluator
- Integration tests: FullFlowTest (create→register→report→status), AnalysisFlowTest (reports→digest→analysis→notification)
- SQLite in-memory for test DB, Http::fake for Claude API

### Docker Test Server
A standalone Docker container (Ubuntu 22.04) simulates a Linux server for end-to-end agent testing:

```bash
# Full automated flow
./scripts/test-agent.sh setup

# Or step by step
docker compose -f docker-compose.test-server.yml up -d --build
php artisan opsjur:create-test-server
# Copy bootstrap command from output
./scripts/test-agent.sh run    # trigger manual report
./scripts/test-agent.sh logs   # check agent logs
```

The container includes nginx, sshd, procps, sysstat, and a fake systemctl shim. Uses `extra_hosts: opsjur.test:host-gateway` to reach Valet on the host.

---

## Bugs Fixed During E2E Testing

These were discovered and fixed during end-to-end testing with the Docker test server:

1. **Crontab pipeline failure under `pipefail`** — `crontab -l` returns exit 1 when no crontab exists, and `grep -v` returns exit 1 on empty input. Fixed with `|| true` on both commands in the bootstrap script pipeline.

2. **CRLF line endings in DB-seeded scripts** — Windows files have `\r\n`, causing `#!/bin/bash\r` on Linux. Fixed in `AgentModuleSeeder` with `str_replace("\r\n", "\n", ...)`.

3. **Missing `Accept: application/json` header** — Without it, Laravel returns 302 redirect on validation failure instead of 422 JSON. Fixed by adding the header to agent.sh report POST.

4. **`grep -c || echo "0"` double output** — `grep -c` prints "0" AND exits 1, triggering `|| echo "0"` for a second "0", breaking JSON. Fixed by capturing in variable: `count=$(grep -c ... || true); echo "${count:-0}"`.

5. **Fake systemctl ignoring `--quiet` flag** — Always echoed "active" even with `--quiet`, breaking web server detection. Fixed by checking for `--quiet` in shim args.

---

## Key Design Decisions

1. **Custom agent auth over Sanctum** — Simple SHA-256 hashed Bearer token, no extra tables or package. Agents don't need Sanctum's SPA/token features.

2. **API key shown once** — Plaintext returned at server creation, only SHA256 hash stored in DB. More secure, similar to how GitHub/Stripe handle API keys.

3. **Three queue channels** — `reports`, `analysis`, `notifications` for isolated workloads. Reports are high-frequency, analysis involves LLM calls, notifications are fire-and-forget.

4. **Soft deletes on servers only** — Preserves report history for trend analysis even after server removal.

5. **Two-layer secret filtering** — Agent-side bash sanitize() prevents secrets from leaving the server. Server-side PHP ReportSanitizer catches anything missed (defense in depth). Both run before data reaches storage or LLM.

6. **Claude API via HTTP facade** — No extra SDK package, just `Http::withHeaders()->post()`. Simpler, testable with `Http::fake()`.

7. **`CURL_INSECURE` propagation** — Bootstrap embeds the flag in agent.conf, agent.sh reads it and adds `-k` to all curl calls. Enables local dev with Valet's self-signed certs without compromising production security.

---

## File Counts

- ~81 new files created across the project
- 5 database migrations
- 4 model factories
- 5 enums
- 7 actions
- 4 services
- 4 queue jobs
- 6 agent API endpoints
- 5 agent bash scripts
- 7 frontend pages
- ~15 Vue components
- 108 tests

---

## What's Next (Phase 2)

See [FEATURES.md](FEATURES.md) for the full roadmap. Key Phase 2 items:
- `worker.sh` and `docker.sh` agent modules
- GPG signature verification for agent downloads
- Real-time dashboard updates (WebSockets/polling)
- Trend charts for server metrics
- Cross-server correlation analysis
- Team/organization support
