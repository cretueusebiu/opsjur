<?php

declare(strict_types=1);

namespace App\Actions\Agent;

use App\Enums\ServerStatus;
use App\Models\Server;

final class RegisterAgent
{
    public function __invoke(Server $server, array $data): void
    {
        $server->update([
            'hostname' => $data['hostname'] ?? $server->hostname,
            'ip_address' => $data['ip'] ?? $server->ip_address,
            'agent_version' => $data['agent_version'] ?? $server->agent_version,
            'registered_at' => now(),
            'status' => ServerStatus::Online,
        ]);
    }
}
