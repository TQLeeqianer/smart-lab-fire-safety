<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\Profile;
use App\Mail\AccountActivatedMail;
use App\Mail\UserInvitationMail;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_anonymous_users_are_redirected_to_the_admin_login(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    public function test_the_admin_login_displays_the_apple_style_portal_elements(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Admin Portal')
            ->assertSee('Sign in to manage SafeLab operations')
            ->assertSee('Forgot your password?')
            ->assertSee('Contact system support for account assistance');
    }

    public function test_the_admin_login_links_to_the_access_request_form(): void
    {
        // Staff without an account had no way to find the request form: nothing linked to it.
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Request access')
            ->assertSee(route('access-request.create'), false);
        $this->get(route('access-request.create'))->assertOk()->assertSee('Return to sign in');
    }

    public function test_keep_me_signed_in_outlives_the_session_until_the_password_changes(): void
    {
        $user = $this->makeUser('System Administrator', 'Active');
        $user->update(['password' => 'first-secret-1']);
        $cookie = Auth::guard('web')->getRecallerName();

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'first-secret-1'])->assertCookieMissing($cookie);
        $kept = $this->post('/admin/login', ['email' => $user->email, 'password' => 'first-secret-1', 'remember' => '1'])->assertCookie($cookie)->getCookie($cookie)->getValue();

        // Hours later the session is gone, but the phone still has the cookie.
        $this->newVisit();
        $this->withCookie($cookie, $kept)->get('/admin/dashboard')->assertOk();

        // Changing the password signs out every other device that was kept signed in.
        Livewire::actingAs($user->refresh())->test(Profile::class)
            ->set('currentPassword', 'first-secret-1')->set('newPassword', 'second-secret-2')->set('newPasswordConfirmation', 'second-secret-2')
            ->call('changePassword')->assertHasNoErrors();
        $this->newVisit();
        $this->withCookie($cookie, $kept)->get('/admin/dashboard')->assertRedirect('/admin/login');
    }

    private function newVisit(): void
    {
        $this->flushSession();
        Auth::forgetGuards();
    }

    public function test_an_active_administrator_can_open_the_dashboard(): void
    {
        $administrator = $this->makeUser('System Administrator', 'Active');

        $this->actingAs($administrator)->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('apple-sidebar', false)
            ->assertSee('apple-dashboard', false)
            ->assertSee('appleMenuToggle', false);
    }

    public function test_duty_personnel_are_forbidden_from_the_admin_dashboard(): void
    {
        $dutyPersonnel = $this->makeUser('Duty Personnel', 'Active');

        $this->actingAs($dutyPersonnel)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_inactive_administrators_cannot_open_the_dashboard(): void
    {
        $administrator = $this->makeUser('System Administrator', 'Inactive');

        $this->actingAs($administrator)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_successful_admin_login_and_logout_are_audited(): void
    {
        $administrator = $this->makeUser('System Administrator', 'Active');
        $administrator->update(['email' => 'audit-admin@example.test', 'password' => 'password']);

        $this->post('/admin/login', [
            'email' => 'audit-admin@example.test',
            'password' => 'password',
        ])->assertRedirect('/admin/dashboard');
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $administrator->id,
            'action' => 'auth.admin_login',
        ]);

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $administrator->id,
            'action' => 'auth.admin_logout',
        ]);
    }

    public function test_invitation_activation_page_uses_the_safelab_account_setup_interface(): void
    {
        $inviter = $this->makeUser('System Administrator', 'Active');
        $dutyRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $token = 'styled-invitation-token';
        UserInvitation::query()->create([
            'role_id' => $dutyRole->id,
            'invited_by' => $inviter->id,
            'full_name' => 'Mandy Chua',
            'email' => 'mandy@example.test',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
        ]);

        $this->get("/activate-account/{$token}")
            ->assertOk()
            ->assertSee('apple-activation-page', false)
            ->assertSee('Activate your SafeLab account')
            ->assertSee('Mandy Chua')
            ->assertSee('mandy@example.test')
            ->assertSee('Duty Personnel')
            ->assertSee('Minimum 8 characters')
            ->assertSee('This secure invitation expires')
            ->assertSee('aria-label="Show password"', false)
            ->assertSee('aria-label="Show password confirmation"', false)
            ->assertSee('data-lucide="arrow-right"', false);
    }

    public function test_invitation_email_renders_the_secure_account_details(): void
    {
        $html = (new UserInvitationMail(
            recipientName: 'Mandy Chua',
            roleName: 'Duty Personnel',
            activationUrl: 'https://safelab.example/activate-account/secure-token',
            expiresAt: '03 Oct 2026, 09:00',
        ))->render();

        $this->assertStringContainsString('Activate your SafeLab account', $html);
        $this->assertStringContainsString('Mandy Chua', $html);
        $this->assertStringContainsString('Duty Personnel', $html);
        $this->assertStringContainsString('https://safelab.example/activate-account/secure-token', $html);
        $this->assertStringContainsString('03 Oct 2026, 09:00', $html);
    }

    public function test_administrator_activation_returns_to_admin_login_and_is_audited(): void
    {
        $inviter = $this->makeUser('System Administrator', 'Active');
        $role = $inviter->role;
        $token = 'administrator-invitation-token';
        $invitation = UserInvitation::query()->create([
            'role_id' => $role->id,
            'invited_by' => $inviter->id,
            'full_name' => 'New Administrator',
            'email' => 'new-admin@example.test',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->post("/activate-account/{$token}", [
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ])->assertRedirect('/admin/login');

        $this->assertDatabaseHas('activity_logs', [
            'action' => 'invitation.accepted',
            'subject_id' => $invitation->id,
        ]);
    }

    public function test_duty_personnel_activation_shows_flutter_login_instructions(): void
    {
        Mail::fake();
        $inviter = $this->makeUser('System Administrator', 'Active');
        $dutyRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $token = 'duty-invitation-token';
        UserInvitation::query()->create([
            'role_id' => $dutyRole->id,
            'invited_by' => $inviter->id,
            'full_name' => 'New Duty Officer',
            'email' => 'new-duty@example.test',
            'phone_number' => '+60 11-2222 3333',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->post("/activate-account/{$token}", [
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ])->assertRedirect('/activate-account/complete');

        $this->get('/activate-account/complete')
            ->assertOk()
            ->assertSee('SafeLab Monitor mobile app')
            ->assertDontSee('Admin Portal');

        Mail::assertSent(AccountActivatedMail::class, function ($mail): bool {
            return $mail->hasTo('new-duty@example.test')
                && $mail->recipientName === 'New Duty Officer'
                && $mail->roleName === 'Duty Personnel';
        });
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.activation_email_previewed']);
    }

    public function test_activation_sends_the_configured_whatsapp_template(): void
    {
        Mail::fake();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.activated']]], 200)]);
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456789',
            'services.whatsapp.api_version' => 'v22.0',
            'services.whatsapp.activation_template' => 'safelab_account_activated',
            'services.whatsapp.language' => 'en_US',
        ]);

        $inviter = $this->makeUser('System Administrator', 'Active');
        $dutyRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $token = 'whatsapp-activation-token';
        UserInvitation::query()->create([
            'role_id' => $dutyRole->id,
            'invited_by' => $inviter->id,
            'full_name' => 'WhatsApp Officer',
            'email' => 'whatsapp@example.test',
            'phone_number' => '+60 12-345 6789',
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDay(),
        ]);

        $this->post("/activate-account/{$token}", [
            'password' => 'secure-password',
            'password_confirmation' => 'secure-password',
        ])->assertRedirect('/activate-account/complete');

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://graph.facebook.com/v22.0/123456789/messages'
                && $request['to'] === '60123456789'
                && $request['template']['name'] === 'safelab_account_activated';
        });
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.whatsapp_sent']);
    }

    private function makeUser(string $roleName, string $status): User
    {
        $role = Role::query()->create([
            'role_name' => $roleName,
            'description' => $roleName,
        ]);

        return User::factory()->create([
            'role_id' => $role->id,
            'user_status' => $status,
        ]);
    }
}
