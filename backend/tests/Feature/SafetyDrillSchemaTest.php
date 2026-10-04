<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\FloorPlan;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SafetyDrillTaskEvent;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SafetyDrillSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_drill_schema_defaults_casts_and_area_scoped_relationships_are_available(): void
    {
        $this->assertTrue(Schema::hasColumns('safety_drills', [
            'reference', 'area_id', 'floor_plan_id', 'alert_event_id', 'scenario', 'status', 'source',
            'scenario_snapshot', 'training_profile_snapshot', 'scorecard_snapshot', 'demo_rating',
            'resolution_outcome', 'resolution_remarks', 'created_by', 'started_by', 'completed_by',
            'cancelled_by', 'started_at', 'completed_at', 'cancelled_at',
        ]));
        $this->assertTrue(Schema::hasColumns('safety_drill_tasks', [
            'safety_drill_id', 'sequence', 'code', 'title', 'safety_note', 'required', 'assigned_to',
            'status', 'lock_version', 'assigned_at', 'started_at', 'completed_at', 'outcome_note',
        ]));
        $this->assertTrue(Schema::hasColumns('safety_drill_task_events', [
            'safety_drill_id', 'safety_drill_task_id', 'previous_status', 'new_status', 'actor_id',
            'occurred_at', 'note_snapshot',
        ]));
        $this->assertTrue(Schema::hasColumn('floor_plan_zones', 'zone_type'));

        [$area, $plan, $creator] = $this->drillContext();
        $zone = $plan->zones()->create([
            'name' => 'Electronics Lab',
            'polygon' => [[0.1, 0.1], [0.4, 0.1], [0.4, 0.4]],
        ]);
        $drill = SafetyDrill::factory()->for($area)->for($plan)->for($creator, 'creator')->create();
        $task = SafetyDrillTask::factory()->for($drill, 'drill')->create();
        $event = SafetyDrillTaskEvent::factory()->for($drill, 'drill')->for($task, 'task')->create();

        $this->assertSame('Operational', $zone->fresh()->zone_type);
        $this->assertSame(SafetyDrill::STATUS_DRAFT, $drill->status);
        $this->assertSame(SafetyDrill::SOURCE_SIMULATION, $drill->source);
        $this->assertIsArray($drill->scenario_snapshot);
        $this->assertIsArray($drill->training_profile_snapshot);
        $this->assertTrue($task->required);
        $this->assertSame(SafetyDrillTask::STATUS_PENDING, $task->status);
        $this->assertInstanceOf(Carbon::class, $event->occurred_at);
        $this->assertTrue($area->safetyDrills->contains($drill));
        $this->assertTrue($plan->safetyDrills->contains($drill));
        $this->assertTrue($creator->createdSafetyDrills->contains($drill));
        $this->assertTrue($drill->tasks->contains($task));
        $this->assertTrue($task->events->contains($event));
    }

    public function test_drill_reference_is_unique(): void
    {
        [$area, $plan, $creator] = $this->drillContext();
        SafetyDrill::factory()->for($area)->for($plan)->for($creator, 'creator')->create([
            'reference' => 'DRL-0001',
        ]);

        $this->expectException(QueryException::class);
        SafetyDrill::factory()->for($area)->for($plan)->for($creator, 'creator')->create([
            'reference' => 'DRL-0001',
        ]);
    }

    public function test_an_alert_event_can_belong_to_only_one_drill(): void
    {
        [$area, $plan, $creator] = $this->drillContext();
        $alert = $this->alertForArea($area);
        SafetyDrill::factory()->for($area)->for($plan)->for($creator, 'creator')->create([
            'alert_event_id' => $alert->id,
        ]);

        $this->expectException(QueryException::class);
        SafetyDrill::factory()->for($area)->for($plan)->for($creator, 'creator')->create([
            'alert_event_id' => $alert->id,
        ]);
    }

    public function test_alert_deletion_unlinks_a_drill_while_area_deletion_is_restricted(): void
    {
        [$area, $plan, $creator] = $this->drillContext();
        $alert = $this->alertForArea($area);
        $drill = SafetyDrill::factory()->for($area)->for($plan)->for($creator, 'creator')->create([
            'alert_event_id' => $alert->id,
        ]);

        $alert->delete();
        $this->assertNull($drill->fresh()->alert_event_id);

        $this->expectException(QueryException::class);
        $area->delete();
    }

    /** @return array{Area, FloorPlan, User} */
    private function drillContext(): array
    {
        $creator = User::factory()->create(['user_status' => 'Active']);
        $area = Area::query()->create([
            'code' => fake()->unique()->bothify('LAB-###'),
            'name' => 'Main Laboratory',
            'area_type' => 'Laboratory',
        ]);
        $plan = FloorPlan::query()->create([
            'area_id' => $area->id,
            'name' => 'Main Laboratory Plan',
            'location' => 'Main Laboratory',
            'scan_source' => 'manual',
            'created_by' => $creator->id,
        ]);

        return [$area, $plan, $creator];
    }

    private function alertForArea(Area $area): AlertEvent
    {
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'node_code' => fake()->unique()->bothify('NODE-###'),
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        return AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Smoke',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => now(),
        ]);
    }
}
