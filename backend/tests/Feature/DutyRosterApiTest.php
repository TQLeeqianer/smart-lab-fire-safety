<?php

namespace Tests\Feature;

use App\Models\DutyRoster;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DutyRosterApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_manage_duty_rosters(): void
    {
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));
        $personnel = User::factory()->create(['full_name' => 'Duty Personnel', 'user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'Duty Personnel'])->id]);
        DutyRoster::query()->create([
            'user_id' => $personnel->id,
            'shift_date' => '2099-07-22',
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'roster_status' => 'Scheduled',
        ]);

        $this->getJson('/api/duty-rosters')
            ->assertOk()
            ->assertJsonPath('data.0.user.full_name', 'Duty Personnel');

        $rosterId = $this->postJson('/api/duty-rosters', [
            'user_id' => $personnel->id,
            'shift_date' => '2099-07-23',
            'start_time' => '16:00',
            'end_time' => '23:00',
            'roster_status' => 'Scheduled',
        ])->assertCreated()->json('id');

        $this->putJson("/api/duty-rosters/{$rosterId}", [
            'user_id' => $personnel->id,
            'shift_date' => '2099-07-23',
            'start_time' => '17:00',
            'end_time' => '23:00',
            'roster_status' => 'Scheduled',
        ])->assertOk()->assertJsonPath('roster_status', 'Scheduled');

        $this->deleteJson("/api/duty-rosters/{$rosterId}")->assertNoContent();
        $this->assertDatabaseHas('duty_rosters', ['id' => $rosterId, 'roster_status' => 'Inactive']);
    }

    public function test_a_person_cannot_receive_overlapping_scheduled_shifts(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => $role->id]));
        $personnel = User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'Duty Personnel'])->id]);
        DutyRoster::query()->create([
            'user_id' => $personnel->id, 'shift_date' => '2099-08-01',
            'start_time' => '08:00:00', 'end_time' => '16:00:00', 'roster_status' => 'Scheduled',
        ]);

        $this->postJson('/api/duty-rosters', [
            'user_id' => $personnel->id, 'shift_date' => '2099-08-01',
            'start_time' => '12:00', 'end_time' => '20:00', 'roster_status' => 'Scheduled',
        ])->assertUnprocessable()->assertJsonValidationErrors('start_time');
    }

    public function test_overlapping_scheduled_shifts_are_rejected(): void
    {
        $adminRole = Role::query()->create(['role_name' => 'System Administrator']);
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => $adminRole->id]));
        $personnel = User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'Duty Personnel'])->id]);
        DutyRoster::query()->create([
            'user_id' => $personnel->id, 'shift_date' => '2099-08-01',
            'start_time' => '08:00:00', 'end_time' => '16:00:00', 'roster_status' => 'Scheduled',
        ]);

        $this->postJson('/api/duty-rosters', [
            'user_id' => $personnel->id, 'shift_date' => '2099-08-01',
            'start_time' => '12:00', 'end_time' => '20:00', 'roster_status' => 'Scheduled',
        ])->assertUnprocessable()->assertJsonValidationErrors('start_time');
    }

    public function test_only_active_duty_personnel_can_be_assigned_to_a_shift(): void
    {
        $adminRole = Role::query()->create(['role_name' => 'System Administrator']);
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => $adminRole->id]));
        $nonDutyUser = User::factory()->create(['user_status' => 'Active', 'role_id' => $adminRole->id]);

        $this->postJson('/api/duty-rosters', [
            'user_id' => $nonDutyUser->id, 'shift_date' => '2099-08-02',
            'start_time' => '08:00', 'end_time' => '16:00', 'roster_status' => 'Scheduled',
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    }

    public function test_the_current_on_duty_personnel_includes_callable_contact_details(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $viewerRole = Role::query()->create(['role_name' => 'Roster Viewer']);
        $viewerRole->permissions()->attach(Permission::query()->where('name', 'dashboard.view')->get());
        $viewer = User::factory()->create(['role_id' => $viewerRole->id, 'user_status' => 'Active']);
        Sanctum::actingAs($viewer);
        $personnel = User::factory()->create([
            'role_id' => $role->id,
            'full_name' => 'Ason Lee',
            'phone_number' => '+60123456789',
            'department' => 'Laboratory Safety',
            'job_title' => 'Duty Safety Officer',
            'user_status' => 'Active',
        ]);
        DutyRoster::query()->create([
            'user_id' => $personnel->id,
            'shift_date' => now(config('app.operational_timezone'))->toDateString(),
            'start_time' => '00:00:00',
            'end_time' => '23:59:00',
            'roster_status' => 'Scheduled',
        ]);

        $this->getJson('/api/duty-rosters/on-duty')
            ->assertOk()
            ->assertJsonPath('data.user.full_name', 'Ason Lee')
            ->assertJsonPath('data.user.phone_number', '+60123456789')
            ->assertJsonPath('data.user.department', 'Laboratory Safety')
            ->assertJsonPath('data.user.job_title', 'Duty Safety Officer');
    }

    public function test_on_duty_uses_the_malaysia_operational_date_at_the_utc_boundary(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-08-11 16:30:00', 'UTC'));
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        Sanctum::actingAs($this->dashboardViewer());
        $personnel = User::factory()->create([
            'role_id' => $role->id,
            'full_name' => 'Midnight Officer',
            'user_status' => 'Active',
        ]);
        DutyRoster::query()->create([
            'user_id' => $personnel->id,
            'shift_date' => '2026-08-12',
            'start_time' => '00:00:00',
            'end_time' => '01:00:00',
            'roster_status' => 'Scheduled',
        ]);

        $this->getJson('/api/duty-rosters/on-duty')
            ->assertOk()
            ->assertJsonPath('data.user.full_name', 'Midnight Officer');
    }

    public function test_roster_users_only_expose_operational_contact_fields(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        Sanctum::actingAs($this->dashboardViewer());
        $personnel = User::factory()->create([
            'role_id' => $role->id,
            'full_name' => 'Privacy Officer',
            'email' => 'private@example.test',
            'emergency_contact_name' => 'Private Contact',
            'emergency_contact_phone' => '+60110000000',
            'user_status' => 'Active',
        ]);
        DutyRoster::query()->create([
            'user_id' => $personnel->id,
            'shift_date' => today(),
            'start_time' => '00:00:00',
            'end_time' => '23:59:00',
            'roster_status' => 'Scheduled',
        ]);

        $this->getJson('/api/duty-rosters')
            ->assertOk()
            ->assertJsonMissingPath('data.0.user.email')
            ->assertJsonMissingPath('data.0.user.last_login_at')
            ->assertJsonMissingPath('data.0.user.emergency_contact_name')
            ->assertJsonMissingPath('data.0.user.emergency_contact_phone');
    }

    private function dashboardViewer(): User
    {
        $role = Role::query()->create(['role_name' => 'Roster Viewer']);
        $role->permissions()->attach(Permission::query()->where('name', 'dashboard.view')->get());

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
