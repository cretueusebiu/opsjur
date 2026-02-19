<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\AgentModule>
 */
class AgentModuleFactory extends Factory
{
    public function definition(): array
    {
        $content = '#!/bin/bash'."\n".'echo "test module"';

        return [
            'name' => fake()->unique()->word(),
            'version' => '1.0.0',
            'script_content' => $content,
            'checksum' => hash('sha256', $content),
        ];
    }
}
