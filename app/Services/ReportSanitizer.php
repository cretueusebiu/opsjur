<?php

declare(strict_types=1);

namespace App\Services;

final class ReportSanitizer
{
    private const PATTERNS = [
        '/(?:password|passwd|pwd|secret|token|api_key|apikey|auth)[=: ]+\S+/i',
        '/eyJ[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+\.[a-zA-Z0-9_-]+/',       // JWT
        '/AKIA[A-Z0-9]{16}/',                                           // AWS access key
        '/sk-[a-zA-Z0-9]{20,}/',                                        // API keys (OpenAI, Anthropic)
        '/ghp_[a-zA-Z0-9]{36}/',                                        // GitHub token
        '/(?:DATABASE_URL|DB_PASSWORD|REDIS_PASSWORD|AWS_SECRET)[=: ]+\S+/i',
        '/Authorization:\s*Bearer\s+\S+/i',
    ];

    private const REPLACEMENT = '***REDACTED***';

    public function sanitize(string $content): string
    {
        foreach (self::PATTERNS as $pattern) {
            $content = preg_replace($pattern, self::REPLACEMENT, $content) ?? $content;
        }

        return $content;
    }

    public function sanitizeArray(array $data): array
    {
        array_walk_recursive($data, function (&$value): void {
            if (is_string($value)) {
                $value = $this->sanitize($value);
            }
        });

        return $data;
    }
}
