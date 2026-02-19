<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AgentReport;
use App\Models\Analysis;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $webServer = Server::factory()->web()->create([
            'user_id' => $user->id,
            'name' => 'api-1',
            'hostname' => 'api-1.opsjur.com',
            'ip_address' => '10.0.1.10',
        ]);

        $dbServer = Server::factory()->db()->create([
            'user_id' => $user->id,
            'name' => 'db-1',
            'hostname' => 'db-1.opsjur.com',
            'ip_address' => '10.0.1.20',
        ]);

        $workerServer = Server::factory()->worker()->create([
            'user_id' => $user->id,
            'name' => 'worker-1',
            'hostname' => 'worker-1.opsjur.com',
            'ip_address' => '10.0.1.30',
        ]);

        foreach ([$webServer, $dbServer, $workerServer] as $server) {
            AgentReport::factory()->count(5)->create([
                'server_id' => $server->id,
                'reported_at' => fn () => now()->subMinutes(rand(5, 1440)),
            ]);
        }

        Analysis::factory()->create([
            'user_id' => $user->id,
            'servers' => [$webServer->id, $dbServer->id, $workerServer->id],
        ]);

        $this->call(AgentModuleSeeder::class);
    }
}
