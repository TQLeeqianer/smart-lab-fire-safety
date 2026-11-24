<?php

namespace Tests\Feature\Web;

use App\Models\AlertAcknowledgement;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\DutyRoster;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\ShiftHandover;
use App\Models\User;
use App\Services\ShiftHandoverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ShiftHandoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_handover_is_made_when_the_shift_ends_with_what_the_next_shift_needs(): void
    {
        $this->travelTo($this->at('15:00'));
        [$room, $node, $admin] = $this->lab();
        $hafiz = $this->person('Hafiz Rahman');
        $ravi = $this->person('Ravi Kumar');
        $this->shift($hafiz, '08:00', '16:00');
        $this->shift($ravi, '16:00', '23:59');

        // Before the shift and still open, during the shift and answered then closed, during the shift and still open.
        $this->alert($node, 'Smoke Rising', $this->at('06:00'));
        $closed = $this->alert($node, 'High Temperature', $this->at('09:00'), 'Resolved', $admin);
        AlertAcknowledgement::query()->create(['alert_id' => $closed->id, 'user_id' => $hafiz->id, 'acknowledged_at' => $this->at('09:02')]);
        $this->alert($node, 'Flame Detected', $this->at('14:30'));
        $this->alert($node, 'Flame Detected', $this->at('16:30'));
        SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-QUIET', 'location' => 'Shelf', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'last_heartbeat_at' => $this->at('10:00')]);
        $type = AssetType::query()->create(['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'CO2 extinguisher', 'asset_type' => $type->name, 'location' => 'Door', 'asset_status' => 'Active']);

        $handovers = app(ShiftHandoverService::class);
        $this->assertSame(0, $handovers->generateDue(), 'the shift has not ended yet');

        $this->travelTo($this->at('16:03'));
        $this->artisan('safety:shift-handovers')->expectsOutput('Handovers made: 1')->assertSuccessful();
        $handover = ShiftHandover::query()->sole();
        $this->assertTrue($handover->complete);
        $this->assertSame('08:00', $handover->starts_at->local()->format('H:i'));
        $s = $handover->summary;
        $this->assertSame([['name' => 'Hafiz Rahman', 'attendance' => 'Present', 'substitute' => false]], $s['staff']);
        $this->assertSame(['High Temperature', 'Flame Detected'], array_column($s['alerts'], 'type'), 'only alerts raised during the shift');
        $this->assertSame('Hafiz Rahman', $s['alerts'][0]['acknowledgedBy']);
        $this->assertSame('2m', $s['alerts'][0]['acknowledgedAfter']);
        $this->assertSame(['Flame Detected', 'Smoke Rising'], array_column($s['open'], 'type'), 'everything still open when the shift ended, most urgent first');
        $this->assertSame('NODE-QUIET', $s['sensors'][0]['code']);
        $this->assertSame('Never checked', $s['equipment'][0]['problem']);
        $this->assertSame(['Ravi Kumar'], $s['next']['staff']);

        $this->assertSame(0, $handovers->generateDue(), 'made once per shift');
    }

    public function test_staff_can_make_a_handover_early_and_leave_notes_that_survive_the_final_one(): void
    {
        $this->travelTo($this->at('12:00'));
        [, $node, $admin] = $this->lab();
        $this->shift($admin, '08:00', '16:00');
        $this->alert($node, 'Flame Detected', $this->at('11:00'));

        $page = Livewire::actingAs($admin)->test('admin.shift-handovers')
            ->assertSee('No handovers yet')
            ->call('makeNow')
            ->assertSee('Handover made for the shift so far')
            ->assertSee('Shift so far')
            ->assertSee('Flame Detected')
            ->set('notes', 'Fume hood in Chemistry Lab is being repaired.')
            ->call('saveNotes')
            ->assertSee('Notes saved for the next shift.');
        $handover = ShiftHandover::query()->sole();
        $this->assertFalse($handover->complete);

        $this->travelTo($this->at('16:01'));
        app(ShiftHandoverService::class)->generateDue();
        $handover->refresh();
        $this->assertTrue($handover->complete);
        $this->assertSame('Fume hood in Chemistry Lab is being repaired.', $handover->notes);

        app(ShiftHandoverService::class)->addNotes($handover, 'All clear now.', $admin);
        $log = \App\Models\ActivityLog::query()->where('action', 'handover.notes')->latest('id')->first();
        $this->assertSame('Fume hood in Chemistry Lab is being repaired.', $log->metadata['previous_notes']);
        app(ShiftHandoverService::class)->addNotes($handover, 'Fume hood in Chemistry Lab is being repaired.', $admin);
        $handover->refresh();

        $this->actingAs($admin)->get(route('admin.shift-handovers'))->assertOk()->assertSee('Shift handover');
        $this->get(route('admin.shift-handovers.pdf', $handover))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $html = view('pdf.shift-handover', ['handover' => $handover, 's' => $handover->summary])->render();
        $this->assertStringContainsString('Fume hood in Chemistry Lab is being repaired.', $html);
        $this->assertStringContainsString('Flame Detected', $html);
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('Handover from the 08:00 to 16:00 shift');

        $viewer = Role::query()->create(['role_name' => 'Viewer']);
        $viewer->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'alert.view'])->id);
        Livewire::actingAs(User::factory()->create(['role_id' => $viewer->id, 'user_status' => 'Active']))->test('admin.shift-handovers')
            ->assertDontSee('Make handover now')->assertSee('Fume hood in Chemistry Lab')->call('makeNow')->assertForbidden();
    }

    public function test_making_a_handover_with_nobody_on_duty_says_so(): void
    {
        $this->travelTo($this->at('12:00'));
        [, , $admin] = $this->lab();
        Livewire::actingAs($admin)->test('admin.shift-handovers')->call('makeNow')->assertSee('Nobody is rostered right now');
        $this->assertSame(0, ShiftHandover::query()->count());
    }

    private function at(string $time): Carbon
    {
        return Carbon::parse('2026-10-21 '.$time, config('app.operational_timezone'))->utc();
    }

    /** @return array{0: Area, 1: SensorNode, 2: User} */
    private function lab(): array
    {
        $room = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'last_heartbeat_at' => now()->addDays(2)]);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);

        return [$room, $node, $admin];
    }

    private function person(string $name): User
    {
        return User::factory()->create(['role_id' => Role::query()->firstOrCreate(['role_name' => 'Duty Staff'])->id, 'user_status' => 'Active', 'full_name' => $name]);
    }

    private function shift(User $user, string $start, string $end): void
    {
        DutyRoster::query()->create(['user_id' => $user->id, 'shift_date' => '2026-10-21', 'start_time' => $start, 'end_time' => $end, 'roster_status' => 'Scheduled', 'attendance_status' => 'Present']);
    }

    private function alert(SensorNode $node, string $type, Carbon $at, string $status = 'New', ?User $resolver = null): AlertEvent
    {
        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => $type, 'severity_level' => $type === 'Smoke Rising' ? 'Warning' : 'Critical', 'alert_status' => $status, 'triggered_at' => $at, 'resolved_at' => $resolver ? $at->copy()->addMinutes(10) : null, 'resolved_by' => $resolver?->id]);
    }
}
