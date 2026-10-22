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
            'shift_date' => today(),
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
