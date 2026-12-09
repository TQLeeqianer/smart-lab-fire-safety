<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\HotWorkPermit;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCallCheckIn;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\ShiftHandover;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** What the mobile app needs to do the duty officer's job: the alert briefing, closing alerts, roll call, hot work and handover. */
class MobileResponseApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_duty_staff_close_an_alert_from_the_phone_only_with_a_remark(): void
    {
        [, , $node] = $this->lab();
        $duty = $this->duty();
        $alert = $this->alert($node, 'Smoke Level');
        Sanctum::actingAs($duty);

        $this->postJson("/api/alerts/{$alert->id}/resolve", ['resolution_type' => 'False Alarm'])
            ->assertUnprocessable()->assertJsonValidationErrors('remarks');
        $this->assertSame('New', $alert->fresh()->alert_status);

        // As on the web, someone has to be responding before the alert can be closed.
        $this->postJson("/api/alerts/{$alert->id}/acknowledgements")->assertOk();
        $this->postJson("/api/alerts/{$alert->id}/resolve", ['resolution_type' => 'False Alarm', 'remarks' => 'Burnt toast in the pantry next door.'])
            ->assertOk()
            ->assertJsonPath('alert_status', 'Resolved')
            ->assertJsonPath('resolution_type', 'False Alarm')
            ->assertJsonPath('resolver.id', $duty->id);
        $this->assertSame('Burnt toast in the pantry next door.', $alert->fresh()->resolution_remarks);
    }

    public function test_someone_who_can_only_view_alerts_cannot_close_them(): void
    {
        [, , $node] = $this->lab();
        $alert = $this->alert($node, 'Smoke Level');
        Sanctum::actingAs($this->user(['alert.view']));

        $this->postJson("/api/alerts/{$alert->id}/resolve", ['resolution_type' => 'Resolved', 'remarks' => 'Checked the room.'])->assertForbidden();
    }

    public function test_the_alert_detail_carries_the_same_briefing_as_the_web_page(): void
    {
        $this->travelTo(Carbon::parse('2026-10-21 14:30', config('app.operational_timezone')));
        [, $room, $node] = $this->lab();
        $reading = SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 61, 'humidity' => 50, 'smoke_level' => 620, 'flame_detected' => true, 'recorded_at' => now()]);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now(), 'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400, 'flame_threshold' => true]]);
        RoomPresence::query()->create(['area_id' => $room->id, 'name' => 'Nur Aisyah', 'signed_in_at' => now()->subMinutes(20)]);
        HotWorkPermit::query()->create(['area_id' => $room->id, 'work' => 'Welding a bench frame', 'done_by' => 'Ahmad', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour(), 'fire_watch_minutes' => 30, 'precautions' => []]);
        Sanctum::actingAs($this->duty());

        $response = $this->getJson("/api/alerts/{$alert->id}")->assertOk();
        $response->assertJsonPath('briefing.room', 'Chemistry Lab')
            ->assertJsonPath('briefing.steps.0.key', 'detected')
            ->assertJsonPath('briefing.steps.0.done', true)
            ->assertJsonPath('briefing.steps.3.done', false)
            ->assertJsonPath('briefing.escalation.state', 'waiting')
            ->assertJsonPath('briefing.people_inside.0.name', 'Nur Aisyah')
            ->assertJsonPath('briefing.hot_work.work', 'Welding a bench frame')
            ->assertJsonPath('briefing.readings.2.over', true)
            ->assertJsonPath('briefing.can_close', true);
        $this->assertContains($response->json('briefing.confidence.level'), ['likely', 'check', 'doubtful']);
        $this->assertNotEmpty($response->json('briefing.advice.leave'));
        $this->assertNotNull($response->json('briefing.escalation.at'));
    }

    public function test_the_dashboard_leaves_out_practice_alerts_and_shows_the_roll_call(): void
    {
        [$building, , $node] = $this->lab();
        $point = MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        $this->alert($node, 'Smoke Level');
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'source' => 'simulation', 'triggered_at' => now()]);
        // The flame alert started this roll call at the assembly point.
        $call = $point->rollCalls()->sole();
        RollCallCheckIn::query()->create(['roll_call_id' => $call->id, 'name' => 'Lim Wei', 'needs_help' => false, 'checked_in_at' => now()]);
        RollCallCheckIn::query()->create(['roll_call_id' => $call->id, 'name' => 'Siti', 'needs_help' => true, 'checked_in_at' => now()]);
        Sanctum::actingAs($this->duty());

        $this->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('metrics.open_alerts', 1)
            ->assertJsonPath('metrics.practice_open_alerts', 1)
            ->assertJsonPath('roll_calls.0.point', 'Car park A')
            ->assertJsonPath('roll_calls.0.safe', 1)
            ->assertJsonPath('roll_calls.0.help', ['Siti'])
            ->assertJsonPath('roll_calls.0.check_in_url', $point->checkInUrl());
    }

    public function test_hot_work_shows_on_the_phone_and_is_signed_off_after_the_fire_watch(): void
    {
        $this->travelTo(Carbon::parse('2026-10-21 14:30', config('app.operational_timezone')));
        [, $room] = $this->lab();
        $permit = HotWorkPermit::query()->create(['area_id' => $room->id, 'work' => 'Soldering', 'done_by' => 'Ravi', 'starts_at' => now()->subHours(2), 'ends_at' => now()->subMinutes(40), 'fire_watch_minutes' => 60, 'precautions' => []]);
        HotWorkPermit::query()->create(['area_id' => $room->id, 'work' => 'Cutting pipes', 'done_by' => 'Ahmad', 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2), 'fire_watch_minutes' => 30, 'precautions' => []]);
        $duty = $this->duty();
        Sanctum::actingAs($duty);

        $this->getJson('/api/hot-work')->assertOk()
            ->assertJsonPath('data.0.work', 'Soldering')
            ->assertJsonPath('data.0.status', 'fire watch')
            ->assertJsonPath('data.0.room', 'Chemistry Lab')
            ->assertJsonPath('data.1.status', 'scheduled');
        $this->postJson("/api/hot-work/{$permit->id}/sign-off")->assertUnprocessable()->assertJsonValidationErrors('permit');

        $this->travel(25)->minutes();
        $this->postJson("/api/hot-work/{$permit->id}/sign-off")->assertOk()
            ->assertJsonPath('status', 'done')
            ->assertJsonPath('signed_off_by', $duty->full_name);
    }

    public function test_the_latest_handover_is_read_and_noted_from_the_phone(): void
    {
        $older = ShiftHandover::query()->create(['starts_at' => now()->subHours(16), 'ends_at' => now()->subHours(8), 'complete' => true, 'summary' => ['counts' => ['alerts' => 0]]]);
        $latest = ShiftHandover::query()->create(['starts_at' => now()->subHours(8), 'ends_at' => now(), 'complete' => true, 'summary' => ['counts' => ['alerts' => 2]]]);
        $duty = $this->duty();
        Sanctum::actingAs($duty);

        $this->getJson('/api/shift-handovers/latest')->assertOk()
            ->assertJsonPath('data.id', $latest->id)
            ->assertJsonPath('data.summary.counts.alerts', 2);
        $this->putJson("/api/shift-handovers/{$latest->id}/notes", ['notes' => 'Server rack still smells of smoke.'])->assertOk()
            ->assertJsonPath('data.notes', 'Server rack still smells of smoke.')
            ->assertJsonPath('data.notes_by', $duty->full_name);
        $this->assertNull($older->fresh()->notes);

        Sanctum::actingAs($this->user(['alert.view']));
        $this->putJson("/api/shift-handovers/{$latest->id}/notes", ['notes' => 'x'])->assertForbidden();
    }

    /** @return array{0: Building, 1: Area, 2: SensorNode} */
    private function lab(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'building_id' => $building->id]);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$building, $room, $node];
    }

    private function alert(SensorNode $node, string $type): AlertEvent
    {
        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => $type, 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);
    }

    /** A duty officer with the permissions the Duty Personnel role is given. */
    private function duty(): User
    {
        return $this->user(['dashboard.view', 'alert.view', 'alert.acknowledge', 'alert.resolve'], 'Hafiz Rahman');
    }

    /** @param list<string> $permissions */
    private function user(array $permissions, string $name = 'Viewer'): User
    {
        $role = Role::query()->create(['role_name' => 'Role '.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => $name]);
    }
}
