# OpsJur — Features & Roadmap

## Phase 1 — MVP (Complete)

Core functionality to prove the concept and start using it immediately.

### Authentication & Users
- [x] User registration and login (Laravel Breeze)
- [x] User dashboard (list of servers, overall health status)

### Server Management
- [x] Add server (name, type: web/db/worker/custom)
- [x] Generate bootstrap command per server (one-liner install)
- [x] Generate per-server API key for agent authentication
- [x] Revoke server API key (regenerates new key)
- [x] Remove server (soft delete)
- [x] Server detail page (latest report, history, status)

### Agent System
- [x] Base agent script with self-update and module orchestration
- [x] Agent registration endpoint (`POST /api/agent/register`)
- [x] Agent report endpoint (`POST /api/agent/report`) with rate limiting (1/min/server)
- [x] Agent version check endpoint (`GET /api/agent/version`)
- [x] Agent download endpoint (`GET /api/agent/download`) with type param (agent/module/lib)
- [x] Agent checksum endpoint (`GET /api/agent/checksum`)
- [x] SHA256 checksum verification for agent and module downloads
- [x] Bootstrap script generation (installs agent + cron, registers with central app)
- [x] Shared sanitize library downloaded and loaded by agent

### Data Collection (Agent Modules)
- [x] **base.sh** — disk usage, CPU, memory, uptime, load, failed services, total processes
- [x] **web.sh** — nginx/apache detection + status, SSL cert expiry, error log tail, failed auth attempts, active connections
- [x] **db.sh** — MySQL/PostgreSQL detection, slow queries, replication lag, connections, database sizes
- [x] **security.sh** — failed SSH attempts, attacker IPs, sudo attempts, open ports, pending updates, security updates, suspicious file changes, root logins

### LLM Analysis
- [x] Compile server reports into a markdown digest (DigestCompiler service)
- [x] Send digest to Claude API with infrastructure context (ClaudeAnalyzer service)
- [x] Store LLM analysis results with severity classification
- [x] Display analysis on dashboard and dedicated pages
- [x] Daily scheduled digest (RunDailyDigest job, configurable time)
- [x] Anomaly detection — automatic analysis triggered by report spikes (RunAnomalyCheck job)

### Notifications
- [x] Email notifications for warning/critical severity
- [x] Slack webhook notifications for warning/critical severity
- [x] Notification preferences per user (email toggle, Slack webhook URL)

### Threshold Evaluation
- [x] Configurable thresholds for disk, memory, CPU, SSH attempts
- [x] Automatic server status updates (online/warning/critical) based on report data
- [x] Anomaly detection comparing current report to historical averages

### Testing
- [x] 108 tests, 405 assertions — full suite passing
- [x] Integration tests (FullFlowTest, AnalysisFlowTest)
- [x] Feature tests for all domains (Server, Agent, Analysis, Jobs, Notifications, Settings)
- [x] Unit tests for services (DigestCompiler, ThresholdEvaluator)

### Test Server (Docker)
- [x] Docker container simulating a Linux server for agent testing
- [x] Standalone compose file (`docker-compose.test-server.yml`)
- [x] Helper script (`scripts/test-agent.sh`) with setup/bootstrap/run/logs/shell/stop commands
- [x] Artisan command (`opsjur:create-test-server`) for creating test servers with API keys
- [x] HTTPS support with self-signed certs (CURL_INSECURE flag)

---

## Phase 2 — Production Ready

Enhancements once MVP is validated and running.

### Agent Enhancements
- [ ] **worker.sh** — queue health, job processing rate, failed jobs
- [ ] **docker.sh** — container status, resource usage, image versions
- [ ] GPG signature verification for agent downloads
- [ ] Agent config served from central app (which modules to run, frequency)
- [ ] Configurable report frequency per server (default 5min)

### Dashboard & UI
- [ ] Search and filter servers
- [ ] Real-time status updates (WebSockets/polling)
- [ ] Trend charts for server metrics over time

### Analysis
- [ ] Cross-server correlation (e.g. "API errors spiked after deploy")
- [ ] Trend analysis ("disk growing 2%/day, full in 3 weeks")

### Teams & Permissions
- [ ] Team/organization support
- [ ] Role-based access (admin, viewer)
- [ ] Shared server groups

---

## Phase 3 — Advanced

Future enhancements if the project grows.

### Integrations
- [ ] Grafana integration (pull dashboard data for LLM context)
- [ ] Prometheus metrics export
- [ ] Discord notifications
- [ ] PagerDuty / OpsGenie integration
- [ ] Webhook support (custom notification targets)

### Agent Ecosystem
- [ ] Custom module builder (write modules from dashboard)
- [ ] Module marketplace (share modules between users)
- [ ] Windows agent support (PowerShell)
- [ ] Agent health monitoring (detect when agents stop reporting)

### Intelligence
- [ ] Infrastructure context profiles (teach the LLM about your specific setup)
- [ ] Runbook suggestions (recommended actions for common issues)
- [ ] Incident timeline (correlate events across servers)
- [ ] Cost optimization suggestions

### Platform
- [ ] API for third-party integrations
- [ ] Multi-region support
- [ ] Audit log
- [ ] Export reports (PDF, CSV)
- [ ] Mobile-friendly dashboard
