<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\UsersRoles;
use App\Mail\PasswordResetMail;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\SignInSecurity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Forgot password: the link on the sign-in page and in the app, the emailed link, and the administrator's button. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Mail::fake();
    }

    public function test_the_sign_in_page_links_to_the_forgot_password_page(): void
    {
        // It used to be a mailto: link to an address nobody reads.
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee(route('password.request'), false)
            ->assertDontSee('mailto:support@safelab.test', false);
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Forgot your password?')
            ->assertSee('Email me a link')
            ->assertSee('Back to sign in');
    }

    public function test_an_active_account_gets_a_link_and_everyone_sees_the_same_answer(): void
    {
        $staff = $this->user([], 'Active', 'lim@example.test');
        $this->user([], 'Inactive', 'gone@example.test');

        foreach (['lim@example.test', 'nobody@example.test', 'gone@example.test'] as $email) {
            $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
                ->assertRedirect(route('password.request'))
                ->assertSessionHas('status', 'If that email belongs to an active SafeLab account, a link to set a new password is on its way. Check your inbox and spam folder.');
        }

        Mail::assertSent(PasswordResetMail::class, 1);
        Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo('lim@example.test')
            && str_contains($mail->resetUrl, '/reset-password/')
            && $mail->minutes === 60);
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.password_reset_requested', 'subject_id' => $staff->id]);
    }

    public function test_a_link_asked_for_on_the_server_computer_opens_on_a_phone(): void
    {
        config(['app.url' => 'https://lab.example.test']);
        Http::fake(['lab.example.test/up' => Http::response('ok')]);
        $this->user([], 'Active', 'lim@example.test');

        $this->post('http://127.0.0.1:8000/forgot-password', ['email' => 'lim@example.test'])->assertSessionHas('status');

        Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail) => str_starts_with($mail->resetUrl, 'https://lab.example.test/reset-password/'));
    }

    public function test_asking_twice_within_a_minute_sends_one_email(): void
    {
        $this->user([], 'Active', 'lim@example.test');

        $this->post(route('password.email'), ['email' => 'lim@example.test'])->assertSessionHas('status');
        $this->post(route('password.email'), ['email' => 'lim@example.test'])->assertSessionHas('status');

        Mail::assertSent(PasswordResetMail::class, 1);
    }

    public function test_wrong_passwords_do_not_block_asking_for_a_link_and_the_other_way_round(): void
    {
        // The limits used to share one counter per network address, so five wrong passwords also blocked the
        // forgot-password form, and asking for links blocked signing in on the app.
        $this->user([], 'Active', 'lim@example.test');
        foreach (range(1, 5) as $attempt) {
            $this->post(route('admin.login.store'), ['email' => 'lim@example.test', 'password' => 'wrong-'.$attempt]);
        }
        $this->post(route('admin.login.store'), ['email' => 'lim@example.test', 'password' => 'wrong'])->assertTooManyRequests();

        $this->post(route('password.email'), ['email' => 'lim@example.test'])->assertSessionHas('status');
        Mail::assertSent(PasswordResetMail::class, 1);

        $this->travel(2)->minutes();
        foreach (range(1, 4) as $attempt) { // the form's own limit is 5 in 10 minutes
            $this->post(route('password.email'), ['email' => 'someone'.$attempt.'@example.test'])->assertSessionHas('status');
        }
        $this->post(route('password.email'), ['email' => 'one-more@example.test'])->assertTooManyRequests();
        $this->postJson('/api/login', ['email' => 'lim@example.test', 'password' => 'password', 'device_name' => 'phone'])->assertOk();
    }

    public function test_the_link_sets_a_new_password_signs_the_app_out_and_works_only_once(): void
    {
        $staff = $this->user([], 'Active', 'lim@example.test');
        $staff->createToken('phone');
        [$token, $email] = $this->requestLink('lim@example.test');

        $this->get(route('password.reset', ['token' => $token, 'email' => $email]))
            ->assertOk()
            ->assertSee('Set a new password')
            ->assertSee('value="lim@example.test"', false)
            ->assertSee('This link works once, for 60 minutes');

        $this->post(route('password.update'), ['token' => $token, 'email' => $email, 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])
            ->assertRedirect(route('password.done'));
        $this->get(route('password.done'))->assertOk()->assertSee('Open the SafeLab Monitor app');

        $staff->refresh();
        $this->assertTrue(Hash::check('new-secret-9', $staff->password));
        $this->assertSame(0, $staff->tokens()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'auth.password_reset', 'subject_id' => $staff->id, 'user_id' => $staff->id]);

        // The same link cannot be used again, and its page says so before anyone types a password.
        $this->get(route('password.reset', ['token' => $token, 'email' => $email]))
            ->assertOk()
            ->assertSee('This link is not valid any more.')
            ->assertSee('Ask for a new link')
            ->assertDontSee('Save new password');
        $this->from(route('password.reset', ['token' => $token, 'email' => $email]))
            ->post(route('password.update'), ['token' => $token, 'email' => $email, 'password' => 'another-one-1', 'password_confirmation' => 'another-one-1'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('new-secret-9', $staff->fresh()->password));
    }

    public function test_an_administrator_goes_back_to_sign_in_and_can_use_the_new_password(): void
    {
        $admin = $this->user(['admin.access', 'dashboard.view'], 'Active', 'chan@example.test');
        [$token, $email] = $this->requestLink('chan@example.test');

        $this->post(route('password.update'), ['token' => $token, 'email' => $email, 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHas('status', 'Password changed. Sign in with your new password.');
        $this->get(route('admin.login'))->assertSee('Password changed. Sign in with your new password.');

        $this->post(route('admin.login.store'), ['email' => 'chan@example.test', 'password' => 'new-secret-9'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($admin);
        $this->assertSame('Password changed with an emailed link', app(SignInSecurity::class)->recentFor($admin)->last()['label']);
    }

    public function test_a_wrong_or_mismatched_reset_is_refused_and_keeps_the_old_password(): void
    {
        $staff = $this->user([], 'Active', 'lim@example.test');
        [$token, $email] = $this->requestLink('lim@example.test');

        $this->post(route('password.update'), ['token' => 'not-the-token', 'email' => $email, 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])
            ->assertSessionHasErrors(['email' => 'This link is not valid any more. It may have expired or been used already. Ask for a new one.']);
        $this->post(route('password.update'), ['token' => $token, 'email' => $email, 'password' => 'new-secret-9', 'password_confirmation' => 'different-9'])
            ->assertSessionHasErrors('password');
        $this->post(route('password.update'), ['token' => $token, 'email' => $email, 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('password', $staff->fresh()->password));
    }

    public function test_a_link_stops_working_after_an_hour_or_when_the_account_is_deactivated(): void
    {
        $staff = $this->user([], 'Active', 'lim@example.test');
        [$token, $email] = $this->requestLink('lim@example.test');

        $this->travel(61)->minutes();
        $this->post(route('password.update'), ['token' => $token, 'email' => $email, 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])
            ->assertSessionHasErrors('email');

        [$token] = $this->requestLink('lim@example.test');
        $staff->update(['user_status' => 'Inactive']);
        $this->post(route('password.update'), ['token' => $token, 'email' => $email, 'password' => 'new-secret-9', 'password_confirmation' => 'new-secret-9'])
            ->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('password', $staff->fresh()->password));
    }

    public function test_an_administrator_can_send_a_link_from_people_and_access(): void
    {
        $admin = $this->user(['admin.access', 'user.manage']);
        $staff = $this->user([], 'Active', 'lim@example.test');

        // No real email on this server (tests use the array mailer): the link is shown to copy.
        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->call('edit', $staff->id)
            ->assertSee('Send password reset link')
            ->call('sendPasswordReset')
            ->assertHasNoErrors()
            ->assertSet('resetUrl', fn (?string $url) => str_contains((string) $url, '/reset-password/'))
            ->assertSee('Copy link');
        Mail::assertSent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo('lim@example.test'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.password_reset_link', 'subject_id' => $staff->id, 'user_id' => $admin->id]);

        // With real email the administrator never sees the link.
        config(['mail.default' => 'smtp']);
        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->call('edit', $staff->id)
            ->call('sendPasswordReset')
            ->assertSet('resetUrl', null)
            ->assertSet('resetMessage', 'Email sent to lim@example.test. The link works once, for 60 minutes.');
    }

    public function test_only_super_admins_can_send_a_link_to_a_super_admin_and_never_to_inactive_accounts(): void
    {
        $admin = $this->user(['admin.access', 'user.manage']);
        $superRole = Role::query()->create(['role_name' => 'Super Admin', 'is_super_admin' => true]);
        $super = User::factory()->create(['role_id' => $superRole->id, 'user_status' => 'Active']);
        $inactive = $this->user([], 'Inactive');

        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->call('edit', $super->id)->call('sendPasswordReset')->assertHasErrors('passwordReset');
        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->call('edit', $inactive->id)->assertDontSee('Send password reset link')
            ->call('sendPasswordReset')->assertHasErrors('passwordReset');
        Mail::assertNothingSent();
        $this->assertSame(0, ActivityLog::query()->where('action', 'user.password_reset_link')->count());

        $otherSuper = User::factory()->create(['role_id' => $superRole->id, 'user_status' => 'Active']);
        Livewire::actingAs($otherSuper)->test(UsersRoles::class)
            ->call('edit', $super->id)->call('sendPasswordReset')->assertHasNoErrors();
        Mail::assertSent(PasswordResetMail::class, 1);
    }

    /** @return array{string, string} the token and email from the emailed link */
    private function requestLink(string $email): array
    {
        $this->travel(2)->minutes(); // past the one-email-a-minute limit
        $this->post(route('password.email'), ['email' => $email]);
        $mail = Mail::sent(PasswordResetMail::class, fn (PasswordResetMail $mail) => $mail->hasTo($email))->last();
        $this->assertNotNull($mail, 'No reset email was sent.');
        $parts = parse_url($mail->resetUrl);
        parse_str($parts['query'] ?? '', $query);

        return [basename($parts['path']), $query['email']];
    }

    /** @param list<string> $permissions */
    private function user(array $permissions = [], string $status = 'Active', ?string $email = null): User
    {
        $role = Role::query()->create(['role_name' => 'Role '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(array_filter(['role_id' => $role->id, 'user_status' => $status, 'email' => $email]));
    }
}
