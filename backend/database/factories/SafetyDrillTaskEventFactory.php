<?php

namespace Database\Factories;

use App\Models\SafetyDrillTask;
use App\Models\SafetyDrillTaskEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SafetyDrillTaskEvent> */
class SafetyDrillTaskEventFactory extends Factory
{
    public function definition(): array
    {
        return [
            'safety_drill_task_id' => SafetyDrillTask::factory(),
            'safety_drill_id' => function (array $attributes): int {
                return SafetyDrillTask::query()->findOrFail($attributes['safety_drill_task_id'])->safety_drill_id;
            },
            'previous_status' => null,
            'new_status' => SafetyDrillTask::STATUS_PENDING,
            'occurred_at' => now(),
        ];
    }
}
