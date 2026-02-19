<?php

declare(strict_types=1);

namespace App\Actions\Agent;

use App\Jobs\ProcessAgentReport;
use App\Models\AgentReport;
use App\Models\Server;
use App\Services\ReportSanitizer;

final class ProcessReport
{
    public function __construct(
        private readonly ReportSanitizer $sanitizer,
    ) {}

    public function __invoke(Server $server, array $reportData): AgentReport
    {
        $sanitizedData = $this->sanitizer->sanitizeArray($reportData['modules'] ?? []);

        $report = $server->reports()->create([
            'data' => $sanitizedData,
            'reported_at' => $reportData['timestamp'] ?? now(),
        ]);

        $server->update([
            'last_report_at' => now(),
        ]);

        ProcessAgentReport::dispatch($report);

        return $report;
    }
}
