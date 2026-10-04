<?php

namespace Database\Factories;

use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\SafetyDrill;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<SafetyDrill> */
class SafetyDrillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference' => 'DRL-'.$this->faker->unique()->numerify('######'),
            'area_id' => fn () => Area::query()->create([
                'code' => $this->faker->unique()->bothify('LAB-###'),
                'name' => $this->faker->words(2, true),
                'area_type' => 'Laboratory',
            ])->id,
            'floor_plan_id' => function (array $attributes): int {
                return FloorPlan::query()->create([
                    'area_id' => $attributes['area_id'],
                    'name' => $this->faker->words(2, true).' Plan',
                    'location' => 'Main Laboratory',
                    'scan_source' => 'manual',
                ])->id;
            },
            'scenario' => SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
            'status' => SafetyDrill::STATUS_DRAFT,
            'source' => SafetyDrill::SOURCE_SIMULATION,
            'scenario_snapshot' => ['scenario' => SafetyDrill::SCENARIO_HIGH_TEMPERATURE],
            'training_profile_snapshot' => ['version' => 1],
            'created_by' => User::factory(),
        ];
    }
}
