<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\SystemReadiness;
use App\Support\SchedulerStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class SystemCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_says_what_is_missing_and_how_to_fix_it(): void
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        config(['mail.default' => 'log', 'services.telegram.bot_token' => null, 'services.telegram.chat_id' => null]);

        $checks = app(SystemReadiness::class)->checks('127.0.0.1')->keyBy('key');
        $this->assertSame('fail', $checks['scheduler']['status']);
        $this->assertStringContainsString('php artisan schedule:work', $checks['scheduler']['fix']);
        $this->assertSame('warn', $checks['mail']['status']);
        $this->assertSame('warn', $checks['network']['status']);
        $this->assertSame('fail', $checks['telegram']['status']);
        $this->assertSame(['warn', 'Chemistry Lab has no sensor.'], [$checks['rooms']['status'], $checks['rooms']['detail']]);
        $this->assertSame('fail', $checks['online']['status'], 'No sensors at all.');
        $this->assertSame('warn', $checks['plans']['status']);
        $this->assertSame('warn', $checks['assembly']['status']);
        $this->assertSame('optional', $checks['gemini']['status']);
        $this->assertNull(app(SystemReadiness::class)->checks('192.168.1.20')->firstWhere('key', 'network'));

        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        Livewire::actingAs($admin)->test('admin.system-check')
            ->assertSee('Background checks are running')
            ->assertSee('How to fix:')
            ->assertSee('Optional items are not counted.');

        $viewer = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'Viewer'])->id, 'user_status' => 'Active']);
        $this->actingAs($viewer)->get(route('admin.system-check'))->assertForbidden();
    }

    public function test_it_flags_demo_accounts_that_still_use_the_demo_password(): void
    {
        $admin = User::factory()->create(['email' => 'admin@smartlab.test', 'password' => Hash::make('password'), 'user_status' => 'Active']);
        User::factory()->create(['email' => 'duty@smartlab.test', 'password' => Hash::make('a-real-password'), 'user_status' => 'Active']);

        $check = app(SystemReadiness::class)->checks()->firstWhere('key', 'demo-passwords');
        $this->assertSame('fail', $check['status']);
        $this->assertStringContainsString('admin@smartlab.test still signs in with "password"', $check['detail']);
        $this->assertStringNotContainsString('duty@smartlab.test', $check['detail']);

        $admin->update(['password' => Hash::make('changed-now')]);
        $this->assertSame('ok', app(SystemReadiness::class)->checks()->firstWhere('key', 'demo-passwords')['status']);
    }

    public function test_a_known_problem_can_be_ignored_so_the_menu_stops_counting_it(): void
    {
        $admin = User::factory()->create(['email' => 'admin@smartlab.test', 'password' => Hash::make('password'), 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        $fails = fn (): int => SystemReadiness::counts(app(SystemReadiness::class)->checks())['fail'];
        $before = $fails();

        $page = Livewire::actingAs($admin)->test('admin.system-check')
            ->assertSeeHtml("wire:click=\"ignore('demo-passwords')\"")
            ->call('ignore', 'demo-passwords')
            ->assertSee('Ignored for now')
            ->assertSeeHtml("wire:click=\"stopIgnoring('demo-passwords')\"");

        $check = app(SystemReadiness::class)->checks()->firstWhere('key', 'demo-passwords');
        $this->assertSame(['ignored', 'fail'], [$check['status'], $check['was']]);
        $this->assertSame($before - 1, $fails());
        $this->assertDatabaseHas('activity_logs', ['action' => 'system_check.ignored']);

        $page->call('stopIgnoring', 'demo-passwords');
        $this->assertSame($before, $fails());

        // A check that is ready cannot be ignored, and an unknown one is refused.
        $page->call('ignore', 'no-such-check')->assertStatus(422);
    }

    public function test_an_ignored_problem_is_counted_again_if_it_is_fixed_and_comes_back(): void
    {
        $admin = User::factory()->create(['email' => 'admin@smartlab.test', 'password' => Hash::make('password'), 'user_status' => 'Active']);
        SystemReadiness::setIgnored('demo-passwords', true);
        $status = fn (): string => app(SystemReadiness::class)->checks()->firstWhere('key', 'demo-passwords')['status'];
        $this->assertSame('ignored', $status());

        $admin->update(['password' => Hash::make('changed-now')]);
        $this->assertSame('ok', $status());
        $this->assertSame([], SystemReadiness::ignored());

        $admin->update(['password' => Hash::make('password')]);
        $this->assertSame('fail', $status());
    }

    public function test_checks_turn_ready_once_things_are_in_place(): void
    {
        SchedulerStatus::markRun();
        $room = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'device_key_hash' => 'hash']);
        TelegramBotSetting::query()->create(['name' => 'Bot', 'bot_token' => 'token', 'default_chat_id' => '123', 'is_active' => true, 'tested_at' => now()]);
        $user = User::factory()->create(['user_status' => 'Active']);
        $today = now()->timezone(config('app.operational_timezone'))->startOfDay();
        foreach ([0, 1] as $day) {
            DutyRoster::query()->create(['user_id' => $user->id, 'shift_date' => Carbon::parse($today->copy()->addDays($day)->toDateString()), 'start_time' => '00:00', 'end_time' => '23:59:59', 'roster_status' => 'Scheduled']);
        }

        $checks = app(SystemReadiness::class)->checks()->keyBy('key');
        $this->assertSame('ok', $checks['scheduler']['status']);
        $this->assertSame('ok', $checks['telegram']['status']);
        $this->assertSame('ok', $checks['rooms']['status']);
        $this->assertSame('ok', $checks['keys']['status']);
        $this->assertNull($checks['keys']['fix']);
    }
}
