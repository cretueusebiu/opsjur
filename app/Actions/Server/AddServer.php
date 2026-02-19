<?php

declare(strict_types=1);

namespace App\Actions\Server;

use App\Enums\ServerStatus;
use App\Models\Server;
use App\Models\User;

final class AddServer
{
    /**
     * @return array{server: Server, plaintext_key: string}
     */
    public function __invoke(User $user, array $data): array
    {
        $plaintextKey = bin2hex(random_bytes(32));

        $server = $user->servers()->create([
            'name' => $data['name'],
            'hostname' => $data['hostname'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
            'type' => $data['type'],
            'api_key' => hash('sha256', $plaintextKey),
            'modules' => $this->defaultModules($data['type']),
            'report_frequency' => $data['report_frequency'] ?? 5,
            'status' => ServerStatus::Offline,
        ]);

        return [
            'server' => $server,
            'plaintext_key' => $plaintextKey,
        ];
    }

    private function defaultModules(string $type): array
    {
        $modules = ['base', 'security'];

        if (in_array($type, ['web', 'db', 'worker'], true)) {
            array_splice($modules, 1, 0, [$type]);
        }

        return $modules;
    }
}
