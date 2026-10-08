<?php

namespace Tests\Unit;

use App\Models\AlertEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\SafetyDrillPresentationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SafetyDrillPresentationServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_builds_stable_drill_identity_progress_responder_and_delivery_evidence(): void
    {
        Carbon::setTestNow('2026-10-05 10:01:22');
        $responder = $this->responder('Mandy Chua');
        $drill = SafetyDrill::factory()->create([
            'reference' => 'DRL-0001',
            'status' => SafetyDrill::STATUS_RUNNING,
            'started_at' => Carbon::parse('2026-10-05 10:00:00'),
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $drill->area_id,
            'node_code' => 'NODE-PRESENT',
            'location' => 'Presentation Lab',
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => Carbon::parse('2026-10-05 10:00:00'),
        ]);
        $drill->update(['alert_event_id' => $alert->id]);
        $alert->notifications()->create([
            'message_status' => 'failed',
            'last_error' => 'Telegram credentials are unavailable.',
        ]);
        foreach ([
            [1, 'ACK', SafetyDrillTask::STATUS_COMPLETED, true],
            [2, 'RESPOND', SafetyDrillTask::STATUS_SKIPPED, true],
            [3, 'CHECK', SafetyDrillTask::STATUS_IN_PROGRESS, true],
            [4, 'RECORD', SafetyDrillTask::STATUS_ASSIGNED, true],
            [5, 'OPTIONAL', SafetyDrillTask::STATUS_PENDING, false],
        ] as [$sequence, $code, $status, $required]) {
            SafetyDrillTask::factory()->for($drill, 'drill')->create([
                'sequence' => $sequence,
                'code' => $code,
                'title' => "Task {$sequence}",
                'required' => $required,
                'assigned_to' => $required ? $responder->id : null,
                'status' => $status,
                'started_at' => $status === SafetyDrillTask::STATUS_IN_PROGRESS ? now()->subSeconds(20) : null,
                'completed_at' => in_array($status, [SafetyDrillTask::STATUS_COMPLETED, SafetyDrillTask::STATUS_SKIPPED], true) ? now()->subSeconds(30) : null,
            ]);
        }

        $presentation = app(SafetyDrillPresentationService::class)->forDrill($drill->fresh());

        $this->assertSame('DRL-0001', $presentation['reference']);
        $this->assertSame($alert->id, $presentation['alert_id']);
        $this->assertSame('ALT-0001', $presentation['alert_reference']);
        $this->assertSame('DRILL', $presentation['kind_label']);
        $this->assertSame('SIMULATION', $presentation['source_label']);
        $this->assertSame(82, $presentation['elapsed_seconds']);
        $this->assertSame(['terminal' => 2, 'required' => 4], $presentation['progress']);
        $this->assertSame(2, $presentation['unresolved_count']);
        $this->assertSame(['Mandy Chua'], $presentation['responders']);
        $this->assertSame([1, 2, 3, 4, 5], collect($presentation['tasks'])->pluck('sequence')->all());
        $this->assertSame('Unavailable', $presentation['delivery']['status']);
        $this->assertNotNull($presentation['delivery']['evidence_id']);
        $this->assertSame('Telegram credentials are unavailable.', $presentation['delivery']['detail']);
    }

    public function test_missing_delivery_is_named_unavailable_without_invented_evidence(): void
    {
        $drill = SafetyDrill::factory()->create([
            'reference' => 'DRL-0002',
            'status' => SafetyDrill::STATUS_RUNNING,
            'started_at' => now()->subMinute(),
        ]);

        $presentation = app(SafetyDrillPresentationService::class)->forDrill($drill);

        $this->assertSame('Unavailable', $presentation['delivery']['status']);
        $this->assertNull($presentation['delivery']['evidence_id']);
        $this->assertSame('No delivery evidence was recorded.', $presentation['delivery']['detail']);
    }

    public function test_pending_delivery_is_unavailable_until_sent_evidence_exists(): void
    {
        $drill = SafetyDrill::factory()->create();
        $node = SensorNode::query()->create([
            'area_id' => $drill->area_id,
            'node_code' => 'NODE-PENDING',
            'location' => 'Pending Lab',
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'source' => 'simulation',
            'triggered_at' => now(),
        ]);
        $drill->update(['alert_event_id' => $alert->id]);
        $notification = $alert->notifications()->create(['message_status' => 'pending']);

        $presentation = app(SafetyDrillPresentationService::class)->forDrill($drill->fresh());

        $this->assertSame('Unavailable', $presentation['delivery']['status']);
        $this->assertSame($notification->id, $presentation['delivery']['evidence_id']);
        $this->assertSame('Delivery evidence recorded as Pending.', $presentation['delivery']['detail']);
    }

    private function responder(string $name): User
    {
        $role = Role::query()->create(['role_name' => 'Responder']);
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'drill.respond']));

        return User::factory()->create([
            'role_id' => $role->id,
            'user_status' => 'Active',
            'full_name' => $name,
        ]);
    }
}
