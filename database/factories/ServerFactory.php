<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\ServerStatus;
use App\Enums\ServerType;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Server>
 */
class ServerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true).' server',
            'hostname' => fake()->domainName(),
            'ip_address' => fake()->ipv4(),
            'type' => fake()->randomElement(ServerType::cases()),
            'api_key' => hash('sha256', bin2hex(random_bytes(32))),
            'agent_version' => '1.0.0',
            'modules' => ['base'],
            'report_frequency' => 5,
            'status' => ServerStatus::Online,
            'last_report_at' => now(),
            'registered_at' => now(),
        ];
    }

    public function web(): static
    {
        return $this->state(fn () => [
            'type' => ServerType::Web,
            'modules' => ['base', 'web', 'security'],
        ]);
    }

    public function db(): static
    {
        return $this->state(fn () => [
            'type' => ServerType::Db,
            'modules' => ['base', 'db', 'security'],
        ]);
    }

    public function worker(): static
    {
        return $this->state(fn () => [
            'type' => ServerType::Worker,
            'modules' => ['base', 'worker', 'security'],
        ]);
    }

    public function critical(): static
    {
        return $this->state(fn () => [
            'status' => ServerStatus::Critical,
        ]);
    }

    public function offline(): static
    {
        return $this->state(fn () => [
            'status' => ServerStatus::Offline,
            'last_report_at' => null,
            'registered_at' => null,
        ]);
    }
}
