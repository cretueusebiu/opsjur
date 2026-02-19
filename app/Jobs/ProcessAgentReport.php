<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\AgentReport;
use App\Services\ThresholdEvaluator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessAgentReport implements ShouldQueue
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
        $reportData = $this->report->data;

        // Evaluate thresholds and update server status
        $status = $evaluator->evaluate($reportData);
        $server->update(['status' => $status]);

        // Dispatch anomaly check
        RunAnomalyCheck::dispatch($this->report);
    }
}
