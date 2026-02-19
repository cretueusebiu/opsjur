<?php

declare(strict_types=1);

namespace App\Actions\Analysis;

use App\Enums\AnalysisType;
use App\Models\Analysis;
use App\Models\User;
use App\Services\ClaudeAnalyzer;
use App\Services\DigestCompiler;
use Carbon\Carbon;

final class RunDigest
{
    public function __construct(
        private readonly DigestCompiler $compiler,
        private readonly ClaudeAnalyzer $analyzer,
    ) {}

    public function __invoke(User $user, ?Carbon $since = null): ?Analysis
    {
        $since ??= now()->subDay();

        $digest = $this->compiler->compile($user, $since);

        if (empty($digest)) {
            return null;
        }

        $result = $this->analyzer->analyze($digest, AnalysisType::DailyDigest);

        $serverIds = $user->servers()->pluck('id')->toArray();

        return Analysis::create([
            'user_id' => $user->id,
            'type' => AnalysisType::DailyDigest,
            'input_summary' => mb_substr($digest, 0, 5000),
            'result' => $result['result'],
            'severity' => $result['severity'],
            'servers' => $serverIds,
        ]);
    }
}
