<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\DemoSimulationService;
use App\Services\SafetyDrillService;
use App\Services\SafetyDrillTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SafetyDrillStartTest extends TestCase
{
    use RefreshDatabase;

    /** @param array<string, mixed>|null $expectedReading */
    #[DataProvider('scenarios')]
    public function test_all_four_scenarios_create_one_authoritative_simulation_alert(
        string $scenario,
        string $expectedAlertType,
        string $expectedSeverity,
        ?array $expectedReading,
    ): void {
        [$drill, $actor, $node] = $this->readyDrill($scenario, strtoupper(substr($scenario, 0, 3)));
        $beforeNode = [
            'node_status' => $node->node_status,
            'health_status' => $node->health_status,
            'last_seen_at' => $node->last_seen_at?->toDateTimeString(),
            'last_heartbeat_at' => $node->last_heartbeat_at?->toDateTimeString(),
        ];

        $running = app(SafetyDrillService::class)->start($drill, $actor, false);

        $this->assertSame(SafetyDrill::STATUS_RUNNING, $running->status);
        $this->assertSame($actor->id, $running->started_by);
        $this->assertNotNull($running->started_at);
        $this->assertNotNull($running->alert_event_id);
        $this->assertSame($running->alert_event_id, $running->alertEvent->id);
        $this->assertSame($expectedAlertType, $running->alertEvent->alert_type);
        $this->assertSame($expectedSeverity, $running->alertEvent->severity_level);
        $this->assertSame('simulation', $running->alertEvent->source);
        $this->assertSame($running->reference, $running->scenario_snapshot['drill_reference']);
        $this->assertSame($node->id, $running->scenario_snapshot['target_sensor']['id']);
        $this->assertSame('40.00', $running->scenario_snapshot['thresholds']['temperature_threshold']);
        $this->assertSame(400, $running->scenario_snapshot['thresholds']['smoke_threshold']);
        $this->assertSame(1, $running->training_profile_snapshot['version']);
        $this->assertCount(5, $running->tasks);
        $this->assertCount(5, $running->scenario_snapshot['assignments']);
        $this->assertDatabaseCount('alert_events', 1);

        $reading = $running->alertEvent->triggerReading;
        if ($expectedReading === null) {
            $this->assertNull($reading);
            $this->assertDatabaseCount('sensor_readings', 0);
        } else {
            $this->assertNotNull($reading);
            $this->assertSame('simulation', $reading->source);
            foreach ($expectedReading as $field => $value) {
                $this->assertEquals($value, $reading->{$field});
            }
        }
        $freshNode = $node->fresh();
        $this->assertSame($beforeNode, [
            'node_status' => $freshNode->node_status,
            'health_status' => $freshNode->health_status,
            'last_seen_at' => $freshNode->last_seen_at?->toDateTimeString(),
            'last_heartbeat_at' => $freshNode->last_heartbeat_at?->toDateTimeString(),
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'safety_drill.started',
            'subject_id' => $drill->id,
        ]);
    }

    public static function scenarios(): array
    {
        return [
            'high temperature' => [
                SafetyDrill::SCENARIO_HIGH_TEMPERATURE,
                'High Temperature',
                'High',
                ['temperature' => '55.00', 'smoke_level' => 180, 'flame_detected' => false],
            ],
            'high smoke' => [
                SafetyDrill::SCENARIO_HIGH_SMOKE,
                'High Smoke Level',
                'High',
                ['temperature' => '30.00', 'smoke_level' => 550, 'flame_detected' => false],
            ],
            'flame detected' => [
                SafetyDrill::SCENARIO_FLAME_DETECTED,
                'Flame Detected',
                'Critical',
                ['temperature' => '60.00', 'smoke_level' => 650, 'flame_detected' => true],
            ],
            'sensor offline' => [
                SafetyDrill::SCENARIO_SENSOR_OFFLINE,
                'Sensor Offline',
                'High',
                null,
            ],
        ];
    }

    public function test_only_one_drill_can_be_running_in_an_area(): void
    {
        [$first, $actor] = $this->readyDrill(SafetyDrill::SCENARIO_HIGH_TEMPERATURE, 'ONE');
        $service = app(SafetyDrillService::class);
        $second = $service->create([
            'area_id' => $first->area_id,
            'floor_plan_id' => $first->floor_plan_id,
            'scenario' => SafetyDrill::SCENARIO_HIGH_SMOKE,
            'assignments' => $this->assignments(SafetyDrill::SCENARIO_HIGH_SMOKE, $first->tasks->first()->assignee),
            'scenario_inputs' => ['sensor_node_id' => $first->scenario_snapshot['inputs']['sensor_node_id']],
        ], $actor);
        $second = $service->markReady($second, $actor);
        $service->start($first, $actor, false);

        $this->expectValidationError('area_id', fn () => $service->start($second, $actor, false));

        $this->assertSame(SafetyDrill::STATUS_READY, $second->fresh()->status);
        $this->assertDatabaseCount('alert_events', 1);
    }

    public function test_start_rejects_a_responder_who_became_inactive_after_readiness(): void
    {
        [$drill, $actor] = $this->readyDrill(SafetyDrill::SCENARIO_HIGH_SMOKE, 'INACTIVE');
        $drill->tasks()->firstOrFail()->assignee->update(['user_status' => 'Inactive']);

        $this->expectValidationError('tasks', fn () => app(SafetyDrillService::class)->start($drill, $actor, false));

        $this->assertSame(SafetyDrill::STATUS_READY, $drill->fresh()->status);
        $this->assertDatabaseCount('alert_events', 0);
    }

    public function test_start_rolls_back_when_simulation_alert_creation_fails(): void
    {
        [$drill, $actor] = $this->readyDrill(SafetyDrill::SCENARIO_FLAME_DETECTED, 'ROLL');
        $simulator = Mockery::mock(DemoSimulationService::class);
        $simulator->shouldReceive('runDrillScenario')->once()->andThrow(new RuntimeException('Alert creation failed.'));
        $this->app->instance(DemoSimulationService::class, $simulator);

        try {
            app(SafetyDrillService::class)->start($drill, $actor, false);
            $this->fail('Expected the simulator failure to be rethrown.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Alert creation failed.', $exception->getMessage());
        }

        $drill->refresh();
        $this->assertSame(SafetyDrill::STATUS_READY, $drill->status);
        $this->assertNull($drill->alert_event_id);
        $this->assertNull($drill->started_at);
        $this->assertDatabaseCount('alert_events', 0);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'safety_drill.started']);
    }

    public function test_telegram_failure_is_evidence_and_does_not_corrupt_the_running_drill(): void
    {
        [$drill, $actor] = $this->readyDrill(SafetyDrill::SCENARIO_HIGH_TEMPERATURE, 'TG');
        config([
            'services.telegram.bot_token' => 'test-token',
            'services.telegram.chat_id' => '12345',
        ]);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false], 500)]);

        $running = app(SafetyDrillService::class)->start($drill, $actor, true);

        $this->assertSame(SafetyDrill::STATUS_RUNNING, $running->status);
        $this->assertNotNull($running->alert_event_id);
        $this->assertDatabaseCount('alert_events', 1);
        $this->assertDatabaseCount('sensor_readings', 1);
        $this->assertDatabaseHas('notification_logs', [
            'alert_id' => $running->alert_event_id,
            'message_status' => 'failed',
        ]);
    }

    /** @return array{SafetyDrill, User, SensorNode} */
    private function readyDrill(string $scenario, string $suffix): array
    {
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
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'polygon' => [[0.1, 0.1], [0.45, 0.1], [0.45, 0.45]],
        ]);
        $plan->zones()->create([
            'name' => 'Exit',
            'zone_type' => FloorPlanZone::TYPE_EXIT,
            'polygon' => [[0.55, 0.55], [0.9, 0.55], [0.9, 0.9]],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'map_x' => 0.2,
            'map_y' => 0.2,
            'node_code' => 'NODE-'.$suffix,
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
            'health_status' => 'Healthy',
            'last_seen_at' => now()->subMinute(),
            'last_heartbeat_at' => now()->subMinute(),
        ]);
        $actor = $this->userWithPermissions(['drill.manage']);
        $responder = $this->userWithPermissions(['drill.respond']);
        $service = app(SafetyDrillService::class);
        $drill = $service->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'scenario' => $scenario,
            'assignments' => $this->assignments($scenario, $responder),
            'scenario_inputs' => ['sensor_node_id' => $node->id],
            'training_profile_snapshot' => [
                'version' => 1,
                'acknowledgement_target_seconds' => 60,
                'response_start_target_seconds' => 120,
            ],
        ], $actor);

        return [$service->markReady($drill, $actor), $actor, $node];
    }

    /** @return array<string, int> */
    private function assignments(string $scenario, User $user): array
    {
        return collect(app(SafetyDrillTemplateService::class)->templates()[$scenario]['tasks'])
            ->mapWithKeys(fn (array $task): array => [$task['code'] => $user->id])
            ->all();
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Drill '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }

    private function expectValidationError(string $key, callable $callback): void
    {
        try {
            $callback();
            $this->fail("Expected validation error for {$key}.");
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($key, $exception->errors());
        }
    }
}
