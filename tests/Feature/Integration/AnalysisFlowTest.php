<?php

declare(strict_types=1);

namespace Tests\Feature\Integration;

use App\Enums\AlertSeverity;
use App\Enums\AnalysisType;
use App\Jobs\RunDailyDigest;
use App\Jobs\SendNotification;
use App\Models\AgentReport;
use App\Models\Analysis;
use App\Models\Server;
use App\Models\User;
use App\Notifications\HighSeverityAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AnalysisFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        $this->user = User::factory()->create();
    }

    public function test_daily_digest_creates_analysis_from_reports(): void
    {
        config(['opsjur.claude.api_key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => "SEVERITY: WARNING\n\nYour servers show elevated disk usage across the fleet. Server api-1 is at 85% disk, approaching the warning threshold. Memory usage on worker-1 has been trending upward.\n\n## Recommendations\n1. Review disk space on api-1\n2. Monitor memory trends on worker-1"],
                ],
            ]),
        ]);

        // Create servers with reports
        $webServer = Server::factory()->web()->create([
            'user_id' => $this->user->id,
            'name' => 'api-1',
        ]);

        $workerServer = Server::factory()->worker()->create([
            'user_id' => $this->user->id,
            'name' => 'worker-1',
        ]);

        // Create reports within the digest period (last 24h)
        AgentReport::factory()->create([
            'server_id' => $webServer->id,
            'data' => [
                'base' => [
                    'disk_usage_percent' => 85,
                    'memory_usage_percent' => 60,
                    'cpu_usage_percent' => 45,
                    'load_average' => '2.1 1.5 1.0',
                    'failed_services' => 0,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 15,
                    'pending_updates' => 5,
                ],
                'web' => [
                    'webserver' => 'nginx',
                    'webserver_status' => 'running',
                    'ssl_cert_days_remaining' => 30,
                ],
            ],
            'reported_at' => now()->subHours(2),
        ]);

        AgentReport::factory()->create([
            'server_id' => $workerServer->id,
            'data' => [
                'base' => [
                    'disk_usage_percent' => 50,
                    'memory_usage_percent' => 75,
                    'cpu_usage_percent' => 60,
                    'load_average' => '3.0 2.5 2.0',
                    'failed_services' => 0,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 3,
                    'pending_updates' => 12,
                ],
            ],
            'reported_at' => now()->subHours(1),
        ]);

        Queue::fake([SendNotification::class]);

        // Run the daily digest
        $job = new RunDailyDigest;
        $job->handle(app(\App\Actions\Analysis\RunDigest::class));

        // Verify analysis was created
        $this->assertDatabaseCount('analyses', 1);

        $analysis = Analysis::first();
        $this->assertEquals($this->user->id, $analysis->user_id);
        $this->assertEquals(AnalysisType::DailyDigest, $analysis->type);
        $this->assertEquals(AlertSeverity::Warning, $analysis->severity);
        $this->assertStringContains('SEVERITY: WARNING', $analysis->result);

        // Verify Claude API was called
        Http::assertSentCount(1);

        // Warning severity should trigger notification
        Queue::assertPushed(SendNotification::class, function ($job) use ($analysis) {
            return $job->analysis->id === $analysis->id;
        });
    }

    public function test_digest_with_critical_severity_sends_notification(): void
    {
        config(['opsjur.claude.api_key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => "SEVERITY: CRITICAL\n\nImmediate attention required. Server db-1 disk usage at 97%. Multiple failed SSH attempts detected."],
                ],
            ]),
        ]);

        $server = Server::factory()->db()->create([
            'user_id' => $this->user->id,
            'name' => 'db-1',
        ]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'data' => [
                'base' => [
                    'disk_usage_percent' => 97,
                    'memory_usage_percent' => 90,
                    'cpu_usage_percent' => 85,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 500,
                ],
            ],
            'reported_at' => now()->subHour(),
        ]);

        Notification::fake();

        // Run digest and send notification in full pipeline
        $runDigest = app(\App\Actions\Analysis\RunDigest::class);
        $analysis = $runDigest($this->user);

        $this->assertNotNull($analysis);
        $this->assertEquals(AlertSeverity::Critical, $analysis->severity);

        // Manually send notification (as RunDailyDigest would)
        $sendJob = new \App\Jobs\SendNotification($analysis);
        $sendJob->handle();

        Notification::assertSentTo($this->user, HighSeverityAlert::class, function ($notification) use ($analysis) {
            return $notification->analysis->id === $analysis->id;
        });
    }

    public function test_info_severity_does_not_trigger_notification(): void
    {
        config(['opsjur.claude.api_key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => "SEVERITY: INFO\n\nAll systems operating normally. No issues detected."],
                ],
            ]),
        ]);

        $server = Server::factory()->web()->create([
            'user_id' => $this->user->id,
        ]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'data' => [
                'base' => [
                    'disk_usage_percent' => 30,
                    'memory_usage_percent' => 40,
                    'cpu_usage_percent' => 20,
                ],
            ],
            'reported_at' => now()->subHour(),
        ]);

        Queue::fake([SendNotification::class]);

        $job = new RunDailyDigest;
        $job->handle(app(\App\Actions\Analysis\RunDigest::class));

        // Info severity should NOT trigger notification
        Queue::assertNotPushed(SendNotification::class);

        // But analysis should still be created
        $this->assertDatabaseCount('analyses', 1);
        $analysis = Analysis::first();
        $this->assertEquals(AlertSeverity::Info, $analysis->severity);
    }

    public function test_user_without_servers_gets_no_analysis(): void
    {
        config(['opsjur.claude.api_key' => 'test-key']);

        Http::fake();
        Queue::fake([SendNotification::class]);

        $job = new RunDailyDigest;
        $job->handle(app(\App\Actions\Analysis\RunDigest::class));

        // No servers = no analysis
        $this->assertDatabaseCount('analyses', 0);
        Http::assertNothingSent();
        Queue::assertNotPushed(SendNotification::class);
    }

    public function test_analysis_visible_on_frontend_after_creation(): void
    {
        $analysis = Analysis::factory()->create([
            'user_id' => $this->user->id,
            'type' => AnalysisType::DailyDigest,
            'severity' => AlertSeverity::Warning,
        ]);

        // Dashboard shows latest analysis
        $this->actingAs($this->user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->has('latestAnalysis')
            );

        // Analysis index page
        $this->actingAs($this->user)
            ->get(route('analyses.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Analyses/Index')
                ->has('analyses.data', 1)
            );

        // Analysis show page
        $this->actingAs($this->user)
            ->get(route('analyses.show', $analysis))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Analyses/Show')
                ->has('analysis')
            );
    }

    public function test_notification_respects_user_email_preference(): void
    {
        $this->user->update([
            'notification_preferences' => [
                'email_enabled' => false,
                'slack_webhook_url' => 'https://hooks.slack.com/test',
            ],
        ]);

        $analysis = Analysis::factory()->create([
            'user_id' => $this->user->id,
            'severity' => AlertSeverity::Critical,
        ]);

        $notification = new HighSeverityAlert($analysis);
        $channels = $notification->via($this->user);

        $this->assertNotContains('mail', $channels);
        $this->assertContains('slack', $channels);
    }

    public function test_anomaly_to_notification_pipeline(): void
    {
        $server = Server::factory()->web()->create([
            'user_id' => $this->user->id,
            'name' => 'spike-server',
        ]);

        // Create normal history
        for ($i = 0; $i < 4; $i++) {
            AgentReport::factory()->create([
                'server_id' => $server->id,
                'data' => [
                    'base' => [
                        'disk_usage_percent' => 40,
                        'memory_usage_percent' => 50,
                        'cpu_usage_percent' => 25,
                    ],
                    'security' => [
                        'failed_ssh_attempts_24h' => 5,
                    ],
                ],
                'reported_at' => now()->subMinutes(($i + 1) * 15),
            ]);
        }

        // Create spike report
        $spikeReport = AgentReport::factory()->create([
            'server_id' => $server->id,
            'data' => [
                'base' => [
                    'disk_usage_percent' => 40,
                    'memory_usage_percent' => 95, // 90% increase
                    'cpu_usage_percent' => 90,     // 260% increase
                    'failed_services' => 2,
                ],
                'security' => [
                    'failed_ssh_attempts_24h' => 150, // Massive spike
                ],
            ],
            'reported_at' => now(),
        ]);

        // Run anomaly check
        $anomalyJob = new \App\Jobs\RunAnomalyCheck($spikeReport);
        $anomalyJob->handle(app(\App\Services\ThresholdEvaluator::class));

        // Should create a critical anomaly analysis (4 anomalies: memory, cpu, failed_services, ssh)
        $this->assertDatabaseHas('analyses', [
            'user_id' => $this->user->id,
            'type' => 'anomaly_alert',
            'severity' => 'critical',
        ]);

        // Simulate notification dispatch
        Notification::fake();
        $analysis = Analysis::where('type', 'anomaly_alert')->first();
        $sendJob = new \App\Jobs\SendNotification($analysis);
        $sendJob->handle();

        Notification::assertSentTo($this->user, HighSeverityAlert::class);
    }

    private function assertStringContains(string $needle, string $haystack): void
    {
        $this->assertTrue(
            str_contains($haystack, $needle),
            "Failed asserting that '{$haystack}' contains '{$needle}'.",
        );
    }
}
