<?php

namespace Tests\Unit;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SafetyDrillTaskEvent;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\IncidentReplayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class IncidentReplayServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_builds_complete_ordered_replay_from_retained_evidence(): void
    {
        Carbon::setTestNow('2026-10-01 10:10:00');
        [$area, $plan, $zone, $node] = $this->scenario();
        $triggeredAt = Carbon::parse('2026-10-01 10:00:00');
        $node->readings()->create([
            'temperature' => 25,
            'humidity' => 55,
            'smoke_level' => 100,
            'flame_detected' => false,
            'recorded_at' => $triggeredAt->copy()->subSeconds(30),
            'source' => 'simulation',
        ]);
        $node->readings()->create([
            'temperature' => 35,
            'humidity' => 56,
            'smoke_level' => 250,
            'flame_detected' => false,
            'recorded_at' => $triggeredAt->copy()->subSeconds(10),
            'source' => 'simulation',
        ]);
        $triggerReading = $node->readings()->create([
            'temperature' => 48,
            'humidity' => 57,
            'smoke_level' => 510,
            'flame_detected' => true,
            'recorded_at' => $triggeredAt,
            'source' => 'simulation',
        ]);
        $resolver = User::factory()->create(['full_name' => 'Resolution Officer']);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'sensor_reading_id' => $triggerReading->id,
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400, 'flame_threshold' => true],
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'Resolved',
            'source' => 'simulation',
            'triggered_at' => $triggeredAt,
            'resolved_at' => $triggeredAt->copy()->addMinute(),
            'resolved_by' => $resolver->id,
            'resolution_type' => 'Resolved',
            'resolution_remarks' => 'Area inspected and cleared.',
        ]);
        $asset = Asset::query()->create([
            'node_id' => $node->id,
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zone->id,
            'asset_name' => 'Chemical Cabinet',
            'asset_type' => 'Chemical',
            'location' => 'Main Laboratory',
            'estimated_value' => 2000,
            'asset_status' => 'Active',
        ]);
        $alert->assetSnapshots()->create($asset->only([
            'asset_name', 'asset_type', 'location', 'estimated_value', 'asset_status',
        ]) + ['asset_id' => $asset->id]);
        $alert->notifications()->create([
            'message_status' => 'sent',
            'attempt_count' => 1,
            'sent_at' => $triggeredAt->copy()->addSeconds(2),
        ]);
        $alert->notifications()->create([
            'message_status' => 'failed',
            'attempt_count' => 1,
            'last_error' => 'Push gateway unavailable',
            'sent_at' => $triggeredAt->copy()->addSeconds(3),
        ]);
        SensorHealthEvent::query()->create([
            'node_id' => $node->id,
            'from_status' => 'Online',
            'to_status' => 'Delayed',
            'reason' => 'Late heartbeat',
            'observed_at' => $triggeredAt->copy()->addSeconds(10),
        ]);
        $responder = User::factory()->create(['full_name' => 'Duty Personnel']);
        $alert->acknowledgements()->create([
            'user_id' => $responder->id,
            'remarks' => 'Inspection started.',
            'acknowledged_at' => $triggeredAt->copy()->addSeconds(20),
        ]);

        $replay = app(IncidentReplayService::class)->forAlert($area, $plan, $alert);

        $this->assertSame($alert->id, $replay['alert']['id']);
        $this->assertSame('simulation', $replay['alert']['source']);
        $this->assertSame(
            ['pre_trigger', 'trigger', 'notification', 'health', 'acknowledgement', 'resolution'],
            array_values(array_unique(array_column($replay['events'], 'type'))),
        );
        $this->assertSame('48.0 C exceeds 45.0 C', $replay['explanation']['conditions'][0]);
        $this->assertSame('alert_snapshot', $replay['affected_assets']['source']);
        $this->assertSame('Duty Personnel', collect($replay['events'])->firstWhere('type', 'acknowledgement')['payload']['actor']);
        $this->assertCount(3, $replay['samples']);
        $this->assertSame([], $replay['missing_evidence']);
    }

    public function test_orders_equal_timestamps_and_reports_missing_evidence_without_unbounded_samples(): void
    {
        Carbon::setTestNow('2026-10-01 12:00:00');
        [$area, , , $node] = $this->scenario(false);
        $triggeredAt = Carbon::parse('2026-10-01 10:00:00');
        $node->readings()->create([
            'temperature' => 20,
            'humidity' => 50,
            'smoke_level' => 50,
            'flame_detected' => false,
            'recorded_at' => $triggeredAt->copy()->addMinutes(10),
            'source' => 'physical',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'Acknowledged',
            'source' => 'physical',
            'triggered_at' => $triggeredAt,
        ]);
        $alert->notifications()->create([
            'message_status' => 'failed',
            'attempt_count' => 1,
            'sent_at' => $triggeredAt,
        ]);
        SensorHealthEvent::query()->create([
            'node_id' => $node->id,
            'from_status' => 'Online',
            'to_status' => 'Offline',
            'reason' => 'Heartbeat missed',
            'observed_at' => $triggeredAt,
        ]);
        $responder = User::factory()->create(['full_name' => 'Duty Personnel']);
        $alert->acknowledgements()->create([
            'user_id' => $responder->id,
            'acknowledged_at' => $triggeredAt,
        ]);

        $replay = app(IncidentReplayService::class)->forAlert($area, null, $alert->fresh());

        $this->assertSame(
            ['trigger', 'notification', 'health', 'acknowledgement'],
            array_column($replay['events'], 'type'),
        );
        $this->assertSame('Duty Personnel', collect($replay['events'])->firstWhere('type', 'acknowledgement')['payload']['actor']);
        $this->assertSame([], $replay['samples']);
        $this->assertNull($replay['plan']);
        $this->assertEqualsCanonicalizing([
            'Floor plan unavailable',
            'Incident zone was not configured',
            'Trigger reading unavailable',
            'Pre-trigger samples unavailable',
            'Resolution evidence unavailable',
        ], $replay['missing_evidence']);
        $this->assertSame('Trigger reading unavailable; threshold comparison cannot be reconstructed.', $replay['explanation']['summary']);
    }

    public function test_uses_safe_actor_fallback_when_the_resolver_is_deleted(): void
    {
        Carbon::setTestNow('2026-10-01 10:10:00');
        [$area, $plan, , $node] = $this->scenario();
        $resolver = User::factory()->create(['full_name' => 'Former Resolver']);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Flame Detected',
            'severity_level' => 'Critical',
            'alert_status' => 'Resolved',
            'triggered_at' => now()->subMinute(),
            'resolved_at' => now(),
            'resolved_by' => $resolver->id,
            'resolution_type' => 'Resolved',
        ]);
        $resolver->delete();

        $replay = app(IncidentReplayService::class)->forAlert($area, $plan, $alert->fresh());

        $this->assertSame(
            'Former or unavailable user',
            collect($replay['events'])->firstWhere('type', 'resolution')['payload']['actor'],
        );
    }

    public function test_merges_linked_drill_identity_task_events_resolution_and_stored_score(): void
    {
        Carbon::setTestNow('2026-10-01 10:10:00');
        [$area, $plan, , $node] = $this->scenario();
        $triggeredAt = Carbon::parse('2026-10-01 10:00:00');
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'Resolved',
            'source' => 'simulation',
            'triggered_at' => $triggeredAt,
            'resolved_at' => $triggeredAt->copy()->addSeconds(80),
        ]);
        $drill = SafetyDrill::factory()->create([
            'area_id' => $area->id,
            'floor_plan_id' => $plan->id,
            'alert_event_id' => $alert->id,
            'reference' => 'DRL-0042',
            'status' => SafetyDrill::STATUS_COMPLETED,
            'source' => SafetyDrill::SOURCE_SIMULATION,
            'started_at' => $triggeredAt,
            'completed_at' => $triggeredAt->copy()->addSeconds(75),
            'resolution_outcome' => 'Scenario contained',
            'resolution_remarks' => 'Evidence reviewed.',
            'demo_rating' => 87,
            'scorecard_snapshot' => ['total' => 87, 'label' => 'Stored score'],
        ]);
        $task = SafetyDrillTask::factory()->for($drill, 'drill')->create(['title' => 'Inspect simulated sensor']);
        foreach ([
            [SafetyDrillTask::STATUS_ASSIGNED, 5],
            [SafetyDrillTask::STATUS_IN_PROGRESS, 20],
            [SafetyDrillTask::STATUS_COMPLETED, 50],
        ] as [$status, $seconds]) {
            SafetyDrillTaskEvent::factory()->create([
                'safety_drill_id' => $drill->id,
                'safety_drill_task_id' => $task->id,
                'new_status' => $status,
                'occurred_at' => $triggeredAt->copy()->addSeconds($seconds),
            ]);
        }

        $replay = app(IncidentReplayService::class)->forAlert($area, $plan, $alert->fresh());

        $this->assertSame($alert->id, $replay['alert']['id']);
        $this->assertSame('ALT-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT), $replay['alert']['reference']);
        $this->assertSame('DRL-0042', $replay['drill']['reference']);
        $this->assertSame('simulation', $replay['drill']['source']);
        $this->assertSame(87, $replay['drill']['scorecard_snapshot']['total']);
        $this->assertSame('Scenario contained', $replay['drill']['resolution_outcome']);
        $this->assertSame(
            ['drill_started', 'trigger', 'task_assigned', 'task_started', 'task_completed', 'drill_completed', 'demo_rating_generated', 'resolution'],
            array_column($replay['events'], 'type'),
        );
    }

    private function scenario(bool $zoned = true): array
    {
        $area = Area::query()->create([
            'code' => 'LAB-01',
            'name' => 'Main Laboratory',
            'area_type' => 'Laboratory',
            'status' => 'Active',
        ]);
        $plan = $area->floorPlans()->create([
            'name' => 'Main Plan',
            'location' => $area->name,
            'scan_source' => 'manual',
            'status' => 'Published',
        ]);
        $zone = $plan->zones()->create([
            'name' => 'Chemical Workbench',
            'baseline_risk_level' => 'High',
            'polygon' => [[0.1, 0.1], [0.4, 0.1], [0.3, 0.4]],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zoned ? $zone->id : null,
            'node_code' => 'NODE-001',
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        return [$area, $plan, $zone, $node];
    }
}
