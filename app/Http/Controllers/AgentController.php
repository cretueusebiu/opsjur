<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Agent\ProcessReport;
use App\Actions\Agent\RegisterAgent;
use App\Http\Requests\Agent\AgentRegisterRequest;
use App\Http\Requests\Agent\AgentReportRequest;
use App\Models\AgentModule;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AgentController extends Controller
{
    public function register(AgentRegisterRequest $request, RegisterAgent $action): JsonResponse
    {
        /** @var Server $server */
        $server = $request->attributes->get('server');

        $action($server, $request->validated());

        return response()->json(['status' => 'registered']);
    }

    public function report(AgentReportRequest $request, ProcessReport $action): JsonResponse
    {
        /** @var Server $server */
        $server = $request->attributes->get('server');

        $action($server, $request->validated());

        return response()->json(['status' => 'received']);
    }

    public function version(Request $request): JsonResponse
    {
        return response()->json([
            'version' => config('opsjur.agent.version'),
        ]);
    }

    public function download(Request $request): Response
    {
        $type = $request->query('type', 'agent');
        $name = $request->query('name', 'agent');

        if ($type === 'agent') {
            $module = AgentModule::where('name', 'agent')->first();
            $content = $module?->script_content ?? '#!/bin/bash\necho "Agent not configured"';
        } elseif ($type === 'module') {
            $module = AgentModule::where('name', $name)->first();

            if (! $module) {
                return response('Module not found', 404);
            }

            $content = $module->script_content;
        } elseif ($type === 'lib') {
            $module = AgentModule::where('name', "lib_{$name}")->first();
            $content = $module?->script_content ?? '';
        } else {
            return response('Invalid type', 400);
        }

        return response($content, 200, [
            'Content-Type' => 'text/plain',
        ]);
    }

    public function checksum(Request $request): JsonResponse
    {
        $type = $request->query('type', 'agent');
        $name = $request->query('name', 'agent');

        $moduleName = $type === 'lib' ? "lib_{$name}" : ($type === 'module' ? $name : 'agent');
        $module = AgentModule::where('name', $moduleName)->first();

        return response()->json([
            'checksum' => $module?->checksum ?? '',
        ]);
    }

    public function bootstrap(Request $request): Response
    {
        /** @var Server $server */
        $server = $request->attributes->get('server');

        $centralUrl = config('app.url');
        $agentVersion = config('opsjur.agent.version');
        $modules = implode(' ', $server->modules ?? ['base', 'security']);
        $frequency = $server->report_frequency ?? config('opsjur.agent.default_report_frequency');

        $script = <<<BASH
#!/bin/bash
set -euo pipefail

# OpsJur Agent Bootstrap
# Run as root: curl -sf -H "Authorization: Bearer <API_KEY>" {$centralUrl}/api/agent/bootstrap | API_KEY=<key> bash

if [ -z "\${API_KEY:-}" ]; then
    echo "ERROR: API_KEY environment variable is required."
    echo "Usage: curl ... | API_KEY=your-key-here bash"
    exit 1
fi

CENTRAL_URL="{$centralUrl}"
SERVER_ID="{$server->id}"
API_KEY="\${API_KEY}"
MODULES="{$modules}"
AGENT_VERSION="{$agentVersion}"
AUTH_HEADER="Authorization: Bearer \${API_KEY}"

# Skip TLS verification for self-signed certs (e.g. Valet local dev)
CURL_INSECURE="\${CURL_INSECURE:-}"
CURL_K=""
if [ -n "\$CURL_INSECURE" ]; then
    CURL_K="-k"
fi

echo "==> Installing OpsJur Agent..."

# Create directories
mkdir -p /opt/opsjur/modules /opt/opsjur/lib

# Write config
cat > /opt/opsjur/agent.conf <<CONF
AGENT_VERSION="\${AGENT_VERSION}"
SERVER_ID="\${SERVER_ID}"
API_KEY="\${API_KEY}"
CENTRAL_URL="\${CENTRAL_URL}"
MODULES="\${MODULES}"
CURL_INSECURE="\${CURL_INSECURE}"
CONF
chmod 600 /opt/opsjur/agent.conf

# Download agent
echo "==> Downloading agent..."
curl \$CURL_K -sf -H "\${AUTH_HEADER}" "\${CENTRAL_URL}/api/agent/download?type=agent" -o /opt/opsjur/agent.sh
chmod +x /opt/opsjur/agent.sh

# Download sanitize library
echo "==> Downloading libraries..."
curl \$CURL_K -sf -H "\${AUTH_HEADER}" "\${CENTRAL_URL}/api/agent/download?type=lib&name=sanitize" -o /opt/opsjur/lib/sanitize.sh
chmod +x /opt/opsjur/lib/sanitize.sh

# Download modules
for module in \${MODULES}; do
    echo "==> Downloading module: \${module}"
    curl \$CURL_K -sf -H "\${AUTH_HEADER}" "\${CENTRAL_URL}/api/agent/download?type=module&name=\${module}" -o "/opt/opsjur/modules/\${module}.sh"
    chmod +x "/opt/opsjur/modules/\${module}.sh"
done

# Create system user (if doesn't exist)
if ! id -u opsjur &>/dev/null; then
    useradd -r -s /usr/sbin/nologin -d /opt/opsjur opsjur
fi
chown -R opsjur:opsjur /opt/opsjur

# Setup cron (every {$frequency} minutes)
CRON_ENTRY="*/{$frequency} * * * * /opt/opsjur/agent.sh >> /var/log/opsjur-agent.log 2>&1"
( (crontab -u opsjur -l 2>/dev/null || true) | grep -v "opsjur/agent.sh" || true; echo "\${CRON_ENTRY}") | crontab -u opsjur -

# Create log file
touch /var/log/opsjur-agent.log
chown opsjur:opsjur /var/log/opsjur-agent.log

# Register with central server
echo "==> Registering agent..."
HOSTNAME_VAL=\$(hostname -f 2>/dev/null || hostname)
IP_VAL=\$(hostname -I 2>/dev/null | awk '{print \$1}' || echo "0.0.0.0")

curl \$CURL_K -sf -X POST \\
    -H "\${AUTH_HEADER}" \\
    -H "Content-Type: application/json" \\
    -d "{\"hostname\": \"\${HOSTNAME_VAL}\", \"ip\": \"\${IP_VAL}\", \"agent_version\": \"\${AGENT_VERSION}\"}" \\
    "\${CENTRAL_URL}/api/agent/register"

echo ""
echo "==> OpsJur Agent installed successfully!"
echo "    Config: /opt/opsjur/agent.conf"
echo "    Logs:   /var/log/opsjur-agent.log"
echo "    Cron:   every {$frequency} minutes"
BASH;

        return response($script, 200, [
            'Content-Type' => 'text/plain',
        ]);
    }
}
