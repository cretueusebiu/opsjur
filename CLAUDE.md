# Opsjur — AI-Assisted Development Context

## Project Overview
Opsjur is a server monitoring + LLM analysis platform. Lightweight bash agents run on each server, collect metrics/logs/security data, and report to a central Laravel app. The app feeds digests to Claude API for plain-English analysis and alerts.

## Tech Stack
- **Backend:** Laravel 12 (PHP 8.4)
- **Frontend:** Vue 3 + Inertia.js + TypeScript + Vite
- **UI Components:** shadcn-vue (reka-ui v2)
- **Styling:** Tailwind CSS 4
- **Database:** MySQL 8.0 (primary), Redis 7 (cache + queues + sessions)
- **Agents:** Bash scripts (modular, self-updating)
- **LLM:** Claude API (Anthropic)
- **Notifications:** Slack webhooks + Email
- **Icons:** lucide-vue-next
- **Toasts:** vue-sonner

## Code Quality
- **PHP:** Laravel Pint — PSR-12 formatting, run before every commit
- **Frontend:** ESLint with `@antfu/eslint-config` (TypeScript + Vue rules)
- All frontend code must be TypeScript — no `.js` files in `resources/js/`
- All PHP files must have `declare(strict_types=1)`

## Architecture

### Backend Pattern: Actions + Services
- **Actions** (`app/Actions/`) — one class per operation, single `__invoke` method, single source of truth
- **Services** (`app/Services/`) — only for shared logic used by multiple actions
- **Controllers** — thin, delegate to Actions, return Inertia responses or JSON

| Situation | Use |
|-----------|-----|
| A discrete operation (add, update, delete, process) | **Action** |
| Shared calculations used by multiple actions | **Service** |
| LLM orchestration, digest compilation | **Service** |
| One-off query or data retrieval for a page | **Controller** directly |

### System Components
- **Central app** — Laravel app that receives agent reports, runs LLM analysis, serves dashboard
- **Agents** — Bash scripts deployed on monitored servers, push data to central app via HTTPS
- **One-way data flow** — Agents push reports only, never accept commands from central app

## Project Structure
```
opsjur/
├── app/
│   ├── Actions/
│   │   ├── Server/          # AddServer, RemoveServer, RevokeApiKey, RegenerateBootstrap
│   │   ├── Agent/           # ProcessReport, RegisterAgent
│   │   └── Analysis/        # RunDigest
│   ├── Enums/               # ServerStatus, ServerType, AlertSeverity, AlertChannel, AnalysisType
│   ├── Models/              # User, Server, AgentReport, Analysis, AgentModule
│   ├── Http/
│   │   ├── Controllers/     # ServerController, AgentController, AnalysisController, DashboardController, NotificationSettingsController
│   │   ├── Requests/        # Form Request validation (Server/, Agent/)
│   │   └── Middleware/       # AuthenticateAgent (Bearer token → server lookup)
│   ├── Services/            # DigestCompiler, ClaudeAnalyzer, ReportSanitizer, ThresholdEvaluator
│   ├── Jobs/                # ProcessAgentReport, RunAnomalyCheck, RunDailyDigest, SendNotification
│   ├── Policies/            # ServerPolicy, AnalysisPolicy
│   ├── Notifications/       # HighSeverityAlert (email + Slack)
│   └── Console/Commands/    # CreateTestServer
├── config/
│   └── opsjur.php           # Thresholds, retention, digest schedule, Claude API config
├── resources/
│   ├── js/
│   │   ├── Pages/           # Dashboard, Servers/{Index,Create,Show}, Analyses/{Index,Show}, Settings/Notifications
│   │   ├── Components/
│   │   │   ├── ui/          # shadcn components (don't edit)
│   │   │   ├── Server/      # ServerCard, ServerMetrics, ServerStatusBadge, ServerTypeBadge, ApiKeyDisplay, BootstrapCommand
│   │   │   ├── Dashboard/   # HealthOverview, LatestAnalysis
│   │   │   └── Analysis/    # AnalysisCard, AnalysisResult
│   │   ├── Composables/     # useServer (statusColor, statusVariant, typeLabel, timeAgo)
│   │   ├── Layouts/         # AuthenticatedLayout, GuestLayout
│   │   └── types/           # TypeScript interfaces
│   └── agents/              # Agent bash scripts (agent.sh, lib/sanitize.sh, modules/{base,web,db,security}.sh)
├── routes/
│   ├── web.php              # Inertia dashboard + server + analysis + settings routes
│   ├── api.php              # Agent API endpoints (register, report, version, download, checksum, bootstrap)
│   └── auth.php             # Authentication routes (Breeze)
├── database/
│   ├── migrations/          # 5 migrations (users, servers, agent_reports, analyses, agent_modules)
│   ├── factories/           # Server, AgentReport, Analysis, AgentModule factories
│   └── seeders/             # AgentModuleSeeder (seeds scripts from resources/agents/)
├── docker/
│   └── test-server/         # Dockerfile, entrypoint.sh, fake-systemctl.sh
├── scripts/
│   └── test-agent.sh        # Helper: setup, bootstrap, run, logs, shell, stop
├── tests/
│   ├── Feature/             # Agent/, Server/, Analysis/, Integration/, Jobs/, Notifications/, Settings/
│   └── Unit/                # Services/ (DigestCompiler, ThresholdEvaluator)
├── docker-compose.test-server.yml  # Standalone test server container
├── eslint.config.js
├── tsconfig.json
├── phpunit.xml
└── docs/                    # AGENTS.md, ARCHITECTURE.md, FEATURES.md
```

## Naming Conventions

| Type | Convention | Example |
|------|------------|---------|
| Models | Singular PascalCase | `Server`, `AgentReport` |
| Tables | Plural snake_case | `servers`, `agent_reports` |
| Controllers | Singular + Controller | `ServerController` |
| Form Requests | Action + Model + Request | `StoreServerRequest` |
| Actions | Verb + Noun | `AddServer`, `ProcessReport` |
| Services | Domain + purpose | `DigestCompiler`, `ThresholdEvaluator` |
| Composables | use + Purpose | `useServer` |
| Components | PascalCase | `ServerCard`, `AlertBadge` |
| Enums | Singular PascalCase | `ServerStatus`, `AlertSeverity` |

## Key Conventions
- Agent API endpoints are token-authenticated (per-server Bearer tokens)
- User-facing routes use Inertia.js (no separate SPA)
- All agent scripts live in `resources/agents/` and are served via the app
- Queue jobs for anything async (LLM calls, notifications)
- Actions pattern for business logic, keep controllers thin
- Policies for all model authorization

## Coding Style

### PHP/Laravel
- `declare(strict_types=1)` on all PHP files
- PSR-12 coding standard
- Type hints on all method parameters and returns
- Use constructor property promotion
- Mark action/service classes as `final`
- Prefer query scopes over raw queries
- Use Form Requests for validation
- Always import classes/facades with `use` statements — never use `\` prefixed global references

```php
<?php

declare(strict_types=1);

namespace App\Actions\Server;

use App\Models\Server;
use App\Models\User;

final class AddServer
{
    public function __invoke(User $user, array $data): Server
    {
        return $user->servers()->create([
            'name' => $data['name'],
            'hostname' => $data['hostname'],
            'type' => $data['type'],
            'api_key' => bin2hex(random_bytes(32)),
        ]);
    }
}
```

### Enums
- Use **string columns** in database, map to **PHP backed enums** in models via casts
- DB enum only for truly fixed values (units)
- Place in `app/Enums/`

```php
enum ServerStatus: string
{
    case Online = 'online';
    case Warning = 'warning';
    case Critical = 'critical';
    case Offline = 'offline';
}

// Model cast
protected $casts = [
    'status' => ServerStatus::class,
];
```

### Frontend (Vue 3)
- Composition API with `<script setup lang="ts">` syntax
- Use composables for reusable logic (`resources/js/Composables/`)
- Components in `resources/js/Components/` organized by domain
- Pages in `resources/js/Pages/` mirroring routes
- Use TypeScript everywhere — no `.js` files
- Prefer `const` over `let`
- Use async/await over .then()
- Component names: PascalCase
- Props/emits: camelCase
- CSS classes: Tailwind utilities, avoid custom CSS
- Mobile-first: design for mobile viewport first, add responsive variants

### Toast Notifications (vue-sonner)
```ts
import { toast } from 'vue-sonner'

toast.success('Server added')
toast.error('Failed to connect')
toast.info('Agent is reporting')
```

**When to use:** after successful inline mutations, on errors without a form field, informational messages.
**When NOT to use:** form validation errors (use `form.errors`), after actions that navigate (page change is confirmation).

### Forms (FormGroup + FormInput)
```vue
<FormGroup :form="form" field="name" label="Server Name">
  <FormInput v-model="form.name" field="name" required />
</FormGroup>
```

### Database
- Use migrations for all schema changes
- Use seeders for default data
- Soft deletes for user-generated content
- Timestamps on all tables
- String columns + PHP enums for categorical values

## Testing Strategy

**Always write tests when adding new features or changing backend behavior.** Tests are not optional.

### What to test
- **New routes/endpoints:** feature test that the page loads, form submits, redirects correctly
- **New Actions:** feature test through the HTTP layer, unit test if the action has complex logic
- **Authorization/policies:** test that users can't access other users' data
- **Validation:** test that invalid input is rejected
- **Edge cases & guards:** test domain rules (e.g. "can't add a server without a valid type")

### What NOT to test
- Pure UI/styling changes (Tailwind class changes, layout tweaks)
- shadcn component wrappers
- Simple Inertia page renders with no logic

### Conventions
- Feature tests in `tests/Feature/`, organized by domain (`Server/`, `Agent/`, `Analysis/`)
- Unit tests in `tests/Unit/` for services and complex logic
- Use `RefreshDatabase` trait in all database tests
- Use factories (`User::factory()`, `Server::factory()`, etc.)
- Test method names: `test_descriptive_snake_case` (e.g. `test_user_can_add_server`)
- One assertion focus per test — test one behavior, not everything at once
- Run tests with `php artisan test` or target a file: `php artisan test tests/Feature/Server/ServerTest.php`

## Security

### Application
- Validate all user input
- Authorize all data access (policies)
- Sanitize AI outputs before rendering
- Rate limit AI/analysis endpoints
- Never expose API keys to frontend

### Secret Filtering (Critical)
- **Two-layer redaction**: agent-side (before sending) + server-side (before storing + before LLM)
- Filter passwords, tokens, API keys, JWTs, AWS keys, GitHub tokens from all log data
- Modules must only collect aggregated metrics and error messages — never raw `.env`, config files, or data dumps
- Custom redaction patterns configurable per server
- See [docs/AGENTS.md](docs/AGENTS.md) for full implementation details

### Agent Infrastructure
- Agent downloads verified with SHA256 checksums (GPG signatures planned for Phase 2)
- Agents run as dedicated low-privilege `opsjur` user on target servers
- Per-server API keys generated at creation, hashed with SHA256 in DB, revocable from dashboard
- HTTPS only for all agent-to-server communication (supports `CURL_INSECURE` for self-signed certs in dev)
- Agents are report-only — they never execute remote commands
- Rate limited: 1 report per minute per server

## Local Development

The app runs locally via **Laravel Valet** at `https://opsjur.test`. No Docker is needed for the app itself.

### Test Server (Docker)

A standalone Docker container simulates a Linux server for testing the agent system end-to-end:

```bash
# Start test server container
docker compose -f docker-compose.test-server.yml up -d --build

# Create a test server and get an API key
php artisan opsjur:create-test-server

# Bootstrap the agent inside the container (copy command from artisan output)
docker compose -f docker-compose.test-server.yml exec test-server bash -c \
    "curl -ksf -H 'Authorization: Bearer <KEY>' https://opsjur.test/api/agent/bootstrap \
    | API_KEY=<KEY> CURL_INSECURE=1 bash"

# Run agent manually
docker compose -f docker-compose.test-server.yml exec test-server bash /opt/opsjur/agent.sh

# Or use the helper script for the full flow:
./scripts/test-agent.sh setup
```

The container uses `extra_hosts: opsjur.test:host-gateway` to reach Valet on the host machine.

### Agent Module Development

Agent scripts live in `resources/agents/` and are seeded into the `agent_modules` DB table:
1. Edit scripts in `resources/agents/`
2. Run `php artisan migrate:fresh --seed` to update the DB
3. Re-bootstrap the test container to pick up changes (or run agent — it auto-updates via checksum)

**Important:** The `AgentModuleSeeder` normalizes CRLF→LF line endings for Windows compatibility.

## Config Files

### eslint.config.js
```js
import antfu from '@antfu/eslint-config'

export default antfu({
  vue: true,
  typescript: true,
  ignores: [
    'resources/js/Components/ui/**',
    'resources/js/lib/**',
  ],
})
```

### phpunit.xml (test with SQLite in-memory)
```xml
<php>
    <env name="APP_ENV" value="testing"/>
    <env name="DB_CONNECTION" value="sqlite"/>
    <env name="DB_DATABASE" value=":memory:"/>
    <env name="CACHE_STORE" value="array"/>
    <env name="SESSION_DRIVER" value="array"/>
    <env name="QUEUE_CONNECTION" value="sync"/>
</php>
```

## Commit Workflow

**Standard commit:**
```bash
npm run build          # verify frontend builds
# if it builds, commit
```

**Full check (before PR / major changes):**
```bash
./vendor/bin/pint      # fix PHP code style
npx eslint . --fix     # fix JS/Vue lint errors
php artisan test       # run PHP tests
npm run build          # verify frontend builds
```

If any step fails, fix before committing. No `--no-verify`.

## Commands (Local — Valet)
- `npm run dev` — Vite dev server for frontend HMR
- `php artisan queue:work` — Process queued jobs
- `php artisan migrate` — Run database migrations
- `php artisan migrate:fresh --seed` — Reset DB and seed (includes agent modules)
- `php artisan test` — Run all 108 tests
- `./vendor/bin/pint` — Format PHP code
- `npx eslint .` — Lint frontend code
- `npx eslint . --fix` — Auto-fix frontend lint issues

## Commands (Test Server)
- `docker compose -f docker-compose.test-server.yml up -d --build` — Start test server
- `docker compose -f docker-compose.test-server.yml down` — Stop test server
- `php artisan opsjur:create-test-server` — Create test server + get API key
- `./scripts/test-agent.sh setup` — Full automated flow (build + create + bootstrap + run)
- `./scripts/test-agent.sh run` — Trigger manual agent report
- `./scripts/test-agent.sh logs` — Tail agent log
- `./scripts/test-agent.sh shell` — Open shell in container
