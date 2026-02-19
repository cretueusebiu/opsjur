<?php

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Enums\ServerStatus;
use App\Enums\ServerType;
use App\Jobs\ProcessAgentReport;
use App\Jobs\RunAnomalyCheck;
use App\Models\AgentReport;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class FullFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    private string $apiKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->user = User::factory()->create();

        // Step 1: Create a server via the web UI
        $this->actingAs($this->user)
            ->post(route('servers.store'), [
                'name' => 'integration-test-server',
                'hostname' => 'integration.example.com',
                'ip_address' => '10.0.1.50',
                'type' => ServerType::Web->value,
            ])
            ->assertRedirect();

        $this->server = $this->user->servers()->where('name', 'integration-test-server')->firstOrFail();
        $this->assertNotNull($this->server->api_key);
        $this->assertEquals(ServerStatus::Offline, $this->server->status);

        // Extract plaintext key from session flash
        $this->apiKey = session('_flash.new.api_key')
            ?? session('api_key')
            ?? $this->extractApiKey();
    }

    /**
     * Fallback: generate a new key that matches the stored hash.
     */
    private function extractApiKey(): string
    {
        // Since we can't easily extract the flashed key after redirect,
        // set a known key on the server for testing
        $key = bin2hex(random_bytes(32));
        $this->server->update(['api_key' => hash('sha256', $key)]);

        return $key;
    }

    public function test_full_flow_create_server_register_agent_submit_report(): void
    {
        Queue::fake();

        // Step 2: Register the agent
        $this->postJson('/api/agent/register', [
            'hostname' => 'integration.example.com',
            'ip' => '10.0.1.50',
            'agent_version' => '1.0.0',
        ], [
            'Authorization' => "Bearer {$this->apiKey}",
        ])->assertOk()
            ->assertJson(['status' => 'registered']);

        $this->server->refresh();
        $this->assertEquals(ServerStatus::Online, $this->server->status);
        $this->assertNotNull($this->server->registered_at);
        $this->assertEquals('1.0.0', $this->server->agent_version);

        // Step 3: Submit a healthy report
        $this->postJson('/api/agent/report', [
            'server_id' => (string) $this->server->id,
            'timestamp' => now()->toIso8601String(),
            'modules' => [
                'base' => [
                    'disk_usage_percent' => 45,
                    'memory_usage_percent' => 60,
                    'cpu_usage_percent' => 30,
                    'load_average' => '1.5 1.2 0.8',
                    'failed_services' => 0,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 5,
                    'open_ports' => [22, 80, 443],
                    'pending_updates' => 3,
                ],
                'web' => [
                    'webserver' => 'nginx',
                    'webserver_status' => 'running',
                    'ssl_cert_days_remaining' => 45,
                ],
            ],
        ], [
            'Authorization' => "Bearer {$this->apiKey}",
        ])->assertOk()
            ->assertJson(['status' => 'received']);

        // Verify report was stored
        $this->assertDatabaseCount('agent_reports', 1);
        $report = AgentReport::first();
        $this->assertEquals($this->server->id, $report->server_id);

        // Verify jobs were dispatched
        Queue::assertPushed(ProcessAgentReport::class, function ($job) use ($report) {
            return $job->report->id === $report->id;
        });

        // Verify server last_report_at was updated
        $this->server->refresh();
        $this->assertNotNull($this->server->last_report_at);
    }

    public function test_report_processing_updates_server_status_to_warning(): void
    {
        // Register agent first
        $this->postJson('/api/agent/register', [
            'hostname' => 'integration.example.com',
            'ip' => '10.0.1.50',
            'agent_version' => '1.0.0',
        ], [
            'Authorization' => "Bearer {$this->apiKey}",
        ])->assertOk();

        // Submit a report with warning-level metrics (synchronous processing)
        $this->postJson('/api/agent/report', [
            'server_id' => (string) $this->server->id,
            'timestamp' => now()->toIso8601String(),
            'modules' => [
                'base' => [
                    'disk_usage_percent' => 85,
                    'memory_usage_percent' => 70,
                    'cpu_usage_percent' => 50,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 10,
                ],
            ],
        ], [
            'Authorization' => "Bearer {$this->apiKey}",
        ])->assertOk();

        // Process the job synchronously
        $report = AgentReport::latest()->first();
        (new ProcessAgentReport($report))->handle(app(\App\Services\ThresholdEvaluator::class));

        $this->server->refresh();
        $this->assertEquals(ServerStatus::Warning, $this->server->status);
    }

    public function test_report_processing_updates_server_status_to_critical(): void
    {
        $this->postJson('/api/agent/register', [
            'hostname' => 'integration.example.com',
            'ip' => '10.0.1.50',
        ], [
            'Authorization' => "Bearer {$this->apiKey}",
        ])->assertOk();

        // Submit a report with critical-level metrics
        $this->postJson('/api/agent/report', [
            'server_id' => (string) $this->server->id,
            'timestamp' => now()->toIso8601String(),
            'modules' => [
                'base' => [
                    'disk_usage_percent' => 97,
                    'memory_usage_percent' => 96,
                    'cpu_usage_percent' => 98,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 300,
                ],
            ],
        ], [
            'Authorization' => "Bearer {$this->apiKey}",
        ])->assertOk();

        $report = AgentReport::latest()->first();
        (new ProcessAgentReport($report))->handle(app(\App\Services\ThresholdEvaluator::class));

        $this->server->refresh();
        $this->assertEquals(ServerStatus::Critical, $this->server->status);
    }

    public function test_anomaly_detection_creates_analysis_after_spike(): void
    {
        // Build 4 normal historical reports
        $normalModules = [
            'base' => [
                'disk_usage_percent' => 40,
                'memory_usage_percent' => 50,
                'cpu_usage_percent' => 30,
            ],
            'security' => [
                'failed_ssh_attempts_24h' => 5,
            ],
        ];

        for ($i = 0; $i < 4; $i++) {
            AgentReport::factory()->create([
                'server_id' => $this->server->id,
                'data' => $normalModules,
                'reported_at' => now()->subMinutes(($i + 1) * 10),
            ]);
        }

        // Create a spike report directly (bypassing API to avoid queue complexity)
        $spikeReport = AgentReport::factory()->create([
            'server_id' => $this->server->id,
            'data' => [
                'base' => [
                    'disk_usage_percent' => 40,
                    'memory_usage_percent' => 95,  // Spike from 50 to 95
                    'cpu_usage_percent' => 30,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 5,
                ],
            ],
            'reported_at' => now(),
        ]);

        // Run anomaly check directly
        $anomalyJob = new RunAnomalyCheck($spikeReport);
        $anomalyJob->handle(app(\App\Services\ThresholdEvaluator::class));

        // Should have created an anomaly analysis
        $this->assertDatabaseHas('analyses', [
            'user_id' => $this->user->id,
            'type' => 'anomaly_alert',
        ]);
    }

    public function test_server_visible_on_dashboard_after_creation(): void
    {
        $this->actingAs($this->user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->has('servers', 1)
                ->where('servers.0.name', 'integration-test-server')
            );
    }

    public function test_server_detail_page_shows_reports(): void
    {
        // Create some reports
        AgentReport::factory()->count(3)->create([
            'server_id' => $this->server->id,
        ]);

        $this->actingAs($this->user)
            ->get(route('servers.show', $this->server))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Servers/Show')
                ->has('server')
                ->has('reports', 3)
            );
    }

    public function test_invalid_api_key_rejected(): void
    {
        $this->postJson('/api/agent/register', [
            'hostname' => 'test.example.com',
            'ip' => '10.0.0.1',
        ], [
            'Authorization' => 'Bearer invalid-key-here',
        ])->assertUnauthorized();
    }

    public function test_server_deletion_soft_deletes(): void
    {
        $serverId = $this->server->id;

        $this->actingAs($this->user)
            ->delete(route('servers.destroy', $this->server))
            ->assertRedirect();

        $this->assertSoftDeleted('servers', ['id' => $serverId]);
    }
}
