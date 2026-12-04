<?php

namespace Database\Factories;

use App\Models\ScheduledTask;
use App\Support\DayEnd\TaskCatalog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScheduledTask>
 */
class ScheduledTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'catalog_key' => 'verify-costs',
            'mode' => ScheduledTask::MODE_DAY_END,
            'run_time' => null,
            'options' => TaskCatalog::defaults('verify-costs'),
            'is_enabled' => true,
            'is_system' => false,
            'sort_order' => fake()->numberBetween(100, 900),
        ];
    }

    public function ownTime(string $time = '06:00'): static
    {
        return $this->state(['mode' => ScheduledTask::MODE_OWN_TIME, 'run_time' => $time]);
    }
}
