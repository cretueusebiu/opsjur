<?php

declare(strict_types=1);

namespace Tests\Feature\Jobs;

use App\Enums\ServerStatus;
use App\Jobs\ProcessAgentReport;
use App\Jobs\RunAnomalyCheck;
use App\Models\AgentReport;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ProcessAgentReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_updates_server_status_to_online(): void
    {
        $server = $this->createServerWithReport([
            'base' => [
                'disk_usage_percent' => 45,
                'memory_usage_percent' => 30,
                'cpu_usage_percent' => 10,
            ],
        ]);

        Queue::fake([RunAnomalyCheck::class]);

        $report = $server->reports()->first();
        (new ProcessAgentReport($report))->handle(app(\App\Services\ThresholdEvaluator::class));

        $this->assertEquals(ServerStatus::Online, $server->fresh()->status);
    }

    public function test_job_updates_server_status_to_warning(): void
    {
        $server = $this->createServerWithReport([
            'base' => [
                'disk_usage_percent' => 85,
                'memory_usage_percent' => 30,
                'cpu_usage_percent' => 10,
            ],
        ]);

        Queue::fake([RunAnomalyCheck::class]);

        $report = $server->reports()->first();
        (new ProcessAgentReport($report))->handle(app(\App\Services\ThresholdEvaluator::class));

        $this->assertEquals(ServerStatus::Warning, $server->fresh()->status);
    }

    public function test_job_updates_server_status_to_critical(): void
    {
        $server = $this->createServerWithReport([
            'base' => [
                'disk_usage_percent' => 97,
                'memory_usage_percent' => 30,
                'cpu_usage_percent' => 10,
            ],
        ]);

        Queue::fake([RunAnomalyCheck::class]);

        $report = $server->reports()->first();
        (new ProcessAgentReport($report))->handle(app(\App\Services\ThresholdEvaluator::class));

        $this->assertEquals(ServerStatus::Critical, $server->fresh()->status);
    }

    public function test_job_dispatches_anomaly_check(): void
    {
        $server = $this->createServerWithReport([
            'base' => ['disk_usage_percent' => 45],
        ]);

        Queue::fake([RunAnomalyCheck::class]);

        $report = $server->reports()->first();
        (new ProcessAgentReport($report))->handle(app(\App\Services\ThresholdEvaluator::class));

        Queue::assertPushed(RunAnomalyCheck::class, function ($job) use ($report) {
            return $job->report->id === $report->id;
        });
    }

    public function test_report_submission_dispatches_process_job(): void
    {
        Queue::fake([ProcessAgentReport::class]);

        $plaintextKey = bin2hex(random_bytes(32));
        $user = User::factory()->create();
        $server = Server::factory()->create([
            'user_id' => $user->id,
            'api_key' => hash('sha256', $plaintextKey),
        ]);

        $this->postJson('/api/agent/report', [
            'server_id' => (string) $server->id,
            'timestamp' => now()->toIso8601String(),
            'modules' => ['base' => ['disk_usage_percent' => 50]],
        ], [
            'Authorization' => "Bearer {$plaintextKey}",
        ])->assertOk();

        Queue::assertPushed(ProcessAgentReport::class);
    }

    private function createServerWithReport(array $reportData): Server
    {
        $user = User::factory()->create();
        $server = Server::factory()->create([
            'user_id' => $user->id,
            'status' => ServerStatus::Online,
        ]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'data' => $reportData,
        ]);

        return $server;
    }
}
