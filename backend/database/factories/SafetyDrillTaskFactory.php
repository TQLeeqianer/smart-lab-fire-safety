<?php

namespace Database\Factories;

use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SafetyDrillTask> */
class SafetyDrillTaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'safety_drill_id' => SafetyDrill::factory(),
            'sequence' => 1,
            'code' => $this->faker->unique()->bothify('TASK-###'),
            'title' => 'Acknowledge simulated alert',
            'safety_note' => 'Respond from a safe location.',
            'required' => true,
            'status' => SafetyDrillTask::STATUS_PENDING,
            'lock_version' => 0,
        ];
    }
}
