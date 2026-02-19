<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AlertSeverity;
use App\Enums\AnalysisType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Analysis>
 */
class AnalysisFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => AnalysisType::DailyDigest,
            'input_summary' => fake()->paragraphs(2, true),
            'result' => fake()->paragraphs(3, true),
            'severity' => AlertSeverity::Info,
            'servers' => [1, 2],
        ];
    }

    public function anomaly(): static
    {
        return $this->state(fn () => [
            'type' => AnalysisType::AnomalyAlert,
            'severity' => AlertSeverity::Warning,
        ]);
    }

    public function critical(): static
    {
        return $this->state(fn () => [
            'severity' => AlertSeverity::Critical,
        ]);
    }
}
