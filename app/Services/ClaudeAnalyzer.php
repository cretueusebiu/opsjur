<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AlertSeverity;
use App\Enums\AnalysisType;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

final class ClaudeAnalyzer
{
    /**
     * Send a digest to the Claude API for analysis.
     *
     * @return array{result: string, severity: AlertSeverity}
     */
    public function analyze(string $digest, AnalysisType $type): array
    {
        $apiKey = config('opsjur.claude.api_key');
        $model = config('opsjur.claude.model');
        $maxTokens = config('opsjur.claude.max_tokens');

        if (empty($apiKey)) {
            Log::warning('ClaudeAnalyzer: No API key configured');

            return [
                'result' => 'Analysis unavailable: Claude API key not configured.',
                'severity' => AlertSeverity::Info,
            ];
        }

        $systemPrompt = $this->buildSystemPrompt($type);

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
            'content-type' => 'application/json',
        ])->timeout(60)->post('https://api.anthropic.com/v1/messages', [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'system' => $systemPrompt,
            'messages' => [
                ['role' => 'user', 'content' => $digest],
            ],
        ]);

        if ($response->failed()) {
            Log::error('ClaudeAnalyzer: API request failed', [
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            return [
                'result' => 'Analysis failed: Could not reach Claude API.',
                'severity' => AlertSeverity::Info,
            ];
        }

        $data = $response->json();
        $text = $data['content'][0]['text'] ?? 'No analysis returned.';

        // Extract severity from the analysis text
        $severity = $this->extractSeverity($text);

        return [
            'result' => $text,
            'severity' => $severity,
        ];
    }

    private function buildSystemPrompt(AnalysisType $type): string
    {
        if ($type === AnalysisType::AnomalyAlert) {
            return <<<'PROMPT'
You are a server infrastructure analyst. Analyze the following anomaly data and provide:
1. A brief summary of the detected anomalies
2. Potential root causes
3. Recommended actions
4. A severity assessment: INFO, WARNING, or CRITICAL

Start your response with "SEVERITY: <level>" on the first line (INFO, WARNING, or CRITICAL).
Be concise and actionable. Focus on what matters most for the operations team.
PROMPT;
        }

        return <<<'PROMPT'
You are a server infrastructure analyst reviewing a daily digest of server metrics. Provide:
1. An executive summary (2-3 sentences)
2. Key findings — what stands out, what needs attention
3. Trends — are things improving or degrading?
4. Recommendations — prioritized action items
5. A severity assessment: INFO (all normal), WARNING (needs attention soon), or CRITICAL (needs immediate action)

Start your response with "SEVERITY: <level>" on the first line (INFO, WARNING, or CRITICAL).
Be concise, practical, and specific. Reference actual metric values when relevant.
PROMPT;
    }

    private function extractSeverity(string $text): AlertSeverity
    {
        $firstLine = strtoupper(trim(strtok($text, "\n")));

        if (str_contains($firstLine, 'CRITICAL')) {
            return AlertSeverity::Critical;
        }

        if (str_contains($firstLine, 'WARNING')) {
            return AlertSeverity::Warning;
        }

        return AlertSeverity::Info;
    }
}
