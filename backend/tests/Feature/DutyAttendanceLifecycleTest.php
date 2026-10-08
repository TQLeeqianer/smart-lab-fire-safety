<?php

namespace Tests\Feature;

use App\Models\DutyRoster;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\DutyAttendanceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DutyAttendanceLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_assigned_personnel_can_clock_in_and_out_with_server_timestamps(): void
    {
        [$user, $roster] = $this->dutyShift();
        Sanctum::actingAs($user);
        Carbon::setTestNow(Carbon::parse('2026-08-25 08:05:00', config('app.operational_timezone')));

        $this->postJson("/api/duty-rosters/{$roster->id}/clock-in")
            ->assertOk()->assertJsonPath('attendance_status', 'Present');
        Carbon::setTestNow(Carbon::parse('2026-08-25 16:02:00', config('app.operational_timezone')));
        $this->postJson("/api/duty-rosters/{$roster->id}/clock-out", ['handover_notes' => 'All zones normal.'])
            ->assertOk()->assertJsonPath('attendance_status', 'Clocked Out');

        $this->assertDatabaseHas('duty_attendance_events', ['duty_roster_id' => $roster->id, 'event_type' => 'Clock In']);
        $this->assertDatabaseHas('duty_attendance_events', ['duty_roster_id' => $roster->id, 'event_type' => 'Clock Out']);
        $this->assertDatabaseHas('roster_handovers', ['duty_roster_id' => $roster->id, 'notes' => 'All zones normal.']);
    }

    public function test_clock_in_after_the_grace_period_is_late(): void
    {
        [$user, $roster] = $this->dutyShift();
        Sanctum::actingAs($user);
        Carbon::setTestNow(Carbon::parse('2026-08-25 08:16:00', config('app.operational_timezone')));

        $this->postJson("/api/duty-rosters/{$roster->id}/clock-in")
            ->assertOk()->assertJsonPath('attendance_status', 'Late');
    }

    public function test_unattended_shift_is_marked_absent_and_can_receive_a_substitute(): void
    {
        [, $roster] = $this->dutyShift();
        $substitute = $this->dutyUser('substitute@example.com');
        Carbon::setTestNow(Carbon::parse('2026-08-25 08:16:00', config('app.operational_timezone')));

        app(DutyAttendanceService::class)->markOverdueShiftsAbsent();

        $this->assertDatabaseHas('duty_rosters', ['id' => $roster->id, 'attendance_status' => 'Absent']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'roster.absence_escalated']);

        $adminRole = Role::query()->create(['role_name' => 'Roster Administrator']);
        $adminRole->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'roster.manage'])->get());
        Sanctum::actingAs(User::factory()->create(['role_id' => $adminRole->id, 'user_status' => 'Active']));
        $this->postJson("/api/duty-rosters/{$roster->id}/substitute", ['user_id' => $substitute->id])
            ->assertOk()->assertJsonPath('attendance_status', 'Substituted');
        $this->assertDatabaseHas('duty_rosters', ['id' => $roster->id, 'substitute_user_id' => $substitute->id]);
    }

    public function test_authorized_admin_can_export_a_duty_report(): void
    {
        [, $roster] = $this->dutyShift();
        $adminRole = Role::query()->create(['role_name' => 'Report Administrator']);
        $adminRole->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'report.export'])->get());
        Sanctum::actingAs(User::factory()->create(['role_id' => $adminRole->id, 'user_status' => 'Active']));

        $response = $this->get('/api/reports/duty.csv?date=2026-08-25')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->assertStringContainsString((string) $roster->id, $response->streamedContent());
    }

    public function test_authorized_admin_can_export_a_duty_report_as_pdf(): void
    {
        $this->dutyShift();
        $adminRole = Role::query()->create(['role_name' => 'PDF Report Administrator']);
        $adminRole->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'report.export'])->get());
        Sanctum::actingAs(User::factory()->create(['role_id' => $adminRole->id, 'user_status' => 'Active']));

        $this->get('/api/reports/duty.pdf?date=2026-08-25')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->assertHeader('content-disposition', 'attachment; filename="smart-lab-duty-report-2026-08-25.pdf"');
    }

    /** @return array{User, DutyRoster} */
    private function dutyShift(): array
    {
        $user = $this->dutyUser('duty-attendance@example.com');
        $roster = DutyRoster::query()->create([
            'user_id' => $user->id,
            'shift_date' => '2026-08-25',
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'roster_status' => 'Scheduled',
        ]);

        return [$user, $roster];
    }

    private function dutyUser(string $email): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => 'Duty Personnel']);
        $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', ['dashboard.view', 'alert.view', 'alert.acknowledge'])->get());

        return User::factory()->create(['email' => $email, 'role_id' => $role->id, 'user_status' => 'Active']);
    }
}
