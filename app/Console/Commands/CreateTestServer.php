<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Server\AddServer;
use App\Enums\ServerType;
use App\Models\User;
use Illuminate\Console\Command;

class CreateTestServer extends Command
{
    protected $signature = 'opsjur:create-test-server
        {--name=test-agent-1 : Server name}
        {--type=web : Server type (web, db, worker, custom)}
        {--email=test@example.com : User email to attach server to}';

    protected $description = 'Create a test server and output the plaintext API key for agent bootstrap';

    public function handle(AddServer $addServer): int
    {
        $user = User::where('email', $this->option('email'))->first();

        if (! $user) {
            $this->error("User with email '{$this->option('email')}' not found.");
            $this->info('Run `php artisan migrate:fresh --seed` first to create the test user.');

            return self::FAILURE;
        }

        $name = $this->option('name');
        $type = $this->option('type');

        if (! in_array($type, array_column(ServerType::cases(), 'value'), true)) {
            $this->error("Invalid server type: {$type}. Valid types: web, db, worker, custom");

            return self::FAILURE;
        }

        $result = $addServer($user, [
            'name' => $name,
            'type' => $type,
        ]);

        $server = $result['server'];
        $apiKey = $result['plaintext_key'];

        $this->newLine();
        $this->info("Server '{$name}' created successfully.");
        $this->newLine();
        $this->line("  Server ID:  {$server->id}");
        $this->line("  Type:       {$type}");
        $this->line("  API Key:    <fg=green>{$apiKey}</>");
        $appUrl = config('app.url');
        $compose = 'docker compose -f docker-compose.test-server.yml';

        $this->newLine();
        $this->line('Bootstrap the agent on your test server:');
        $this->newLine();
        $this->line("  {$compose} exec test-server bash -c \\");
        $this->line("    \"curl -ksf -H 'Authorization: Bearer {$apiKey}' {$appUrl}/api/agent/bootstrap | API_KEY={$apiKey} CURL_INSECURE=1 bash\"");
        $this->newLine();
        $this->line('Then trigger a manual report:');
        $this->newLine();
        $this->line("  {$compose} exec test-server bash /opt/opsjur/agent.sh");
        $this->newLine();

        return self::SUCCESS;
    }
}
