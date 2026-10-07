<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SafetyDrillCommandCentreTest extends TestCase
{
    use RefreshDatabase;

    public function test_drill_query_renders_twin_first_identity_mission_rail_and_compact_status_strip(): void
    {
        [$viewer, $area, $drill, $responder] = $this->scenario();

        $response = $this->actingAs($viewer)->get(
            route('admin.areas.twin', $area).'?presentation=1&drill='.$drill->id
        )->assertOk()
            ->assertSee('DRILL')
            ->assertSee('SIMULATION')
            ->assertSee($drill->reference)
            ->assertSee('ALT-'.str_pad((string) $drill->alert_event_id, 4, '0', STR_PAD_LEFT))
            ->assertSee('Mission tasks')
            ->assertSee('2 / 3 required')
            ->assertSee('1 unresolved')
            ->assertSee($responder->full_name)
            ->assertSee('Delivery unavailable')
            ->assertSee('data-command-stage', false)
            ->assertSee('data-drill-mission-rail', false)
            ->assertSee('data-drill-status-strip', false);

        $html = $response->getContent();
        $this->assertLessThan(
            strpos($html, 'data-drill-mission-rail'),
            strpos($html, 'data-command-stage'),
            'The Digital Twin stage must remain before the drill rail in document order.',
        );
        $this->assertLessThan(strpos($html, 'Task two'), strpos($html, 'Task one'));
        $this->assertLessThan(strpos($html, 'Task three'), strpos($html, 'Task two'));
    }

    public function test_drill_query_requires_drill_view_permission(): void
    {
        [, $area, $drill] = $this->scenario();
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        $this->actingAs($viewer)
            ->get(route('admin.areas.twin', $area).'?presentation=1&drill='.$drill->id)
            ->assertForbidden();
    }

    public function test_drill_from_another_area_is_not_exposed(): void
    {
        [$viewer, $area] = $this->scenario();
        [, , $otherDrill] = $this->scenario('OTHER');

        $this->actingAs($viewer)
            ->get(route('admin.areas.twin', $area).'?presentation=1&drill='.$otherDrill->id)
            ->assertNotFound();
    }

    public function test_presentation_without_drill_keeps_existing_incident_command_centre(): void
    {
        [$viewer, $area] = $this->scenario();

        $this->actingAs($viewer)
            ->get(route('admin.areas.twin', $area).'?presentation=1')
            ->assertOk()
            ->assertSee('Incident Command Centre')
            ->assertDontSee('data-drill-mission-rail', false);
    }

    public function test_command_centre_probes_laravel_reachability_before_enabling_mutations(): void
    {
        $script = file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString("fetch('/up'", $script);
        $this->assertStringContainsString('commandServerReachable', $script);
        $this->assertStringContainsString('startCommandConnectivityMonitor', $script);
    }

    /** @return array{User, Area, SafetyDrill, User} */
    private function scenario(string $suffix = 'MAIN'): array
    {
        $viewer = $this->userWithPermissions(['admin.access', 'dashboard.view', 'drill.view']);
        $responder = $this->userWithPermissions(['drill.respond'], 'Responder '.$suffix);
        $area = Area::query()->create([
            'code' => 'LAB-'.$suffix,
            'name' => 'Laboratory '.$suffix,
            'area_type' => 'Laboratory',
        ]);
        $plan = $area->floorPlans()->create([
            'name' => 'Plan '.$suffix,
            'location' => $area->name,
            'image_path' => 'floor-plans/'.$suffix.'.png',
            'scan_source' => 'manual',
            'status' => 'Published',
        ]);
        $zone = $plan->zones()->create([
            'name' => 'Operational Zone',
            'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5]],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'map_x' => 0.25,
            'map_y' => 0.25,
            'node_code' => 'NODE-'.$suffix,
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $reading = $node->readings()->create([
            'temperature' => 55,
            'humidity' => 55,
            'smoke_level' => 180,
            'flame_detected' => false,
            'recorded_at' => now()->subMinute(),
            'source' => 'simulation',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'sensor_reading_id' => $reading->id,
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400],
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => now()->subMinute(),
        ]);
        $drill = SafetyDrill::factory()->create([
            'reference' => 'DRL-'.str_pad((string) (SafetyDrill::query()->count() + 1), 4, '0', STR_PAD_LEFT),
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'alert_event_id' => $alert->id,
            'status' => SafetyDrill::STATUS_RUNNING,
            'scenario' => SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
            'started_at' => now()->subSeconds(82),
        ]);
        foreach ([
            [1, 'Task one', SafetyDrillTask::STATUS_COMPLETED],
            [2, 'Task two', SafetyDrillTask::STATUS_SKIPPED],
            [3, 'Task three', SafetyDrillTask::STATUS_IN_PROGRESS],
        ] as [$sequence, $title, $status]) {
            SafetyDrillTask::factory()->for($drill, 'drill')->create([
                'sequence' => $sequence,
                'code' => 'TASK-'.$sequence,
                'title' => $title,
                'required' => true,
                'assigned_to' => $responder->id,
                'status' => $status,
            ]);
        }

        return [$viewer, $area, $drill, $responder];
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions, ?string $name = null): User
    {
        $role = Role::query()->create(['role_name' => 'Role '.uniqid()]);
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission]));
        }

        return User::factory()->create([
            'role_id' => $role->id,
            'user_status' => 'Active',
            'full_name' => $name ?? 'Command Viewer',
        ]);
    }
}
