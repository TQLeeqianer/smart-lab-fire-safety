<?php

namespace Tests\Feature;

use App\Models\Area;
use App\Models\Building;
use App\Models\NotificationLog;
use App\Models\SafetyDrill;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AlertLifecycleService;
use App\Services\IncidentReplayService;
use App\Services\SafetyDrillService;
use App\Services\SafetyDrillTaskService;
use App\Services\SafetyDrillTemplateService;
use App\Services\TwinReadinessService;
use Database\Seeders\SafetyDrillStudioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SafetyDrillEndToEndTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeded_studio_runs_every_scenario_and_replays_completed_high_smoke_evidence(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-06 10:00:00', config('app.operational_timezone')));
        $this->seed();

        $counts = [
            'areas' => Area::query()->count(),
            'plans' => DB::table('floor_plans')->count(),
            'zones' => DB::table('floor_plan_zones')->count(),
            'sensors' => DB::table('sensor_nodes')->count(),
            'assets' => DB::table('assets')->count(),
        ];
        $this->seed(SafetyDrillStudioSeeder::class);
        $this->assertSame($counts, [
            'areas' => Area::query()->count(),
            'plans' => DB::table('floor_plans')->count(),
            'zones' => DB::table('floor_plan_zones')->count(),
            'sensors' => DB::table('sensor_nodes')->count(),
            'assets' => DB::table('assets')->count(),
        ]);
        $this->assertDatabaseCount('safety_drills', 0);

        $area = Area::query()->where('code', 'LAB-01')->firstOrFail();
        $plan = Building::query()->where('code', 'BLD-SCI')->firstOrFail()->floorPlans()->where('floor_label', 'Ground')->firstOrFail();
        $draftArea = Area::query()->where('code', 'LAB-BUILDER')->firstOrFail();
        $draftPlan = $draftArea->floorPlans()->where('status', 'Draft')->firstOrFail();
        $actor = User::query()->where('email', 'admin@smartlab.test')->firstOrFail();
        $responder = User::query()->where('email', 'duty@smartlab.test')->firstOrFail();

        $this->assertTrue(app(TwinReadinessService::class)->evaluate($area, $plan)['is_ready']);
        $this->assertFalse(app(TwinReadinessService::class)->evaluate($draftArea, $draftPlan)['is_ready']);
        $this->assertTrue($responder->hasPermission('drill.respond'));
        $this->assertDatabaseHas('duty_rosters', [
            'user_id' => $responder->id,
            'shift_date' => '2026-10-06',
            'roster_status' => 'Scheduled',
        ]);
        $this->assertSame([
            'version' => 1,
            'acknowledgement_target_seconds' => 60,
            'response_start_target_seconds' => 120,
        ], SystemSetting::settingValue('safety_drill_training_profile'));

        $service = app(SafetyDrillService::class);
        $completed = null;
        foreach (array_keys(app(SafetyDrillTemplateService::class)->templates()) as $scenario) {
            $drill = $service->create([
                'area_id' => $area->id,
                'floor_plan_id' => $plan->id,
                'scenario' => $scenario,
                'assignments' => $this->assignments($scenario, $responder),
            ], $actor);
            $running = $service->start($service->markReady($drill, $actor), $actor, false);

            $this->assertSame(SafetyDrill::STATUS_RUNNING, $running->status);
            $this->assertSame('simulation', $running->alertEvent->source);
            $this->assertSame($running->alert_event_id, $running->alertEvent->id);

            if ($scenario === SafetyDrill::SCENARIO_HIGH_SMOKE) {
                $completed = $this->completeHighSmoke($running, $actor, $responder);
            } else {
                $service->cancel($running, 'End-to-end scenario mapping verified.', $actor);
            }
        }

        $this->assertNotNull($completed);
        $this->assertSame(100, $completed->demo_rating);
        $this->assertSame(100, $completed->scorecard_snapshot['total']);
        $this->assertSame('Training metric — not a safety certification', $completed->scorecard_snapshot['label']);

        $replay = app(IncidentReplayService::class)->forAlert($area, $plan, $completed->alertEvent);
        $this->assertSame($completed->alert_event_id, $replay['alert']['id']);
        $this->assertSame('simulation', $replay['alert']['source']);
        $this->assertSame($completed->reference, $replay['drill']['reference']);
        $this->assertSame('Scenario contained', $replay['drill']['resolution_outcome']);
        $this->assertContains('task_started', array_column($replay['events'], 'type'));
        $this->assertContains('task_completed', array_column($replay['events'], 'type'));
        $this->assertContains('demo_rating_generated', array_column($replay['events'], 'type'));
        $this->assertContains('resolution', array_column($replay['events'], 'type'));
    }

    private function completeHighSmoke(SafetyDrill $drill, User $actor, User $responder): SafetyDrill
    {
        Carbon::setTestNow(now()->addSeconds(5));
        NotificationLog::query()->create([
            'alert_id' => $drill->alert_event_id,
            'user_id' => $responder->id,
            'telegram_chat_id' => 'demo-responder',
            'message_status' => 'sent',
            'attempt_count' => 1,
            'sent_at' => now(),
        ]);

        Carbon::setTestNow(now()->addSeconds(15));
        app(AlertLifecycleService::class)->acknowledge($drill->alertEvent, $responder, 'Simulation alert acknowledged.');

        $tasks = $drill->tasks()->orderBy('sequence')->get();
        foreach ($tasks as $index => $task) {
            Carbon::setTestNow(now()->addSeconds($index === 0 ? 10 : 1));
            $started = app(SafetyDrillTaskService::class)->transition($task, 'In Progress', $responder, null, 0);
            Carbon::setTestNow(now()->addSecond());
            app(SafetyDrillTaskService::class)->transition($started, 'Completed', $responder, 'Verified in the simulation.', 1);
        }

        Carbon::setTestNow(now()->addSeconds(10));
        app(AlertLifecycleService::class)->resolve($drill->alertEvent, $actor, 'Resolved', 'High smoke simulation contained.');
        Carbon::setTestNow(now()->addSecond());

        return app(SafetyDrillService::class)->complete(
            $drill,
            'Scenario contained',
            'All required evidence was reviewed and recorded.',
            $actor,
        );
    }

    /** @return array<string, int> */
    private function assignments(string $scenario, User $responder): array
    {
        return collect(app(SafetyDrillTemplateService::class)->templates()[$scenario]['tasks'])
            ->mapWithKeys(fn (array $task): array => [$task['code'] => $responder->id])
            ->all();
    }
}
