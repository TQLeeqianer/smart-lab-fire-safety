<?php

namespace Tests\Feature;

use App\Models\DutyRoster;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DutyRosterApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_manage_duty_rosters(): void
    {
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));
        $dutyRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $personnel = User::factory()->create(['role_id' => $dutyRole->id, 'full_name' => 'Duty Personnel', 'user_status' => 'Active']);
        DutyRoster::query()->create([
            'user_id' => $personnel->id,
            'shift_date' => '2026-07-22',
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'roster_status' => 'Scheduled',
        ]);

        $this->getJson('/api/duty-rosters')
            ->assertOk()
            ->assertJsonPath('data.0.user.full_name', 'Duty Personnel');

        $rosterId = $this->postJson('/api/duty-rosters', [
            'user_id' => $personnel->id,
            'shift_date' => '2026-07-23',
            'start_time' => '16:00',
            'end_time' => '23:00',
            'roster_status' => 'Scheduled',
        ])->assertCreated()->json('id');

        $this->putJson("/api/duty-rosters/{$rosterId}", [
            'user_id' => $personnel->id,
            'shift_date' => '2026-07-23',
            'start_time' => '17:00',
            'end_time' => '23:00',
            'roster_status' => 'Scheduled',
        ])->assertOk()->assertJsonPath('roster_status', 'Completed');

        $this->deleteJson("/api/duty-rosters/{$rosterId}")->assertNoContent();
    }
}
