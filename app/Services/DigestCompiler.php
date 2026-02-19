<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;

final class DigestCompiler
{
    /**
     * Compile a markdown digest of all servers and their reports for a user
     * since the given time.
     */
    public function compile(User $user, Carbon $since): string
    {
        $servers = $user->servers()
            ->with(['reports' => function ($query) use ($since) {
                $query->where('reported_at', '>=', $since)->orderBy('reported_at');
            }])
            ->get();

        if ($servers->isEmpty()) {
            return '';
        }

        $lines = [];
        $lines[] = '# Server Infrastructure Digest';
        $lines[] = sprintf('**Period:** %s to %s', $since->toDateTimeString(), now()->toDateTimeString());
        $lines[] = sprintf('**Servers:** %d', $servers->count());
        $lines[] = '';

        foreach ($servers as $server) {
            $lines[] = sprintf('## %s (%s)', $server->name, $server->hostname ?? 'no hostname');
            $lines[] = sprintf('- **Type:** %s', $server->type->value);
            $lines[] = sprintf('- **Status:** %s', $server->status->value);
            $lines[] = sprintf('- **IP:** %s', $server->ip_address ?? 'unknown');
            $lines[] = sprintf('- **Reports in period:** %d', $server->reports->count());
            $lines[] = '';

            if ($server->reports->isEmpty()) {
                $lines[] = 'No reports received in this period.';
                $lines[] = '';

                continue;
            }

            // Latest report data
            $latestReport = $server->reports->last();
            $data = $latestReport->data ?? [];

            if (isset($data['base'])) {
                $base = $data['base'];
                $lines[] = '### System Metrics (latest)';
                $lines[] = sprintf('- Disk usage: %s%%', $base['disk_usage_percent'] ?? 'N/A');
                $lines[] = sprintf('- Memory usage: %s%%', $base['memory_usage_percent'] ?? 'N/A');
                $lines[] = sprintf('- CPU usage: %s%%', $base['cpu_usage_percent'] ?? 'N/A');
                $lines[] = sprintf('- Load average: %s', $base['load_average'] ?? 'N/A');
                $lines[] = sprintf('- Failed services: %s', $base['failed_services'] ?? '0');
                $lines[] = '';
            }

            if (isset($data['security'])) {
                $sec = $data['security'];
                $lines[] = '### Security';
                $lines[] = sprintf('- Failed SSH attempts (24h): %s', $sec['failed_ssh_attempts_24h'] ?? '0');
                $lines[] = sprintf('- Pending updates: %s', $sec['pending_updates'] ?? '0');
                $lines[] = sprintf('- Open ports: %s', is_array($sec['open_ports'] ?? null) ? implode(', ', $sec['open_ports']) : 'N/A');
                $lines[] = '';
            }

            if (isset($data['web'])) {
                $web = $data['web'];
                $lines[] = '### Web Server';
                $lines[] = sprintf('- Web server: %s (%s)', $web['webserver'] ?? 'N/A', $web['webserver_status'] ?? 'N/A');
                $lines[] = sprintf('- SSL cert expires in: %s days', $web['ssl_cert_days_remaining'] ?? 'N/A');
                $lines[] = sprintf('- Failed auth attempts (24h): %s', $web['failed_auth_attempts_24h'] ?? '0');
                $lines[] = '';
            }

            if (isset($data['db'])) {
                $db = $data['db'];
                $lines[] = '### Database';
                $lines[] = sprintf('- Engine: %s (%s)', $db['engine'] ?? 'N/A', $db['status'] ?? 'N/A');
                $lines[] = sprintf('- Active connections: %s / %s', $db['active_connections'] ?? 'N/A', $db['max_connections'] ?? 'N/A');
                $lines[] = sprintf('- Slow queries: %s', $db['slow_queries'] ?? 'N/A');
                $lines[] = '';
            }

            // Trend analysis: compare first and last report metrics
            if ($server->reports->count() >= 2) {
                $firstReport = $server->reports->first();
                $firstBase = $firstReport->data['base'] ?? [];
                $latestBase = $data['base'] ?? [];

                $lines[] = '### Trends';
                foreach (['disk_usage_percent', 'memory_usage_percent', 'cpu_usage_percent'] as $metric) {
                    if (isset($firstBase[$metric]) && isset($latestBase[$metric])) {
                        $diff = round((float) $latestBase[$metric] - (float) $firstBase[$metric], 1);
                        $direction = $diff > 0 ? '+' : '';
                        $label = str_replace('_', ' ', ucfirst(str_replace('_percent', '', $metric)));
                        $lines[] = sprintf('- %s: %s%s%% (from %s%% to %s%%)', $label, $direction, $diff, $firstBase[$metric], $latestBase[$metric]);
                    }
                }
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }
}
