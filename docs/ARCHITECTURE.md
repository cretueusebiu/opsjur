# OpsJur — Architecture

## System Overview

```
┌──────────────────────────────────────────────────────────────┐
│                      CENTRAL APP                             │
│                                                              │
│  ┌─────────┐   ┌──────────┐   ┌──────────┐   ┌───────────┐ │
│  │  Agent   │   │  Report   │   │   LLM    │   │  Notifi-  │ │
│  │ Manager  │   │ Collector │   │ Analyzer │   │  cations  │ │
│  │          │   │          │   │          │   │           │ │
│  │ - serve  │   │ - receive │   │ - compile│   │ - Slack   │ │
│  │   scripts│   │   reports │   │   digest │   │ - Email   │ │
│  │ - version│   │ - validate│   │ - Claude │   │ - per     │ │
│  │   check  │   │ - store   │   │   API    │   │   severity│ │
│  │ - keys   │   │          │   │ - store  │   │           │ │
│  └─────────┘   └──────────┘   └──────────┘   └───────────┘ │
│        ↑              ↑             │               │        │
│        │              │             ↓               ↓        │
│  ┌─────────┐   ┌──────────┐   ┌──────────┐   ┌───────────┐ │
│  │  Auth   │   │ Database  │   │  Queue   │   │ Dashboard │ │
│  │ (token) │   │ (MySQL)   │   │ (Redis)  │   │ (Vue 3)   │ │
│  └─────────┘   └──────────┘   └──────────┘   └───────────┘ │
└──────────────────────────────────────────────────────────────┘
         ↑ HTTPS
         │
    ┌────┴────┐    ┌──────────┐    ┌──────────┐
    │ Agent 1 │    │ Agent 2  │    │ Agent N  │
    │ (web)   │    │ (db)     │    │ (worker) │
    └─────────┘    └──────────┘    └──────────┘
```

## Request Flows

**Dashboard (Inertia):**
```
Browser → Laravel Router → Controller → Action → Model → Database
                                    ↓
                            Inertia Response
                                    ↓
                            Vue Component
```

**Agent Report (API):**
```
Agent → POST /api/agent/report → AuthenticateAgent middleware → AgentController
                                                                      ↓
                                                    ProcessReport Action (sanitize + store)
                                                                      ↓
                                                    Dispatch ProcessAgentReport job
                                                                      ↓
                                                    ThresholdEvaluator → update server status
                                                                      ↓
                                                    Dispatch RunAnomalyCheck job
                                                                      ↓
                                                    Compare to history → create Analysis if spike
```

**LLM Analysis (Scheduled):**
```
Scheduler → RunDailyDigest job (for each user with servers)
                    ↓
            DigestCompiler service (compile markdown from reports)
                    ↓
            ClaudeAnalyzer service (POST to Claude API)
                    ↓
            Store Analysis → SendNotification job (if severity > info)
```

## Backend Architecture: Actions + Services

**Actions** (`app/Actions/`) — one class per operation, single `__invoke` method:

| Action | Purpose |
|--------|---------|
| `Server\AddServer` | Create server, generate API key, assign default modules by type |
| `Server\RemoveServer` | Soft-delete server |
| `Server\RevokeApiKey` | Generate new API key, hash and store, set server offline |
| `Server\RegenerateBootstrap` | Generate bash bootstrap script with embedded config |
| `Agent\RegisterAgent` | Update server hostname/IP/version, set status online |
| `Agent\ProcessReport` | Sanitize report data, store AgentReport, dispatch job |
| `Analysis\RunDigest` | Compile digest → Claude API → store Analysis |

**Services** (`app/Services/`) — shared logic used by multiple actions:

| Service | Purpose |
|---------|---------|
| `DigestCompiler` | Compile markdown digest from all user's servers + recent reports |
| `ClaudeAnalyzer` | Send digest to Claude API, extract severity from response |
| `ReportSanitizer` | Regex-based secret redaction on report data (defense in depth) |
| `ThresholdEvaluator` | Evaluate report data against thresholds, detect anomalies |

**Controllers** — thin, delegate to Actions:
```php
public function store(StoreServerRequest $request, AddServer $action): RedirectResponse
{
    $result = $action($request->user(), $request->validated());
    return redirect()->route('servers.show', $result['server'])
        ->with('api_key', $result['plaintext_key']);
}
```

## Components

### API Layer (`routes/api.php`)

| Endpoint | Method | Auth | Purpose |
|----------|--------|------|---------|
| `/api/agent/register` | POST | Bearer token | Register agent with hostname/IP |
| `/api/agent/report` | POST | Bearer token | Receive agent report (1/min/server rate limit) |
| `/api/agent/version` | GET | Bearer token | Check latest agent version |
| `/api/agent/download` | GET | Bearer token | Download agent/module/lib script |
| `/api/agent/checksum` | GET | Bearer token | Get SHA256 checksum for script |
| `/api/agent/bootstrap` | GET | Bearer token | Get server-specific bootstrap script |

### Dashboard (`routes/web.php` via Inertia)

| Route | Controller | Purpose |
|-------|-----------|---------|
| `GET /dashboard` | DashboardController | Health overview + latest analysis |
| `GET /servers` | ServerController@index | Server list with report counts |
| `GET /servers/create` | ServerController@create | Add server form |
| `POST /servers` | ServerController@store | Create server |
| `GET /servers/{server}` | ServerController@show | Server detail + last 20 reports |
| `DELETE /servers/{server}` | ServerController@destroy | Soft-delete server |
| `POST /servers/{server}/revoke-key` | ServerController@revokeKey | Regenerate API key |
| `GET /servers/{server}/bootstrap` | ServerController@bootstrap | Bootstrap script |
| `GET /analyses` | AnalysisController@index | Analysis list (filterable by type/severity) |
| `GET /analyses/{analysis}` | AnalysisController@show | Analysis detail |
| `GET /settings/notifications` | NotificationSettingsController@edit | Notification preferences |
| `PATCH /settings/notifications` | NotificationSettingsController@update | Save preferences |

### Database Schema

```
users
├── id
├── name, email, password
└── notification_preferences (JSON: email_enabled, slack_webhook_url)

servers (soft deletes)
├── id
├── user_id (FK)
├── name, hostname, ip_address
├── type (enum: web, db, worker, custom)
├── api_key (SHA256 hashed, unique)
├── agent_version
├── modules (JSON array — e.g. ["base", "web", "security"])
├── report_frequency (int, minutes, default 5)
├── status (enum: online, warning, critical, offline)
├── last_report_at, registered_at
└── timestamps, deleted_at

agent_reports
├── id
├── server_id (FK)
├── data (JSON — full sanitized report payload)
├── reported_at
└── timestamps

analyses
├── id
├── user_id (FK)
├── type (enum: daily_digest, anomaly_alert)
├── input_summary (text — markdown sent to LLM)
├── result (text — LLM response)
├── severity (enum: info, warning, critical)
├── servers (JSON — array of server IDs included)
└── timestamps

agent_modules
├── id
├── name (unique: agent, base, web, db, security, lib_sanitize)
├── version
├── script_content (longtext)
├── checksum (SHA256)
└── timestamps
```

### Queue Jobs

| Job | Queue | Trigger | Purpose |
|-----|-------|---------|---------|
| `ProcessAgentReport` | reports | On report received | Evaluate thresholds → update server status → dispatch anomaly check |
| `RunAnomalyCheck` | reports | After ProcessAgentReport | Compare current report to history (needs 3+ historical), create Analysis if spike detected |
| `RunDailyDigest` | analysis | Scheduled (daily at 07:00) | For each user with servers: compile → Claude API → store analysis → notify if severe |
| `SendNotification` | notifications | After analysis | Send HighSeverityAlert notification (email + Slack based on user prefs) |

### Authentication

**Users (Dashboard):**
- Standard Laravel auth via Breeze (session-based, Inertia)

**Agents (API):**
- Custom `AuthenticateAgent` middleware
- Bearer token extracted from `Authorization` header
- Token hashed with SHA256, looked up in `servers.api_key`
- Server object attached to request as `$request->attributes->get('server')`
- Invalid/missing token → 401 JSON response

### Threshold Configuration (`config/opsjur.php`)

```php
'thresholds' => [
    'disk'    => ['warning' => 80, 'critical' => 95],
    'memory'  => ['warning' => 80, 'critical' => 95],
    'cpu'     => ['warning' => 80, 'critical' => 95],
    'failed_ssh_attempts' => ['warning' => 50, 'critical' => 200],
],
```

The `ThresholdEvaluator` service checks report data against these thresholds and returns the worst status found. Anomaly detection compares current values to historical averages, flagging spikes >50%.

### Data Flow

**Agent → Central App (every N minutes):**
1. Agent runs all assigned modules (each outputs JSON)
2. Agent compiles module outputs into a single report JSON
3. Agent POSTs report to `/api/agent/report` with Bearer token
4. `ProcessReport` action sanitizes data and stores `AgentReport`
5. `ProcessAgentReport` job evaluates thresholds and updates server status
6. `RunAnomalyCheck` job compares to recent history and creates `Analysis` if needed

**Central App → Claude API (daily + on anomaly):**
1. `RunDailyDigest` job collects recent reports for each user's servers
2. `DigestCompiler` compiles structured markdown digest with metrics, trends, context
3. `ClaudeAnalyzer` sends to Claude API with system prompt for severity assessment
4. Stores `Analysis` with result text, severity, and included server IDs
5. If severity is warning/critical → `SendNotification` job dispatches email/Slack

**Agent Self-Update (on each run):**
1. Agent checks `/api/agent/version`
2. If newer version → downloads from `/api/agent/download?type=agent`
3. Verifies SHA256 checksum via `/api/agent/checksum?type=agent`
4. If valid → replaces current script and updates version in config
5. If checksum mismatch → logs error, keeps old version
