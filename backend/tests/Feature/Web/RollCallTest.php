<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\IncidentReport;
use App\Support\PublicAddress;
use App\Support\QrCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RollCallTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_fire_alert_starts_a_roll_call_that_people_answer_from_the_qr_code(): void
    {
        [$building, $room, $node] = $this->building();
        $point = MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);

        // Early warnings and offline sensors do not send people outside.
        $this->alert($node, 'Rapid Temperature Rise');
        $this->alert($node, 'Sensor Offline');
        $this->assertSame(0, RollCall::query()->count());

        $alert = $this->alert($node, 'Flame Detected');
        $call = RollCall::query()->sole();
        $this->assertSame($alert->id, $call->alert_event_id);
        $this->assertNull($call->ended_at);
        $this->alert($node, 'High Smoke Level');
        $this->assertSame(1, RollCall::query()->count(), 'a second alert joins the roll call already running');

        $this->get(route('muster.show', $point->token))->assertOk()->assertSee('Car park A')->assertSee('I am safe')->assertSee('Chemistry Lab');
        $this->post(route('muster.store', $point->token), ['name' => '', 'status' => 'safe'])->assertSessionHasErrors('name');
        $this->post(route('muster.store', $point->token), ['name' => 'Siti Aminah', 'room' => 'Chemistry Lab', 'status' => 'safe'])
            ->assertRedirect(route('muster.show', $point->token))->assertCookie('muster_device');
        $device = $call->checkIns()->sole()->device;
        $this->post(route('muster.store', $point->token), ['name' => 'Ravi Kumar', 'status' => 'safe']);

        // The same phone changing its answer updates it instead of counting twice.
        $this->withCookie('muster_device', $device)->post(route('muster.store', $point->token), ['name' => 'Siti Aminah', 'room' => 'Chemistry Lab', 'status' => 'help']);
        $this->assertSame(2, $call->checkIns()->count());
        $this->assertTrue($call->checkIns()->where('name', 'Siti Aminah')->value('needs_help'));
        $this->withCookie('muster_device', $device)->get(route('muster.show', $point->token))->assertSee('Help is on the way, Siti Aminah.');

        Livewire::actingAs($this->administrator())->test('admin.alerts')->call('selectAlert', $alert->id)->assertSee('Roll call: 1 safe, 1 need help');

        $html = view('pdf.incident-report', app(IncidentReport::class)->for($alert, null))->render();
        $this->assertStringContainsString('Roll call at the assembly point', $html);
        $this->assertStringContainsString('1 safe, 1 needed help', $html);
    }

    public function test_the_board_shows_who_is_safe_and_who_on_duty_has_not_answered(): void
    {
        // Midday, so the one-hour-either-side shift below never crosses midnight.
        $this->travelTo(now(config('app.operational_timezone'))->setTime(12, 0));
        [$building] = $this->building();
        $admin = $this->administrator();
        $onDuty = User::factory()->create(['role_id' => $admin->role_id, 'user_status' => 'Active', 'full_name' => 'Hafiz Rahman', 'phone_number' => '012-3456789']);
        $answered = User::factory()->create(['role_id' => $admin->role_id, 'user_status' => 'Active', 'full_name' => 'Ravi Kumar']);
        $now = now(config('app.operational_timezone'));
        foreach ([$onDuty, $answered] as $person) {
            DutyRoster::query()->create(['user_id' => $person->id, 'shift_date' => $now->toDateString(), 'start_time' => $now->copy()->subHour()->format('H:i:s'), 'end_time' => $now->copy()->addHour()->format('H:i:s'), 'roster_status' => 'Scheduled', 'attendance_status' => 'Present']);
        }

        $page = Livewire::actingAs($admin)->test('admin.roll-call-board')
            ->assertSee('No assembly point yet')
            ->set("pointNames.{$building->id}", 'Car park A')
            ->call('savePoint', $building->id)
            ->assertSee('Assembly point saved');
        $point = MusterPoint::query()->sole();

        $page->call('start', $point->id)->assertSee('Running since')->assertSee('Nobody has checked in yet.');
        $this->post(route('muster.store', $point->token), ['name' => 'ravi kumar ', 'status' => 'safe']);
        $page->call('refresh')
            ->assertSee('ravi kumar')
            ->assertSee('Hafiz Rahman')
            ->assertSee('012-3456789')
            ->assertSeeInOrder(['On duty or in class, no answer', 'Hafiz Rahman']);

        $page->call('end', $point->activeRollCall->id)->assertSee('Roll call ended.')->assertSee('Past roll calls')->assertSee('1 safe');
        $this->get(route('muster.show', $point->token))->assertSee('No roll call is running right now.');
        $this->post(route('muster.store', $point->token), ['name' => 'Late Person', 'status' => 'safe']);
        $this->assertSame(1, RollCall::query()->sole()->checkIns()->count(), 'answers after the end are ignored');
    }

    public function test_the_poster_has_a_scannable_link_and_only_staff_can_run_a_roll_call(): void
    {
        [$building] = $this->building();
        $point = MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('admin.roll-call.poster', $point))->assertOk()
            ->assertSee('FIRE ASSEMBLY POINT')
            // Opened as localhost, the code points to this computer's Wi-Fi address, which phones can open.
            ->assertSee($point->checkInUrl(($ip = PublicAddress::lanIp()) ? 'http://'.$ip : 'http://localhost'))
            ->assertSee('<svg', false)
            ->assertDontSee('phones cannot open');
        $this->assertCount(33, QrCode::matrix($point->checkInUrl('http://192.168.1.20:8000')), 'a link this long fits a version 4 code');

        $viewer = Role::query()->create(['role_name' => 'Viewer']);
        $viewer->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'alert.view'])->id);
        $user = User::factory()->create(['role_id' => $viewer->id, 'user_status' => 'Active']);
        Livewire::actingAs($user)->test('admin.roll-call-board')->assertDontSee('Start roll call')->call('start', $point->id)->assertForbidden();
        $this->get(route('muster.show', 'not-a-real-token'))->assertNotFound();
    }

    /** @return array{0: Building, 1: Area, 2: SensorNode} */
    private function building(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$building, $room, $node];
    }

    private function alert(SensorNode $node, string $type): AlertEvent
    {
        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => $type, 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);
    }
}
