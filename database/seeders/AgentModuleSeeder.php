<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AgentModule;
use Illuminate\Database\Seeder;

class AgentModuleSeeder extends Seeder
{
    public function run(): void
    {
        $scripts = [
            'agent' => resource_path('agents/agent.sh'),
            'base' => resource_path('agents/modules/base.sh'),
            'web' => resource_path('agents/modules/web.sh'),
            'db' => resource_path('agents/modules/db.sh'),
            'security' => resource_path('agents/modules/security.sh'),
            'lib_sanitize' => resource_path('agents/lib/sanitize.sh'),
        ];

        foreach ($scripts as $name => $path) {
            if (! file_exists($path)) {
                $this->command->warn("Script not found: {$path}");

                continue;
            }

            $content = str_replace("\r\n", "\n", file_get_contents($path));

            AgentModule::updateOrCreate(
                ['name' => $name],
                [
                    'version' => config('opsjur.agent.version'),
                    'script_content' => $content,
                    'checksum' => hash('sha256', $content),
                ],
            );
        }
    }
}
