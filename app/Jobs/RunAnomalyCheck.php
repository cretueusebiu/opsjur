<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\AlertSeverity;
use App\Enums\AnalysisType;
use App\Models\AgentReport;
use App\Models\Analysis;
use App\Services\ThresholdEvaluator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RunAnomalyCheck implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly AgentReport $report,
    ) {
        $this->onQueue('reports');
    }

    public function handle(ThresholdEvaluator $evaluator): void
    {
        $server = $this->report->server;

        // Get historical report data (last 24 reports, excluding current)
        $historicalReports = $server->reports()
            ->where('id', '!=', $this->report->id)
            ->orderByDesc('reported_at')
            ->limit(24)
            ->pluck('data')
            ->toArray();

        if (count($historicalReports) < 3) {
            return; // Not enough history to detect anomalies
        }

        $anomalies = $evaluator->detectAnomalies($this->report->data, $historicalReports);

        if (empty($anomalies)) {
            return;
        }

        // Determine severity based on anomaly count and types
        $severity = count($anomalies) >= 3 ? AlertSeverity::Critical : AlertSeverity::Warning;

        $summary = sprintf(
            'Anomaly detected on %s: %s',
            $server->name,
            implode('; ', array_column($anomalies, 'message')),
        );

        Analysis::create([
            'user_id' => $server->user_id,
            'type' => AnalysisType::AnomalyAlert,
            'input_summary' => $summary,
            'result' => json_encode([
                'anomalies' => $anomalies,
                'server' => $server->name,
                'report_id' => $this->report->id,
            ]),
            'severity' => $severity,
            'servers' => [$server->id],
        ]);
    }
}
