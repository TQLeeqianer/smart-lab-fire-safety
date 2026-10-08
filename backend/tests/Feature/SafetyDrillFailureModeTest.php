<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\DemoSimulationService;
use App\Services\SafetyDrillPresentationService;
use App\Services\SafetyDrillScoreService;
use App\Services\SafetyDrillService;
use App\Services\SafetyDrillTemplateService;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class SafetyDrillFailureModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_telegram_exception_becomes_failed_evidence_without_corrupting_drill(): void
    {
        [$drill, $actor] = $this->readyDrill('TELEGRAM');
        $telegram = Mockery::mock(TelegramNotificationService::class);
        $telegram->shouldReceive('send')->once()->andThrow(new RuntimeException('Telegram unavailable.'));
        $this->app->instance(TelegramNotificationService::class, $telegram);

        $running = app(SafetyDrillService::class)->start($drill, $actor, true);

        $this->assertSame(SafetyDrill::STATUS_RUNNING, $running->status);
        $this->assertDatabaseCount('alert_events', 1);
        $this->assertDatabaseHas('notification_logs', [
            'alert_id' => $running->alert_event_id,
            'message_status' => 'failed',
            'last_error' => 'Telegram unavailable.',
        ]);
    }

    #[DataProvider('deliveryCases')]
    public function test_delivery_states_never_fabricate_success(array $statuses, string $expectedStatus, int $expectedPoints): void
    {
        $node = $this->standaloneNode('DELIVERY');
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => now(),
        ]);
        foreach ($statuses as $status) {
            $alert->notifications()->create([
                'message_status' => $status,
                'sent_at' => $status === 'sent' ? now() : null,
                'last_error' => $status === 'failed' ? 'Delivery failed.' : null,
            ]);
        }
        $drill = SafetyDrill::factory()->create([
            'area_id' => $node->area_id,
            'alert_event_id' => $alert->id,
            'status' => SafetyDrill::STATUS_RUNNING,
            'started_at' => now(),
        ]);

        $presentation = app(SafetyDrillPresentationService::class)->forDrill($drill);
        $score = app(SafetyDrillScoreService::class)->calculate($drill);
        $delivery = collect($score['dimensions'])->firstWhere('key', 'notification_delivery');

        $this->assertSame($expectedStatus, $presentation['delivery']['status']);
        $this->assertSame($expectedPoints, $delivery['points']);
        if ($expectedPoints === 0) {
            $this->assertNull($delivery['actual']);
            $this->assertNotNull($delivery['gap']);
        }
    }

    public static function deliveryCases(): array
    {
        return [
            'not configured' => [[], 'Unavailable', 0],
            'all failed' => [['failed', 'failed'], 'Unavailable', 0],
            'partial success' => [['failed', 'sent'], 'Sent', 10],
        ];
    }

    public function test_score_exception_rolls_completion_back_to_running(): void
    {
        $actor = $this->userWithPermissions(['drill.manage']);
        $drill = SafetyDrill::factory()->create([
            'status' => SafetyDrill::STATUS_RUNNING,
            'started_at' => now()->subMinute(),
        ]);
        SafetyDrillTask::factory()->for($drill, 'drill')->create([
            'required' => true,
            'status' => SafetyDrillTask::STATUS_COMPLETED,
        ]);
        $score = Mockery::mock(SafetyDrillScoreService::class);
        $score->shouldReceive('calculate')->once()->andThrow(new RuntimeException('Score generation failed.'));
        $this->app->instance(SafetyDrillScoreService::class, $score);

        try {
            app(SafetyDrillService::class)->complete($drill, 'Contained', 'Reviewed.', $actor);
            $this->fail('Expected score generation to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Score generation failed.', $exception->getMessage());
        }

        $fresh = $drill->fresh();
        $this->assertSame(SafetyDrill::STATUS_RUNNING, $fresh->status);
        $this->assertNull($fresh->completed_at);
        $this->assertNull($fresh->scorecard_snapshot);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'safety_drill.completed']);
    }

    public function test_start_can_retry_after_rollback_without_duplicate_evidence(): void
    {
        [$drill, $actor] = $this->readyDrill('RETRY');
        $realSimulator = app(DemoSimulationService::class);
        $simulator = Mockery::mock(DemoSimulationService::class);
        $simulator->shouldReceive('runDrillScenario')->once()->andThrow(new RuntimeException('Transient failure.'));
        $simulator->shouldReceive('runDrillScenario')->once()->andReturnUsing(
            fn (SafetyDrill $retryDrill, SensorNode $node, bool $send) => $realSimulator->runDrillScenario($retryDrill, $node, $send)
        );
        $this->app->instance(DemoSimulationService::class, $simulator);
        $service = app(SafetyDrillService::class);

        try {
            $service->start($drill, $actor, false);
            $this->fail('Expected first start attempt to fail.');
        } catch (RuntimeException) {
            $this->assertSame(SafetyDrill::STATUS_READY, $drill->fresh()->status);
        }
        $running = $service->start($drill->fresh(), $actor, false);

        $this->assertSame(SafetyDrill::STATUS_RUNNING, $running->status);
        $this->assertDatabaseCount('alert_events', 1);
        $this->assertDatabaseCount('safety_drill_task_events', 0);
        $this->assertSame(1, $this->activityCount('safety_drill.started', $drill->id));
    }

    private function activityCount(string $action, int $subjectId): int
    {
        return \DB::table('activity_logs')->where('action', $action)->where('subject_id', $subjectId)->count();
    }

    /** @return array{SafetyDrill, User, SensorNode} */
    private function readyDrill(string $suffix): array
    {
        $node = $this->standaloneNode($suffix, true);
        $plan = $node->floorPlanZone->floorPlan;
        $actor = $this->userWithPermissions(['drill.manage']);
        $responder = $this->userWithPermissions(['drill.respond']);
        $service = app(SafetyDrillService::class);
        $scenario = SafetyDrill::SCENARIO_HIGH_TEMPERATURE;
        $assignments = collect(app(SafetyDrillTemplateService::class)->templates()[$scenario]['tasks'])
            ->mapWithKeys(fn (array $task): array => [$task['code'] => $responder->id])
            ->all();
        $drill = $service->create([
            'area_id' => $node->area_id,
            'floor_plan_id' => $plan->id,
            'scenario' => $scenario,
            'assignments' => $assignments,
            'scenario_inputs' => ['sensor_node_id' => $node->id],
        ], $actor);

        return [$service->markReady($drill, $actor), $actor, $node];
    }

    private function standaloneNode(string $suffix, bool $withExit = false): SensorNode
    {
        $area = Area::query()->create(['code' => 'LAB-'.$suffix, 'name' => 'Lab '.$suffix, 'area_type' => 'Laboratory']);
        $plan = $area->floorPlans()->create(['name' => 'Plan '.$suffix, 'location' => $area->name, 'image_path' => 'floor-plans/'.$suffix.'.png', 'scan_source' => 'manual', 'status' => 'Published']);
        $zone = $plan->zones()->create(['name' => 'Operational', 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL, 'polygon' => [[.1, .1], [.45, .1], [.45, .45]]]);
        if ($withExit) {
            $plan->zones()->create(['name' => 'Exit', 'zone_type' => FloorPlanZone::TYPE_EXIT, 'polygon' => [[.55, .55], [.9, .55], [.9, .9]]]);
        }

        return SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'map_x' => .2,
            'map_y' => .2,
            'node_code' => 'NODE-'.$suffix,
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
            'health_status' => 'Online',
            'last_seen_at' => now(),
            'last_heartbeat_at' => now(),
        ])->load('floorPlanZone.floorPlan');
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Failure '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
