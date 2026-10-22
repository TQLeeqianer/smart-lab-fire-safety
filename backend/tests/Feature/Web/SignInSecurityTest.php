<?php

namespace Tests\Feature\Web;

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\SignInSecurity;
use App\Services\SystemReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SignInSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';

    private const IPHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-22 10:00:00');
    }

    public function test_wrong_passwords_and_refused_sign_ins_are_logged_for_real_accounts_only(): void
    {
        $admin = $this->admin('siti@lab.test');
        $student = User::factory()->create(['email' => 'student@lab.test', 'password' => 'password', 'role_id' => Role::query()->create(['role_name' => 'Student'])->id, 'user_status' => 'Active']);

        $this->signIn('siti@lab.test', 'wrong-one', self::IPHONE, '10.0.0.9')->assertSessionHasErrors('email');
        $this->signIn('nobody@lab.test', 'whatever')->assertSessionHasErrors('email');
        $this->signIn('student@lab.test', 'password')->assertSessionHasErrors('email');
        $this->assertGuest();

        $failed = ActivityLog::query()->where('action', 'auth.login_failed')->sole();
        $this->assertSame([$admin->id, null, '10.0.0.9', 'Safari on iPhone or iPad'], [$failed->subject_id, $failed->user_id, $failed->ip_address, SignInSecurity::device($failed->user_agent)]);
        $this->assertSame($student->id, ActivityLog::query()->where('action', 'auth.login_denied')->sole()->subject_id);
        $this->assertSame(2, ActivityLog::query()->count());

        $this->signIn('siti@lab.test', 'password')->assertRedirect();
        $this->assertAuthenticatedAs($admin);
    }

    public function test_the_profile_lists_recent_sign_ins_and_warns_about_wrong_passwords_since_the_last_visit(): void
    {
        $admin = $this->admin('siti@lab.test');
        $this->log($admin, 'auth.admin_login', self::CHROME, '192.168.1.20', now()->subDays(3));
        $this->log($admin, 'auth.login_failed', self::IPHONE, '10.0.0.9', now()->subDays(5));
        $this->log($admin, 'auth.login_failed', self::IPHONE, '10.0.0.9', now()->subHours(2));
        $this->log($admin, 'auth.login_failed', self::IPHONE, '10.0.0.9', now()->subHour());
        $this->log($admin, 'auth.admin_login', self::IPHONE, '10.0.0.9', now()->subMinutes(5));

        $recent = app(SignInSecurity::class)->recentFor($admin);
        $this->assertSame(['Signed in', 'Wrong password', 'Wrong password', 'Signed in', 'Wrong password'], $recent->pluck('label')->all());
        $this->assertSame([true, false], [$recent[0]['new'], $recent[3]['new']]);
        // Only the wrong passwords after the visit before this one count; the one five days ago was before it.
        $this->assertSame(['count' => 2, 'ip' => '10.0.0.9'], collect(app(SignInSecurity::class)->failuresSinceLastVisit($admin))->only('count', 'ip')->all());

        Livewire::actingAs($admin)->test('admin.profile')
            ->assertSee('2 wrong passwords on your account since you last signed in')
            ->assertSee('Last try 1 hour ago from 10.0.0.9')
            ->assertSeeInOrder(['Recent sign-ins', 'Signed in', 'New device', 'Safari on iPhone or iPad · 10.0.0.9', 'Wrong password', 'Chrome on Windows · 192.168.1.20']);

        // After the next sign-in the warning goes away.
        $this->log($admin, 'auth.admin_login', self::IPHONE, '10.0.0.9', now());
        Livewire::actingAs($admin)->test('admin.profile')->assertDontSee('since you last signed in');
    }

    public function test_administrators_are_told_on_home_and_in_system_check_when_an_account_is_being_guessed(): void
    {
        $admin = $this->admin('siti@lab.test');
        $target = User::factory()->create(['full_name' => 'Ravi Kumar', 'email' => 'ravi@lab.test', 'role_id' => $admin->role_id, 'user_status' => 'Active']);
        foreach (range(1, 4) as $i) {
            $this->log($target, 'auth.login_failed', self::IPHONE, '10.0.0.9', now()->subHours($i));
        }
        $this->log($target, 'auth.login_failed', self::IPHONE, '10.0.0.9', now()->subDays(2));
        $this->assertTrue(app(SignInSecurity::class)->underAttack()->isEmpty());
        $this->assertSame('ok', app(SystemReadiness::class)->checks()->firstWhere('key', 'sign-ins')['status']);

        $this->log($target, 'auth.login_failed', self::CHROME, '10.0.0.7', now()->subMinutes(10));
        $check = app(SystemReadiness::class)->checks()->firstWhere('key', 'sign-ins');
        $this->assertSame('warn', $check['status']);
        $this->assertSame('Ravi Kumar (ravi@lab.test): 5 wrong passwords, last 10 minutes ago from 10.0.0.7, 10.0.0.9.', $check['detail']);
        $this->assertSame(route('admin.users', ['search' => 'ravi@lab.test']), $check['url']);

        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee("5 wrong passwords on Ravi Kumar's account in 24 hours");

        // Staff who cannot manage people are not shown other people's accounts.
        $role = Role::query()->create(['role_name' => 'Duty Staff']);
        $role->permissions()->attach(collect(['admin.access', 'dashboard.view', 'alert.view'])->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name])->id));
        Livewire::actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']))->test('admin.dashboard')->assertDontSee('Ravi Kumar');
    }

    private function signIn(string $email, string $password, string $agent = self::CHROME, string $ip = '127.0.0.1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->withHeader('User-Agent', $agent)
            ->post(route('admin.login.store'), ['email' => $email, 'password' => $password]);
    }

    private function log(User $user, string $action, string $agent, string $ip, Carbon $at): void
    {
        ActivityLog::query()->create(['user_id' => $action === 'auth.login_failed' ? null : $user->id, 'action' => $action, 'subject_type' => $user->getMorphClass(), 'subject_id' => $user->id, 'ip_address' => $ip, 'user_agent' => $agent, 'created_at' => $at]);
    }

    private function admin(string $email): User
    {
        return User::factory()->create(['full_name' => 'Siti Aminah', 'email' => $email, 'password' => 'password', 'role_id' => Role::query()->firstOrCreate(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
    }
}
