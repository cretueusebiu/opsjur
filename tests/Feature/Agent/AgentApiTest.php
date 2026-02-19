<?php

declare(strict_types=1);

namespace Tests\Feature\Agent;

use App\Enums\ServerStatus;
use App\Models\AgentModule;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentApiTest extends TestCase
{
    use RefreshDatabase;

    private string $plaintextKey;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->plaintextKey = bin2hex(random_bytes(32));
        $user = User::factory()->create();
        $this->server = Server::factory()->create([
            'user_id' => $user->id,
            'api_key' => hash('sha256', $this->plaintextKey),
            'status' => ServerStatus::Offline,
            'last_report_at' => null,
        ]);
    }

    // --- Auth tests ---

    public function test_agent_can_authenticate_with_valid_token(): void
    {
        $this->getJson('/api/agent/version', [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertOk();
    }

    public function test_agent_cannot_authenticate_with_invalid_token(): void
    {
        $this->getJson('/api/agent/version', [
            'Authorization' => 'Bearer invalid-token',
        ])->assertUnauthorized();
    }

    public function test_agent_cannot_authenticate_without_token(): void
    {
        $this->getJson('/api/agent/version')
            ->assertUnauthorized();
    }

    // --- Register tests ---

    public function test_agent_can_register(): void
    {
        $this->postJson('/api/agent/register', [
            'hostname' => 'web-1.example.com',
            'ip' => '10.0.0.5',
            'agent_version' => '1.0.0',
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertOk()
            ->assertJson(['status' => 'registered']);
    }

    public function test_agent_register_updates_server(): void
    {
        $this->postJson('/api/agent/register', [
            'hostname' => 'new-hostname.example.com',
            'ip' => '192.168.1.100',
            'agent_version' => '1.2.0',
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ]);

        $this->server->refresh();
        $this->assertEquals('new-hostname.example.com', $this->server->hostname);
        $this->assertEquals('192.168.1.100', $this->server->ip_address);
        $this->assertEquals('1.2.0', $this->server->agent_version);
        $this->assertEquals(ServerStatus::Online, $this->server->status);
        $this->assertNotNull($this->server->registered_at);
    }

    public function test_agent_register_validates_input(): void
    {
        $this->postJson('/api/agent/register', [
            'hostname' => '',
            'ip' => 'not-an-ip',
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertUnprocessable();
    }

    // --- Report tests ---

    public function test_agent_can_submit_report(): void
    {
        $this->postJson('/api/agent/report', [
            'server_id' => (string) $this->server->id,
            'timestamp' => now()->toIso8601String(),
            'modules' => [
                'base' => [
                    'disk_usage_percent' => 45,
                    'memory_usage_percent' => 32.5,
                    'cpu_usage_percent' => 8.2,
                ],
            ],
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertOk()
            ->assertJson(['status' => 'received']);
    }

    public function test_report_is_stored_correctly(): void
    {
        $this->postJson('/api/agent/report', [
            'server_id' => (string) $this->server->id,
            'timestamp' => '2026-02-19T08:00:00Z',
            'modules' => [
                'base' => [
                    'disk_usage_percent' => 67,
                    'cpu_usage_percent' => 12.3,
                ],
            ],
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ]);

        $this->assertDatabaseHas('agent_reports', [
            'server_id' => $this->server->id,
        ]);

        $report = $this->server->reports()->first();
        $this->assertEquals(67, $report->data['base']['disk_usage_percent']);
    }

    public function test_report_updates_server_last_report_at(): void
    {
        $this->assertNull($this->server->fresh()->last_report_at);

        $this->postJson('/api/agent/report', [
            'server_id' => (string) $this->server->id,
            'timestamp' => now()->toIso8601String(),
            'modules' => ['base' => ['disk_usage_percent' => 50]],
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ]);

        $this->assertNotNull($this->server->fresh()->last_report_at);
    }

    public function test_report_validates_input(): void
    {
        $this->postJson('/api/agent/report', [
            'modules' => 'not-an-array',
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertUnprocessable();
    }

    public function test_report_data_is_sanitized(): void
    {
        $this->postJson('/api/agent/report', [
            'server_id' => (string) $this->server->id,
            'timestamp' => now()->toIso8601String(),
            'modules' => [
                'base' => [
                    'error_log' => 'password=my_secret_pass something else',
                    'jwt_log' => 'token eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxMjM0NTY3ODkwIn0.abc123',
                ],
            ],
        ], [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ]);

        $report = $this->server->reports()->first();
        $this->assertStringContainsString('***REDACTED***', $report->data['base']['error_log']);
        $this->assertStringContainsString('***REDACTED***', $report->data['base']['jwt_log']);
        $this->assertStringNotContainsString('my_secret_pass', $report->data['base']['error_log']);
    }

    // --- Version tests ---

    public function test_agent_can_check_version(): void
    {
        $this->getJson('/api/agent/version', [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertOk()
            ->assertJson(['version' => config('opsjur.agent.version')]);
    }

    // --- Download tests ---

    public function test_agent_can_download_module(): void
    {
        AgentModule::factory()->create([
            'name' => 'base',
            'script_content' => '#!/bin/bash\necho "base module"',
        ]);

        $this->getJson('/api/agent/download?type=module&name=base', [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertOk()
            ->assertSee('base module');
    }

    public function test_download_returns_404_for_missing_module(): void
    {
        $this->getJson('/api/agent/download?type=module&name=nonexistent', [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertNotFound();
    }

    public function test_checksum_endpoint_returns_hash(): void
    {
        $content = '#!/bin/bash\necho "test"';
        AgentModule::factory()->create([
            'name' => 'base',
            'script_content' => $content,
            'checksum' => hash('sha256', $content),
        ]);

        $this->getJson('/api/agent/checksum?type=module&name=base', [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertOk()
            ->assertJson(['checksum' => hash('sha256', $content)]);
    }

    // --- Bootstrap test ---

    public function test_agent_can_get_bootstrap_script(): void
    {
        $this->getJson('/api/agent/bootstrap', [
            'Authorization' => "Bearer {$this->plaintextKey}",
        ])->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');
    }
}
