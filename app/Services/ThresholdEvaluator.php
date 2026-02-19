<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ServerStatus;

final class ThresholdEvaluator
{
    /**
     * Evaluate report data against configured thresholds.
     * Returns the worst status found.
     */
    public function evaluate(array $reportData): ServerStatus
    {
        $thresholds = config('opsjur.thresholds');
        $status = ServerStatus::Online;

        $baseData = $reportData['base'] ?? [];

        // Check disk
        if (isset($baseData['disk_usage_percent'])) {
            $status = $this->worstOf($status, $this->checkThreshold(
                (float) $baseData['disk_usage_percent'],
                $thresholds['disk'],
            ));
        }

        // Check memory
        if (isset($baseData['memory_usage_percent'])) {
            $status = $this->worstOf($status, $this->checkThreshold(
                (float) $baseData['memory_usage_percent'],
                $thresholds['memory'],
            ));
        }

        // Check CPU
        if (isset($baseData['cpu_usage_percent'])) {
            $status = $this->worstOf($status, $this->checkThreshold(
                (float) $baseData['cpu_usage_percent'],
                $thresholds['cpu'],
            ));
        }

        // Check failed SSH attempts
        $securityData = $reportData['security'] ?? [];
        if (isset($securityData['failed_ssh_attempts_24h'])) {
            $status = $this->worstOf($status, $this->checkThreshold(
                (float) $securityData['failed_ssh_attempts_24h'],
                $thresholds['failed_ssh_attempts'],
            ));
        }

        return $status;
    }

    /**
     * Detect anomalies by comparing current report data with historical data.
     * Returns an array of detected anomalies.
     */
    public function detectAnomalies(array $currentData, array $historicalData): array
    {
        $anomalies = [];

        $baseData = $currentData['base'] ?? [];
        $historicalBase = $this->averageModuleData($historicalData, 'base');

        // Sudden spike detection (>50% increase from average)
        foreach (['disk_usage_percent', 'memory_usage_percent', 'cpu_usage_percent'] as $metric) {
            if (! isset($baseData[$metric]) || ! isset($historicalBase[$metric]) || $historicalBase[$metric] == 0) {
                continue;
            }

            $current = (float) $baseData[$metric];
            $average = (float) $historicalBase[$metric];
            $increase = (($current - $average) / $average) * 100;

            if ($increase > 50) {
                $anomalies[] = [
                    'metric' => $metric,
                    'current' => $current,
                    'average' => round($average, 1),
                    'increase_percent' => round($increase, 1),
                    'message' => sprintf(
                        '%s spiked to %.1f%% (average: %.1f%%, +%.1f%%)',
                        str_replace('_', ' ', ucfirst(str_replace('_percent', '', $metric))),
                        $current,
                        $average,
                        $increase,
                    ),
                ];
            }
        }

        // Check for new failed services
        if (isset($baseData['failed_services']) && (int) $baseData['failed_services'] > 0) {
            $anomalies[] = [
                'metric' => 'failed_services',
                'current' => (int) $baseData['failed_services'],
                'message' => sprintf('%d failed system service(s) detected', (int) $baseData['failed_services']),
            ];
        }

        // Check SSH spike
        $securityData = $currentData['security'] ?? [];
        $historicalSecurity = $this->averageModuleData($historicalData, 'security');

        if (isset($securityData['failed_ssh_attempts_24h']) && isset($historicalSecurity['failed_ssh_attempts_24h'])) {
            $current = (float) $securityData['failed_ssh_attempts_24h'];
            $average = (float) $historicalSecurity['failed_ssh_attempts_24h'];

            if ($average > 0 && (($current - $average) / $average) * 100 > 100) {
                $anomalies[] = [
                    'metric' => 'failed_ssh_attempts_24h',
                    'current' => $current,
                    'average' => round($average, 1),
                    'message' => sprintf(
                        'SSH failed attempts spiked to %.0f (average: %.0f)',
                        $current,
                        $average,
                    ),
                ];
            }
        }

        return $anomalies;
    }

    private function checkThreshold(float $value, array $thresholds): ServerStatus
    {
        if ($value >= $thresholds['critical']) {
            return ServerStatus::Critical;
        }

        if ($value >= $thresholds['warning']) {
            return ServerStatus::Warning;
        }

        return ServerStatus::Online;
    }

    private function worstOf(ServerStatus $a, ServerStatus $b): ServerStatus
    {
        $order = [
            ServerStatus::Online->value => 0,
            ServerStatus::Warning->value => 1,
            ServerStatus::Critical->value => 2,
            ServerStatus::Offline->value => 3,
        ];

        return $order[$a->value] >= $order[$b->value] ? $a : $b;
    }

    /**
     * Average a specific module's numeric data across multiple reports.
     */
    private function averageModuleData(array $historicalReports, string $moduleName): array
    {
        $sums = [];
        $counts = [];

        foreach ($historicalReports as $report) {
            $moduleData = $report[$moduleName] ?? [];

            foreach ($moduleData as $key => $value) {
                if (! is_numeric($value)) {
                    continue;
                }

                $sums[$key] = ($sums[$key] ?? 0) + (float) $value;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        $averages = [];
        foreach ($sums as $key => $sum) {
            $averages[$key] = $sum / $counts[$key];
        }

        return $averages;
    }
}
