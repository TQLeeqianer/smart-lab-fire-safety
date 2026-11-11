<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\NotificationLog;
use App\Models\NotificationRecipient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class DutyRosterPlanningTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_shift_can_repeat_on_weekdays_and_days_that_clash_are_skipped(): void
    {
        // Monday 2 November 2026, before any shift starts.
        $this->travelTo(Carbon::parse('2026-11-02 07:00', config('app.operational_timezone')));
        $this->actingAs($this->person(['admin.access', 'roster.manage']));
        $officer = $this->person(['alert.acknowledge'], 'Hafiz Rahman');
        DutyRoster::query()->create(['user_id' => $officer->id, 'shift_date' => '2026-11-04', 'start_time' => '12:00', 'end_time' => '20:00', 'roster_status' => 'Scheduled']);

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->set('userId', $officer->id)
            ->set('shiftDate', '2026-11-02')
            ->set('startTime', '08:00')
            ->set('endTime', '16:00')
            ->set('repeat', 'weekdays')
            ->assertSee('Until')
            ->set('repeatUntil', '2026-11-13')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('showForm', false)
            ->assertSee('9 shifts assigned. Skipped 4 Nov');

        $dates = DutyRoster::query()->where('start_time', '08:00:00')->orderBy('shift_date')->get()->map(fn (DutyRoster $shift) => $shift->shift_date->format('D j'))->all();
        $this->assertSame(['Mon 2', 'Tue 3', 'Thu 5', 'Fri 6', 'Mon 9', 'Tue 10', 'Wed 11', 'Thu 12', 'Fri 13'], $dates);
    }

    public function test_repeating_needs_a_last_day_within_three_months(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 07:00', config('app.operational_timezone')));
        $this->actingAs($this->person(['admin.access', 'roster.manage']));
        $officer = $this->person(['alert.acknowledge']);

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->set('userId', $officer->id)
            ->set('shiftDate', '2026-11-02')
            ->set('repeat', 'weekly')
            ->call('save')
            ->assertHasErrors(['repeatUntil' => 'required'])
            ->set('repeatUntil', '2027-03-01')
            ->call('save')
            ->assertHasErrors('repeatUntil')
            ->set('repeatUntil', '2026-11-30')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(5, DutyRoster::query()->count(), 'Mondays 2, 9, 16, 23 and 30 November');
    }

    public function test_a_night_shift_covers_the_hours_after_midnight(): void
    {
        $timezone = config('app.operational_timezone');
        $this->travelTo(Carbon::parse('2026-11-02 12:00', $timezone));
        $this->actingAs($this->person(['admin.access', 'roster.manage']));
        $officer = $this->person(['alert.acknowledge'], 'Siti Aminah');

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->set('userId', $officer->id)
            ->set('shiftDate', '2026-11-02')
            ->set('startTime', '22:00')
            ->set('endTime', '06:00')
            ->call('save')
            ->assertHasNoErrors()
            ->set('viewMode', 'list')
            ->assertSee('22:00 - 06:00 next day');

        $shift = DutyRoster::query()->sole();
        $this->assertSame('2026-11-03 06:00', $shift->endsAt()->format('Y-m-d H:i'));
        foreach (['2026-11-02 21:59' => false, '2026-11-02 23:00' => true, '2026-11-03 03:00' => true, '2026-11-03 06:00' => false] as $moment => $onDuty) {
            $this->assertSame($onDuty, DutyRoster::query()->onDutyAt(Carbon::parse($moment, $timezone))->exists(), $moment);
        }
        $this->assertSame('Scheduled', $shift->displayStatus(Carbon::parse('2026-11-02 21:00', $timezone)));
        $this->assertSame('Active', $shift->displayStatus(Carbon::parse('2026-11-03 05:00', $timezone)));
        $this->assertSame('Completed', $shift->displayStatus(Carbon::parse('2026-11-03 07:00', $timezone)));

        // The next morning's early shift starts before the night shift ends.
        $this->assertTrue(DutyRoster::clashes($officer->id, '2026-11-03', '05:00', '09:00'));
        $this->assertFalse(DutyRoster::clashes($officer->id, '2026-11-03', '06:00', '14:00'));

        // The mobile app can book a night shift too.
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id]));
        $this->postJson('/api/duty-rosters', ['user_id' => $officer->id, 'shift_date' => '2026-11-03', 'start_time' => '05:00', 'end_time' => '09:00', 'roster_status' => 'Scheduled'])
            ->assertUnprocessable()->assertJsonValidationErrors('start_time');
        $this->postJson('/api/duty-rosters', ['user_id' => $officer->id, 'shift_date' => '2026-11-03', 'start_time' => '22:00', 'end_time' => '06:00', 'roster_status' => 'Scheduled'])
            ->assertCreated()->assertJsonPath('ends_next_day', true);
    }

    public function test_telegram_alerts_go_to_staff_on_duty_for_that_building_or_for_all(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 10:00', config('app.operational_timezone')));
        $science = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block']);
        $library = Building::query()->create(['code' => 'LIB', 'name' => 'Library']);
        $people = [];
        foreach (['science' => $science->id, 'library' => $library->id, 'everywhere' => null] as $chat => $buildingId) {
            $people[$chat] = $this->person(['alert.acknowledge']);
            DutyRoster::query()->create(['user_id' => $people[$chat]->id, 'building_id' => $buildingId, 'shift_date' => '2026-11-02', 'start_time' => '08:00', 'end_time' => '16:00', 'roster_status' => 'Scheduled']);
            NotificationRecipient::query()->create(['user_id' => $people[$chat]->id, 'display_name' => $chat, 'telegram_chat_id' => $chat, 'minimum_severity' => 'Low', 'is_active' => true]);
        }
        $room = Area::query()->create(['building_id' => $science->id, 'code' => 'SCI-101', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-SCI', 'location' => 'Bench', 'smoke_threshold' => 800, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);

        app(TelegramNotificationService::class)->send($alert);

        $this->assertEqualsCanonicalizing(['science', 'everywhere'], NotificationLog::query()->pluck('telegram_chat_id')->all());
    }

    public function test_the_form_offers_buildings_and_the_week_shows_them(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 07:00', config('app.operational_timezone')));
        $this->actingAs($this->person(['admin.access', 'roster.manage']));
        $officer = $this->person(['alert.acknowledge']);
        $science = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block']);

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->assertSee('All buildings')
            ->assertSee('Science Block')
            ->set('userId', $officer->id)
            ->set('buildingId', $science->id)
            ->set('shiftDate', '2026-11-03')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSeeInOrder(['08:00 - 16:00', 'Science Block']);

        $this->assertSame($science->id, DutyRoster::query()->sole()->building_id);
    }

    /** @param list<string> $permissions */
    private function person(array $permissions, string $name = 'Staff'): User
    {
        $role = Role::query()->create(['role_name' => 'Role '.uniqid()]);
        $role->permissions()->attach(collect($permissions)->map(fn (string $permission) => Permission::query()->firstOrCreate(['name' => $permission])->id));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => $name]);
    }
}
