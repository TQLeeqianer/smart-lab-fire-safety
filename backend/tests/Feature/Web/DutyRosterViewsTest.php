<?php

namespace Tests\Feature\Web;

use App\Models\DutyRoster;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DutyRosterViewsTest extends TestCase
{
    use RefreshDatabase;

    public function test_roster_supports_week_month_and_list_views_with_shared_actions(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $user = User::factory()->create(['role_id' => $role->id, 'full_name' => 'Alicia Tan', 'user_status' => 'Active']);
        DutyRoster::query()->create([
            'user_id' => $user->id,
            'shift_date' => now(config('app.operational_timezone'))->toDateString(),
            'start_time' => '08:00',
            'end_time' => '16:00',
            'roster_status' => 'Scheduled',
        ]);

        Livewire::test('admin.duty-roster')
            ->assertSee('Week')
            ->assertSee('Month')
            ->assertSee('List')
            ->assertSee('Alicia Tan')
            ->set('viewMode', 'month')
            ->assertSee('apple-roster-month', false)
            ->assertSee('Alicia Tan')
            ->set('viewMode', 'list')
            ->assertSee('apple-roster-list', false)
            ->assertSee('Alicia Tan')
            ->assertSee('title="Edit shift"', false)
            ->assertSee('title="Cancel shift"', false);
    }

    public function test_picking_a_date_shows_that_week_month_and_day(): void
    {
        $this->travelTo('2026-12-31 04:00:00');
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $shift = fn (string $name, string $date) => DutyRoster::query()->create([
            'user_id' => User::factory()->create(['role_id' => $role->id, 'full_name' => $name, 'user_status' => 'Active'])->id,
            'shift_date' => $date, 'start_time' => '08:00', 'end_time' => '16:00', 'roster_status' => 'Scheduled',
        ]);
        $shift('Alicia Tan', '2027-02-10');
        $shift('Badrul Hisham', '2027-02-11');

        Livewire::test('admin.duty-roster')
            ->assertDontSee('Alicia Tan')
            ->call('goToDate', '2027-02-10')
            ->assertSee('February 8 - 14, 2027')->assertSee('is-picked', false)->assertSee('Alicia Tan')->assertSee('Badrul Hisham')
            ->set('viewMode', 'month')->assertSee('February 2027')->assertSee('Alicia Tan')
            ->set('viewMode', 'list')->assertSee('Wed, 10 Feb 2027')->assertSee('Alicia Tan')->assertDontSee('<b>Badrul Hisham</b>', false)
            ->call('goToDate', '2027-02-12')->assertSee('Nobody is on duty on this day.')
            // Half-typed years and nonsense change nothing.
            ->call('goToDate', '0002-02-12')->call('goToDate', 'soon')->assertSet('pickedDate', '2027-02-12')
            ->call('goToDate', '')->assertSet('pickedDate', '')->assertSee('Badrul Hisham')
            ->call('goToCurrentPeriod')->assertSee('December 2026')
            ->set('viewMode', 'week')->assertSee('December 28 - January 3, 2027');
    }

    public function test_roster_period_navigation_uses_the_active_view(): void
    {
        Livewire::test('admin.duty-roster')
            ->set('viewMode', 'month')
            ->call('nextPeriod')
            ->assertSet('monthOffset', 1)
            ->call('previousPeriod')
            ->assertSet('monthOffset', 0)
            ->set('viewMode', 'week')
            ->call('nextPeriod')
            ->assertSet('weekOffset', 1)
            ->call('goToCurrentPeriod')
            ->assertSet('weekOffset', 0)
            ->assertSet('monthOffset', 0);
    }
}
