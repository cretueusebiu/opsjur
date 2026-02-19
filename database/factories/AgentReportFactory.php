<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Server;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AgentReport>
 */
class AgentReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'data' => [
                'base' => [
                    'disk_usage_percent' => fake()->numberBetween(20, 90),
                    'memory_usage_percent' => fake()->randomFloat(1, 10, 85),
                    'cpu_usage_percent' => fake()->randomFloat(1, 1, 60),
                    'uptime_since' => now()->subDays(fake()->numberBetween(1, 90))->toDateTimeString(),
                    'load_average' => fake()->randomFloat(2, 0.1, 4.0).' '.fake()->randomFloat(2, 0.1, 3.0).' '.fake()->randomFloat(2, 0.1, 2.0),
                    'failed_services' => 0,
                ],
            ],
            'reported_at' => now(),
        ];
    }
}
