<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\AgentReport;
use App\Models\Server;
use App\Models\User;
use App\Services\DigestCompiler;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DigestCompilerTest extends TestCase
{
    use RefreshDatabase;

    private DigestCompiler $compiler;

    protected function setUp(): void
    {
        parent::setUp();
        $this->compiler = new DigestCompiler;
    }

    public function test_compile_returns_empty_for_user_without_servers(): void
    {
        $user = User::factory()->create();

        $this->assertEmpty($this->compiler->compile($user, now()->subDay()));
    }

    public function test_compile_includes_server_info(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->web()->create([
            'user_id' => $user->id,
            'name' => 'my-web-server',
            'hostname' => 'web.example.com',
        ]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHour(),
            'data' => [
                'base' => [
                    'disk_usage_percent' => 45,
                    'memory_usage_percent' => 60,
                    'cpu_usage_percent' => 12,
                ],
            ],
        ]);

        $digest = $this->compiler->compile($user, now()->subDay());

        $this->assertStringContainsString('my-web-server', $digest);
        $this->assertStringContainsString('web.example.com', $digest);
        $this->assertStringContainsString('45%', $digest);
        $this->assertStringContainsString('60%', $digest);
    }

    public function test_compile_includes_security_data(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHour(),
            'data' => [
                'base' => ['disk_usage_percent' => 50],
                'security' => [
                    'failed_ssh_attempts_24h' => 150,
                    'pending_updates' => 5,
                ],
            ],
        ]);

        $digest = $this->compiler->compile($user, now()->subDay());

        $this->assertStringContainsString('150', $digest);
        $this->assertStringContainsString('5', $digest);
        $this->assertStringContainsString('Security', $digest);
    }

    public function test_compile_includes_trends_with_multiple_reports(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHours(12),
            'data' => ['base' => ['disk_usage_percent' => 40]],
        ]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHour(),
            'data' => ['base' => ['disk_usage_percent' => 55]],
        ]);

        $digest = $this->compiler->compile($user, now()->subDay());

        $this->assertStringContainsString('Trends', $digest);
        $this->assertStringContainsString('+15', $digest);
    }
}
