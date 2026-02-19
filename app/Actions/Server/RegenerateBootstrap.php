<?php

declare(strict_types=1);

namespace App\Actions\Server;

use App\Models\Server;

final class RegenerateBootstrap
{
    public function __invoke(Server $server, string $apiKey): string
    {
        $centralUrl = config('app.url');
        $modules = implode(' ', $server->modules ?? ['base', 'security']);

        return <<<BASH
#!/bin/bash
set -euo pipefail

# --- OpsJur Agent Bootstrap ---
# Server: {$server->name}
# Generated: $(date -u +%Y-%m-%dT%H:%M:%SZ)

CENTRAL_URL="{$centralUrl}"
API_KEY="{$apiKey}"
SERVER_ID="{$server->id}"

# --- Install ---
mkdir -p /opt/opsjur/modules /opt/opsjur/lib

# Create config
cat > /opt/opsjur/agent.conf <<CONF
AGENT_VERSION="1.0.0"
SERVER_ID="\$SERVER_ID"
API_KEY="\$API_KEY"
CENTRAL_URL="\$CENTRAL_URL"
MODULES="{$modules}"
CONF

# Download agent and modules
curl -sf -H "Authorization: Bearer \$API_KEY" \\
    "\$CENTRAL_URL/api/agent/download" -o /opt/opsjur/agent.sh
chmod +x /opt/opsjur/agent.sh

curl -sf -H "Authorization: Bearer \$API_KEY" \\
    "\$CENTRAL_URL/api/agent/download?type=lib&name=sanitize" -o /opt/opsjur/lib/sanitize.sh

for module in {$modules}; do
    curl -sf -H "Authorization: Bearer \$API_KEY" \\
        "\$CENTRAL_URL/api/agent/download?type=module&name=\$module" \\
        -o "/opt/opsjur/modules/\${module}.sh"
    chmod +x "/opt/opsjur/modules/\${module}.sh"
done

# Create dedicated user
useradd -r -s /bin/false opsjur 2>/dev/null || true

# Setup cron
echo "*/{$server->report_frequency} * * * * opsjur /opt/opsjur/agent.sh > /dev/null 2>&1" \\
    > /etc/cron.d/opsjur

# Register with central app
curl -sf -X POST \\
    -H "Authorization: Bearer \$API_KEY" \\
    -H "Content-Type: application/json" \\
    -d '{"hostname":"'\$(hostname)'","ip":"'\$(hostname -I | awk '{print \$1}')'"}' \\
    "\$CENTRAL_URL/api/agent/register"

echo "OpsJur agent installed. Reporting every {$server->report_frequency} minutes."
BASH;
    }
}
