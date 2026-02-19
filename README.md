# OpsJur

Server monitoring + AI analysis platform. Lightweight agents collect server data and report to a central app that uses Claude to give you plain-English health reports, security alerts, and actionable recommendations.

## How It Works

```
┌─────────────────────────────────────────────────────┐
│                   CENTRAL APP                        │
│              (Laravel + Vue 3 + Inertia)             │
│                                                      │
│  ┌────────────┐  ┌────────────┐  ┌───────────────┐  │
│  │ Collector   │  │ Analyzer   │  │  Dashboard    │  │
│  │ (receives   │→ │ (Claude    │→ │  (reports +   │  │
│  │  reports)   │  │  API)      │  │   alerts)     │  │
│  └────────────┘  └────────────┘  └───────────────┘  │
│        ↑                              │              │
│        │                        Slack / Email        │
└────────┼──────────────────────────────────────────── ┘
         │ HTTPS + API Key
         │
    ┌────┴──────────────────────────────┐
    │          SERVER AGENTS             │
    │       (bash, self-updating)        │
    │                                    │
┌───┴────┐   ┌──────────┐   ┌──────────┐
│ API     │   │ Worker   │   │ DB       │
│ Server  │   │ Server   │   │ Server   │
│         │   │          │   │          │
│ modules:│   │ modules: │   │ modules: │
│ - base  │   │ - base   │   │ - base   │
│ - web   │   │ - worker │   │ - db     │
│ - security│ │ - docker │   │ - security│
└─────────┘  └──────────┘   └──────────┘
```

## Tech Stack

| Layer | Technology |
|-------|-----------|
| Backend | Laravel |
| Frontend | Vue 3 + Inertia.js + TypeScript |
| UI Components | shadcn-vue |
| Database | MySQL + Redis |
| Agents | Bash (modular, self-updating) |
| AI Analysis | Claude API (Anthropic) |
| Notifications | Slack + Email |
| PHP Linting | Laravel Pint |
| Frontend Linting | ESLint (@antfu/eslint-config) |

## Key Concepts

- **Agents** — Lightweight bash scripts that run on cron on each monitored server. They collect metrics, tail logs, run security checks, and POST a JSON report to the central app.
- **Modules** — Each agent is composed of modules (base, web, db, worker, security, docker). Servers get the modules relevant to their type. New capabilities are added by writing new modules.
- **Self-updating** — Agents check for new versions on each run. Downloads are verified with SHA256 checksums and GPG signatures before applying.
- **One-way data flow** — Agents push data to the central app. The central app never sends commands to agents. This eliminates remote code execution risks.
- **LLM Analysis** — The central app compiles reports into a digest and sends it to Claude API with infrastructure context. Claude returns plain-English analysis with severity ratings.
- **Alerting** — Daily summary digest + immediate alerts when anomalies are detected. Configurable per server.

## Getting Started

### With Docker (recommended)

```bash
git clone <repo-url> opsjur
cd opsjur
cp .env.example .env         # configure DB, Redis, Claude API key, Slack webhook
docker compose up -d
docker compose exec app php artisan migrate
```

### Local Development

```bash
git clone <repo-url> opsjur
cd opsjur
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan migrate

# Run (3 terminals)
php artisan serve             # app
npm run dev                   # frontend hot reload
php artisan queue:work        # queue worker
```

## Adding a Server

1. Log into the dashboard
2. Click "Add Server" and select the server type
3. Copy the one-liner bootstrap command
4. Run it on your server — the agent installs and starts reporting

```bash
# Example bootstrap (generated per-server)
curl -sH "Authorization: Bearer <token>" https://your-opsjur.com/agent/bootstrap | bash
```

## Documentation

- [Features & Roadmap](docs/FEATURES.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Agent System](docs/AGENTS.md)
