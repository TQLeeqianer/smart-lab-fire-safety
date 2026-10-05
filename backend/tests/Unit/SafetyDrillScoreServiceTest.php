<?php

namespace Tests\Unit;

use App\Models\AlertEvent;
use App\Models\SafetyDrill;
use App\Models\SafetyDrillTask;
use App\Models\SafetyDrillTaskEvent;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\SafetyDrillScoreService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SafetyDrillScoreServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_evidence_at_exact_targets_scores_100(): void
    {
        [$drill, $alert, $user, $tasks] = $this->drillWithTasks(2, 2);
        $alert->acknowledgements()->create([
            'user_id' => $user->id,
            'acknowledged_at' => $alert->triggered_at->copy()->addSeconds(60),
        ]);
        SafetyDrillTaskEvent::factory()->create([
            'safety_drill_id' => $drill->id,
            'safety_drill_task_id' => $tasks[0]->id,
            'new_status' => SafetyDrillTask::STATUS_IN_PROGRESS,
            'occurred_at' => $drill->started_at->copy()->addSeconds(120),
        ]);
        $alert->notifications()->create(['message_status' => 'sent', 'sent_at' => $drill->started_at->copy()->addSeconds(5)]);

        $score = app(SafetyDrillScoreService::class)->calculate($drill->fresh());

        $this->assertSame(100, $score['total']);
        $this->assertSame('Training metric — not a safety certification', $score['label']);
        $this->assertSame([25, 20, 35, 10, 10], collect($score['dimensions'])->pluck('points')->all());
        $this->assertSame('ACK-1', $score['dimensions'][0]['evidence_reference']);
    }

    public function test_late_missing_and_fractional_evidence_receives_no_hidden_credit(): void
    {
        [$drill, $alert, $user, $tasks] = $this->drillWithTasks(3, 1, remarks: null);
        $alert->acknowledgements()->create([
            'user_id' => $user->id,
            'acknowledged_at' => $alert->triggered_at->copy()->addSeconds(61),
        ]);
        SafetyDrillTaskEvent::factory()->create([
            'safety_drill_id' => $drill->id,
            'safety_drill_task_id' => $tasks[0]->id,
            'new_status' => SafetyDrillTask::STATUS_IN_PROGRESS,
            'occurred_at' => $drill->started_at->copy()->addSeconds(121),
        ]);
        $alert->notifications()->create(['message_status' => 'failed']);

        $score = app(SafetyDrillScoreService::class)->calculate($drill->fresh());
        $dimensions = collect($score['dimensions'])->keyBy('key');

        $this->assertSame(12, $score['total']);
        $this->assertSame(0, $dimensions['acknowledgement']['points']);
        $this->assertSame(0, $dimensions['response_started']['points']);
        $this->assertSame(12, $dimensions['required_tasks']['points']);
        $this->assertSame(0, $dimensions['notification_delivery']['points']);
        $this->assertSame(0, $dimensions['resolution_evidence']['points']);
        $this->assertNotSame('', $dimensions['resolution_evidence']['gap']);
    }

    public function test_missing_acknowledgement_and_task_start_are_explicit_gaps(): void
    {
        [$drill] = $this->drillWithTasks(1, 1);

        $score = app(SafetyDrillScoreService::class)->calculate($drill->fresh());
        $dimensions = collect($score['dimensions'])->keyBy('key');

        $this->assertNull($dimensions['acknowledgement']['actual']);
        $this->assertSame(0, $dimensions['acknowledgement']['points']);
        $this->assertStringContainsString('No acknowledgement', $dimensions['acknowledgement']['gap']);
        $this->assertNull($dimensions['response_started']['actual']);
        $this->assertSame(0, $dimensions['response_started']['points']);
        $this->assertStringContainsString('No required task', $dimensions['response_started']['gap']);
    }

    /** @return array{SafetyDrill, AlertEvent, User, list<SafetyDrillTask>} */
    private function drillWithTasks(int $required, int $completed, ?string $remarks = 'Evidence reviewed.'): array
    {
        $startedAt = Carbon::parse('2026-10-05 09:00:00', config('app.operational_timezone'));
        $drill = SafetyDrill::factory()->create([
            'status' => SafetyDrill::STATUS_RUNNING,
            'started_at' => $startedAt,
            'training_profile_snapshot' => [
                'version' => 3,
                'acknowledgement_target_seconds' => 60,
                'response_start_target_seconds' => 120,
            ],
            'resolution_outcome' => 'Scenario contained',
            'resolution_remarks' => $remarks,
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $drill->area_id,
            'node_code' => 'NODE-SCORE-'.$drill->id,
            'location' => 'Score Lab',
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
            'triggered_at' => $startedAt,
        ]);
        $drill->update(['alert_event_id' => $alert->id]);
        $user = User::factory()->create();
        $tasks = [];
        for ($index = 1; $index <= $required; $index++) {
            $tasks[] = SafetyDrillTask::factory()->for($drill, 'drill')->create([
                'sequence' => $index,
                'code' => 'SCORE-'.$index,
                'required' => true,
                'status' => $index <= $completed ? SafetyDrillTask::STATUS_COMPLETED : SafetyDrillTask::STATUS_SKIPPED,
            ]);
        }

        return [$drill->fresh(), $alert, $user, $tasks];
    }
}
