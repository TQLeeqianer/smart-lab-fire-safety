<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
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
            ->assertSee('System Dashboard')
            ->assertSee('Global System Integrity')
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

    private function makeUser(string $roleName): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => $roleName], ['description' => $roleName]);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
