<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_displays_live_safety_counts_and_open_alerts(): void
    {
        $this->travelTo(Carbon::parse('2026-08-01 12:00:00', config('app.operational_timezone')));
        $administrator = $this->makeUser('System Administrator');
        $dutyPersonnel = $this->makeUser('Duty Personnel');
        $offDutyPersonnel = $this->makeUser('Duty Personnel');
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-002', 'location' => 'Chemical Storage',
            'smoke_threshold' => 380, 'temperature_threshold' => 40,
            'flame_threshold' => true, 'node_status' => 'Active', 'last_seen_at' => now()->subMinutes(6),
        ]);
        AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'High Temperature',
            'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now(),
        ]);
        DutyRoster::query()->create([
            'user_id' => $dutyPersonnel->id, 'shift_date' => today(),
            'start_time' => '08:00:00', 'end_time' => '16:00:00', 'roster_status' => 'Scheduled',
        ]);
        DutyRoster::query()->create([
            'user_id' => $offDutyPersonnel->id, 'shift_date' => today(),
            'start_time' => '06:00:00', 'end_time' => '08:00:00', 'roster_status' => 'Scheduled',
        ]);

        $this->actingAs($administrator);

        Livewire::test('admin.dashboard')
            ->assertViewHas('personnelOnDutyCount', 1)
            ->assertSee('Open Alerts')
            ->assertSee('<h1>Home</h1>', false)
            ->assertSee('High Temperature in Chemical Storage')
            ->assertSee('Sensor Network Health')
            ->assertSee('High Temperature')
            ->assertSee('Chemical Storage')
            ->assertSee('Personnel on Duty')
            ->assertSee('Active Sensors')
            ->assertSee('Recent Activity')
            ->assertSee('Open Reports')
            ->assertSee('0.0% Online')
            ->assertDontSee('1 of 1 sensor node(s) are currently online.')
            ->assertSee('1');

        $this->travelBack();
    }

    public function test_home_shows_rooms_who_is_on_duty_with_a_call_button_and_what_needs_attention(): void
    {
        $this->travelTo(Carbon::parse('2026-08-01 12:00:00', config('app.operational_timezone')));
        $administrator = $this->makeUser('System Administrator');
        $withPhone = User::factory()->create(['role_id' => $this->makeUser('Duty Personnel')->role_id, 'user_status' => 'Active', 'full_name' => 'Nur Aina', 'phone_number' => '+60 12-345 6789']);
        $withoutPhone = User::factory()->create(['role_id' => $withPhone->role_id, 'user_status' => 'Active', 'full_name' => 'Hafiz Rahman', 'phone_number' => null]);
        foreach ([$withPhone, $withoutPhone] as $person) {
            DutyRoster::query()->create(['user_id' => $person->id, 'shift_date' => today(), 'start_time' => '08:00:00', 'end_time' => '16:00:00', 'roster_status' => 'Scheduled']);
        }
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $watched = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-C01', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'C01']);
        Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-S01', 'name' => 'Store Room', 'area_type' => 'Laboratory', 'room_code' => 'S01']);
        $node = SensorNode::query()->create(['area_id' => $watched->id, 'node_code' => 'NODE-1', 'location' => 'Chemical Room', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'last_seen_at' => now()]);
        $node->readings()->create(['temperature' => 24.5, 'humidity' => 50, 'smoke_level' => 80, 'flame_detected' => false, 'recorded_at' => now()]);

        Livewire::actingAs($administrator)->test('admin.dashboard')
            ->assertSee('All clear')
            ->assertSeeInOrder(['Chemical Room', 'All clear', '24.5', 'Store Room', 'Not watched'])
            ->assertSee('Nur Aina')
            ->assertSee('href="tel:+60123456789"', false)
            ->assertSee('Hafiz Rahman')
            ->assertDontSee('aria-label="Call Hafiz Rahman"', false)
            ->assertSee('Needs your attention')
            ->assertSee('Science Block: setup 0 of 5')
            ->assertSee(route('admin.buildings.setup', $building), false);

        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::actingAs($administrator)->test('admin.dashboard')
            ->assertSee('Flame Detected in Chemical Room')
            ->assertSee('nobody has responded yet')
            ->assertSee(route('admin.alerts', ['alert' => $alert->id]), false);

        $this->travelBack();
    }

    private function makeUser(string $roleName): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => $roleName], ['description' => $roleName]);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
