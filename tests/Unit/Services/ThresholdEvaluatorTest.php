<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\ServerStatus;
use App\Services\ThresholdEvaluator;
use Tests\TestCase;

class ThresholdEvaluatorTest extends TestCase
{
    private ThresholdEvaluator $evaluator;

    protected function setUp(): void
    {
        parent::setUp();

        $this->evaluator = new ThresholdEvaluator;
    }

    public function test_evaluate_returns_online_for_normal_values(): void
    {
        $data = ['base' => [
            'disk_usage_percent' => 45,
            'memory_usage_percent' => 30,
            'cpu_usage_percent' => 10,
        ]];

        $this->assertEquals(ServerStatus::Online, $this->evaluator->evaluate($data));
    }

    public function test_evaluate_returns_warning_for_high_disk(): void
    {
        $data = ['base' => [
            'disk_usage_percent' => 85,
            'memory_usage_percent' => 30,
            'cpu_usage_percent' => 10,
        ]];

        $this->assertEquals(ServerStatus::Warning, $this->evaluator->evaluate($data));
    }

    public function test_evaluate_returns_critical_for_very_high_disk(): void
    {
        $data = ['base' => [
            'disk_usage_percent' => 96,
            'memory_usage_percent' => 30,
            'cpu_usage_percent' => 10,
        ]];

        $this->assertEquals(ServerStatus::Critical, $this->evaluator->evaluate($data));
    }

    public function test_evaluate_returns_worst_status(): void
    {
        $data = ['base' => [
            'disk_usage_percent' => 50,   // online
            'memory_usage_percent' => 85, // warning
            'cpu_usage_percent' => 97,    // critical
        ]];

        $this->assertEquals(ServerStatus::Critical, $this->evaluator->evaluate($data));
    }

    public function test_evaluate_checks_ssh_attempts(): void
    {
        $data = [
            'base' => ['disk_usage_percent' => 50],
            'security' => ['failed_ssh_attempts_24h' => 60],
        ];

        $this->assertEquals(ServerStatus::Warning, $this->evaluator->evaluate($data));
    }

    public function test_evaluate_handles_empty_data(): void
    {
        $this->assertEquals(ServerStatus::Online, $this->evaluator->evaluate([]));
    }

    public function test_detect_anomalies_finds_spike(): void
    {
        $current = ['base' => ['cpu_usage_percent' => 90]];
        $history = [
            ['base' => ['cpu_usage_percent' => 20]],
            ['base' => ['cpu_usage_percent' => 25]],
            ['base' => ['cpu_usage_percent' => 22]],
        ];

        $anomalies = $this->evaluator->detectAnomalies($current, $history);

        $this->assertNotEmpty($anomalies);
        $this->assertEquals('cpu_usage_percent', $anomalies[0]['metric']);
    }

    public function test_detect_anomalies_ignores_normal_variation(): void
    {
        $current = ['base' => ['cpu_usage_percent' => 25]];
        $history = [
            ['base' => ['cpu_usage_percent' => 20]],
            ['base' => ['cpu_usage_percent' => 22]],
            ['base' => ['cpu_usage_percent' => 21]],
        ];

        $anomalies = $this->evaluator->detectAnomalies($current, $history);

        $this->assertEmpty($anomalies);
    }

    public function test_detect_anomalies_finds_failed_services(): void
    {
        $current = ['base' => ['failed_services' => 2]];
        $history = [
            ['base' => ['failed_services' => 0]],
            ['base' => ['failed_services' => 0]],
            ['base' => ['failed_services' => 0]],
        ];

        $anomalies = $this->evaluator->detectAnomalies($current, $history);

        $this->assertNotEmpty($anomalies);
        $this->assertEquals('failed_services', $anomalies[0]['metric']);
    }
}
