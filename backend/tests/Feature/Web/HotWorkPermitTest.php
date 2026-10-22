<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\HotWorkPermit;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\HotWorkService;
use App\Services\IncidentReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class HotWorkPermitTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_permit_needs_every_precaution_and_moves_through_work_fire_watch_and_sign_off(): void
    {
        $this->travelTo($this->at('13:50'));
        [$room, , $admin] = $this->lab();

        $page = Livewire::actingAs($admin)->test('admin.hot-work-permits')
            ->assertSee('No hot work going on or planned.')
            ->set('roomId', $room->id)
            ->set('work', 'Welding a bench frame')
            ->set('doneBy', 'Ahmad, ABC Engineering')
            ->set('startsAt', '2026-10-21T14:00')
            ->set('endsAt', '2026-10-21T16:00')
            ->set('precautions.extinguisher', true)
            ->call('issue')
            ->assertSee('Every precaution must be in place before the permit is issued.');
        $this->assertSame(0, HotWorkPermit::query()->count());

        $page->set('precautions.combustibles', true)->set('precautions.chemicals', true)->set('precautions.watcher', true)
            ->call('issue')
            ->assertHasNoErrors()
            ->assertSee('Permit issued for Chemistry Lab')
            ->assertSee('Starts later');
        $permit = HotWorkPermit::query()->sole();
        $this->assertSame('scheduled', $permit->status());
        $this->assertSame(array_keys(HotWorkService::PRECAUTIONS), $permit->precautions);

        $this->travelTo($this->at('14:30'));
        $this->assertSame('active', $permit->status());
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('Hot work in Chemistry Lab until 16:00');
        Livewire::actingAs($admin)->test('admin.hot-work-permits')->assertSee('Work going on')->call('finish', $permit->id)->assertSee('Keep watching the area for fire until 15:00');
        $permit->refresh();
        $this->assertSame('fire watch', $permit->status());
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('Fire watch in Chemistry Lab until 15:00');

        // Signing off is only possible once the fire watch is over.
        Livewire::actingAs($admin)->test('admin.hot-work-permits')->call('signOff', $permit->id);
        $this->assertNull($permit->fresh()->signed_off_at);
        $this->travelTo($this->at('15:05'));
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('Sign off the fire watch in Chemistry Lab');
        Livewire::actingAs($admin)->test('admin.hot-work-permits')->assertSee('Waiting for sign-off')->call('signOff', $permit->id)->assertSee('Fire watch signed off')->assertSee('Past permits');
        $this->assertSame('done', $permit->fresh()->status());

        $this->actingAs($admin)->get(route('admin.hot-work.pdf', $permit))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('Ahmad, ABC Engineering', view('pdf.hot-work-permit', ['permit' => $permit->fresh(), 'precautions' => HotWorkService::PRECAUTIONS])->render());
    }

    public function test_alerts_during_the_work_and_fire_watch_say_hot_work_was_going_on(): void
    {
        $this->travelTo($this->at('16:30'));
        [$room, $node, $admin] = $this->lab();
        $other = SensorNode::query()->create(['area_id' => Area::query()->create(['code' => 'PHY', 'name' => 'Physics Lab', 'area_type' => 'Laboratory'])->id, 'node_code' => 'NODE-PHY', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        app(HotWorkService::class)->issue($room, ['work' => 'Soldering a heater', 'done_by' => 'Ravi Kumar', 'starts_at' => $this->at('14:00'), 'ends_at' => $this->at('15:00'), 'fire_watch_minutes' => 60], $admin);

        $during = $this->alert($node, '14:30');
        $watch = $this->alert($node, '15:40');
        $after = $this->alert($node, '16:10');
        $elsewhere = $this->alert($other, '14:30');
        $hotWork = app(HotWorkService::class);
        $this->assertNotNull($hotWork->forAlert($during));
        $this->assertNotNull($hotWork->forAlert($watch));
        $this->assertNull($hotWork->forAlert($after));
        $this->assertNull($hotWork->forAlert($elsewhere));

        $this->assertSame('Critical', $during->fresh()->severity_level, 'the alert itself is not changed');
        Livewire::actingAs($admin)->test('admin.alerts')->call('selectAlert', $during->id)
            ->assertSee('Hot work was going on in this room')
            ->assertSee('Soldering a heater by Ravi Kumar')
            ->assertSee('check the room before closing this as a false alarm');
        Livewire::actingAs($admin)->test('admin.alerts')->call('selectAlert', $watch->id)->assertSee('Hot work had just finished in this room');
        Livewire::actingAs($admin)->test('admin.alerts')->call('selectAlert', $after->id)->assertDontSee('in this room</b>', false);

        $html = view('pdf.incident-report', app(IncidentReport::class)->for($during, null))->render();
        $this->assertStringContainsString('Soldering a heater by Ravi Kumar', $html);
    }

    public function test_people_who_can_only_view_alerts_cannot_issue_permits(): void
    {
        [$room] = $this->lab();
        $viewer = Role::query()->create(['role_name' => 'Viewer']);
        $viewer->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'alert.view'])->id);
        Livewire::actingAs(User::factory()->create(['role_id' => $viewer->id, 'user_status' => 'Active']))->test('admin.hot-work-permits')
            ->assertDontSee('Issue a permit')
            ->set('roomId', $room->id)
            ->call('issue')
            ->assertForbidden();
    }

    private function at(string $time): Carbon
    {
        return Carbon::parse('2026-10-21 '.$time, config('app.operational_timezone'))->utc();
    }

    /** @return array{0: Area, 1: SensorNode, 2: User} */
    private function lab(): array
    {
        $room = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);

        return [$room, $node, $admin];
    }

    private function alert(SensorNode $node, string $time): AlertEvent
    {
        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => $this->at($time)]);
    }
}
