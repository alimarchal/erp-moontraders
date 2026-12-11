<?php

namespace Database\Factories;

use App\Models\ScheduledTaskRun;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduledTaskRun>
 */
class ScheduledTaskRunFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $started = fake()->dateTimeBetween('-10 days');

        return [
            'catalog_key' => 'verify-costs',
            'command_line' => 'inventory:verify-costs',
            'parameters' => [],
            'trigger' => 'schedule',
            'status' => ScheduledTaskRun::SUCCEEDED,
            'exit_code' => 0,
            'output' => 'Every GRN line agrees with its receipt movement, batch and issues.',
            'started_at' => $started,
            'finished_at' => $started,
            'duration_ms' => fake()->numberBetween(50, 5000),
        ];
    }

    public function failed(): static
    {
        return $this->state(['status' => ScheduledTaskRun::FAILED, 'exit_code' => 1]);
    }
}
