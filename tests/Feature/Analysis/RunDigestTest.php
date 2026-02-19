<?php

declare(strict_types=1);

namespace Tests\Feature\Analysis;

use App\Actions\Analysis\RunDigest;
use App\Enums\AlertSeverity;
use App\Enums\AnalysisType;
use App\Models\AgentReport;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RunDigestTest extends TestCase
{
    use RefreshDatabase;

    public function test_run_digest_creates_analysis(): void
    {
        config(['opsjur.claude.api_key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => "SEVERITY: WARNING\n\nDisk usage is trending upward on my-server. Recommend cleaning up old logs."],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'my-server']);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHours(2),
            'data' => ['base' => ['disk_usage_percent' => 85, 'memory_usage_percent' => 40, 'cpu_usage_percent' => 10]],
        ]);

        $action = app(RunDigest::class);
        $analysis = $action($user, now()->subDay());

        $this->assertNotNull($analysis);
        $this->assertEquals(AnalysisType::DailyDigest, $analysis->type);
        $this->assertEquals(AlertSeverity::Warning, $analysis->severity);
        $this->assertStringContainsString('Disk usage', $analysis->result);
        $this->assertDatabaseHas('analyses', ['id' => $analysis->id]);

        Http::assertSentCount(1);
    }

    public function test_run_digest_returns_null_for_user_without_servers(): void
    {
        $user = User::factory()->create();

        $action = app(RunDigest::class);
        $analysis = $action($user, now()->subDay());

        $this->assertNull($analysis);
    }

    public function test_run_digest_handles_api_failure(): void
    {
        config(['opsjur.claude.api_key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response('Service unavailable', 503),
        ]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHours(2),
            'data' => ['base' => ['disk_usage_percent' => 50]],
        ]);

        $action = app(RunDigest::class);
        $analysis = $action($user, now()->subDay());

        $this->assertNotNull($analysis);
        $this->assertEquals(AlertSeverity::Info, $analysis->severity);
        $this->assertStringContainsString('failed', $analysis->result);
    }

    public function test_run_digest_handles_missing_api_key(): void
    {
        config(['opsjur.claude.api_key' => null]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHours(2),
            'data' => ['base' => ['disk_usage_percent' => 50]],
        ]);

        $action = app(RunDigest::class);
        $analysis = $action($user, now()->subDay());

        $this->assertNotNull($analysis);
        $this->assertStringContainsString('not configured', $analysis->result);
    }

    public function test_run_digest_extracts_critical_severity(): void
    {
        config(['opsjur.claude.api_key' => 'test-key']);

        Http::fake([
            'api.anthropic.com/*' => Http::response([
                'content' => [
                    ['type' => 'text', 'text' => "SEVERITY: CRITICAL\n\nMultiple servers are experiencing disk full conditions."],
                ],
            ], 200),
        ]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        AgentReport::factory()->create([
            'server_id' => $server->id,
            'reported_at' => now()->subHours(2),
            'data' => ['base' => ['disk_usage_percent' => 98]],
        ]);

        $action = app(RunDigest::class);
        $analysis = $action($user, now()->subDay());

        $this->assertEquals(AlertSeverity::Critical, $analysis->severity);
    }
}
