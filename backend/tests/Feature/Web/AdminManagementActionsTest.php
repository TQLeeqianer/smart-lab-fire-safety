<?php

namespace Tests\Feature\Web;

use App\Mail\UserInvitationMail;
use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\DutyRoster;
use App\Models\NotificationLog;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AdminManagementActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_can_change_a_users_role_and_status(): void
    {
        $administratorRole = $this->role('System Administrator');
        $dutyRole = $this->role('Duty Personnel');
        $user = User::factory()->create(['role_id' => $dutyRole->id, 'user_status' => 'Active']);

        Livewire::test('admin.users-roles')
            ->call('edit', $user->id)
            ->set('roleId', $administratorRole->id)
            ->set('userStatus', 'Inactive')
            ->set('staffId', 'SL-OPS-0021')
            ->set('department', 'Laboratory Safety')
            ->set('jobTitle', 'Safety Operations Manager')
            ->set('phoneNumber', '+60112223333')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'role_id' => $administratorRole->id,
            'user_status' => 'Inactive',
            'staff_id' => 'SL-OPS-0021',
            'department' => 'Laboratory Safety',
            'job_title' => 'Safety Operations Manager',
            'phone_number' => '+60112223333',
        ]);
    }

    public function test_an_administrator_can_assign_a_duty_shift(): void
    {
        $user = User::factory()->create(['role_id' => $this->role('Duty Personnel')->id, 'user_status' => 'Active']);

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->set('userId', $user->id)
            ->set('shiftDate', today()->addDay()->toDateString())
            ->set('startTime', '08:00')
            ->set('endTime', '16:00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(DutyRoster::query()
            ->where('user_id', $user->id)
            ->whereDate('shift_date', today()->addDay())
            ->where('roster_status', 'Scheduled')
            ->exists());
        $this->assertDatabaseHas('activity_logs', ['action' => 'roster.created']);
    }

    public function test_an_administrator_cannot_assign_a_non_duty_user_to_a_shift(): void
    {
        $user = User::factory()->create(['role_id' => $this->role('System Administrator')->id, 'user_status' => 'Active']);

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->set('userId', $user->id)
            ->set('shiftDate', today()->toDateString())
            ->set('startTime', '08:00')
            ->set('endTime', '16:00')
            ->call('save')
            ->assertHasErrors(['userId']);
    }

    public function test_the_duty_roster_can_return_to_the_current_week(): void
    {
        Livewire::test('admin.duty-roster')
            ->set('weekOffset', 2)
            ->call('goToCurrentWeek')
            ->assertSet('weekOffset', 0);
    }

    public function test_assign_personnel_opens_a_visible_form_and_confirms_a_saved_shift(): void
    {
        $user = User::factory()->create(['role_id' => $this->role('Duty Personnel')->id, 'user_status' => 'Active']);

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->assertSet('showForm', true)
            ->assertSee('Assign Personnel')
            ->set('userId', $user->id)
            ->set('shiftDate', today()->addDay()->toDateString())
            ->set('startTime', '08:00')
            ->set('endTime', '16:00')
            ->call('save')
            ->assertSet('showForm', false)
            ->assertSet('successMessage', 'Shift assigned successfully.');
    }

    public function test_editing_a_scheduled_shift_preserves_the_status_and_confirms_the_update(): void
    {
        $user = User::factory()->create(['role_id' => $this->role('Duty Personnel')->id, 'user_status' => 'Active']);
        $roster = DutyRoster::query()->create([
            'user_id' => $user->id,
            'shift_date' => today()->addDay(),
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'roster_status' => 'Scheduled',
        ]);

        Livewire::test('admin.duty-roster')
            ->call('edit', $roster->id)
            ->assertSet('rosterStatus', 'Scheduled')
            ->set('endTime', '17:00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('successMessage', 'Shift updated successfully.');

        $this->assertDatabaseHas('duty_rosters', [
            'id' => $roster->id,
            'roster_status' => 'Scheduled',
            'end_time' => '17:00:00',
        ]);
    }

    public function test_shift_cards_render_compact_accessible_icon_actions(): void
    {
        $user = User::factory()->create([
            'role_id' => $this->role('Duty Personnel')->id,
            'full_name' => 'Alicia Tan',
            'user_status' => 'Active',
        ]);
        $roster = DutyRoster::query()->create([
            'user_id' => $user->id,
            'shift_date' => now(config('app.operational_timezone'))->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'roster_status' => 'Scheduled',
        ]);

        Livewire::test('admin.duty-roster')
            ->assertSee('apple-shift-actions', false)
            ->assertSee('apple-shift-action apple-shift-action--edit', false)
            ->assertSee('aria-label="Edit shift for '.$user->full_name.'"', false)
            ->assertSee('data-lucide="pencil"', false)
            ->assertSee('apple-shift-action apple-shift-action--cancel', false)
            ->assertSee('aria-label="Cancel shift for '.$user->full_name.'"', false)
            ->assertSee('data-lucide="calendar-x"', false);
    }

    public function test_create_invitation_returns_a_visible_activation_link(): void
    {
        Mail::fake();
        $administrator = User::factory()->create([
            'role_id' => $this->role('System Administrator')->id,
            'user_status' => 'Active',
        ]);
        $this->actingAs($administrator);
        $role = $this->role('Duty Personnel');

        Livewire::test('admin.users-roles')
            ->call('openInvitationForm')
            ->assertSet('showInvitationForm', true)
            ->set('invitationName', 'New Duty Officer')
            ->set('invitationEmail', 'new.officer@example.test')
            ->set('invitationPhone', '+60112223333')
            ->set('invitationRoleId', $role->id)
            ->call('invite')
            ->assertHasNoErrors()
            ->assertSet('showInvitationForm', false)
            ->assertSet('successMessage', 'Invitation created. Email recorded in the development mail log; copy the link for delivery.')
            ->assertSee('Copy activation link');

        $this->assertTrue(UserInvitation::query()->where('email', 'new.officer@example.test')->exists());
        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail): bool {
            return $mail->hasTo('new.officer@example.test')
                && $mail->roleName === 'Duty Personnel'
                && str_contains($mail->activationUrl, '/activate-account/');
        });
        $this->assertDatabaseHas('activity_logs', ['action' => 'invitation.email_previewed']);
    }

    public function test_email_delivery_failure_preserves_the_manual_activation_link(): void
    {
        $administrator = User::factory()->create([
            'role_id' => $this->role('System Administrator')->id,
            'user_status' => 'Active',
        ]);
        $role = $this->role('Duty Personnel');
        $this->actingAs($administrator);
        Mail::shouldReceive('to')->once()->andThrow(new \RuntimeException('SMTP unavailable'));

        Livewire::test('admin.users-roles')
            ->call('openInvitationForm')
            ->set('invitationName', 'Fallback Officer')
            ->set('invitationEmail', 'fallback.officer@example.test')
            ->set('invitationRoleId', $role->id)
            ->call('invite')
            ->assertHasNoErrors()
            ->assertSet('successMessage', 'Invitation created, but email delivery failed. Copy the activation link manually.')
            ->assertSet('invitationUrl', fn (?string $url): bool => str_contains((string) $url, '/activate-account/'));

        $this->assertDatabaseHas('user_invitations', ['email' => 'fallback.officer@example.test']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'invitation.email_failed']);
    }

    public function test_invitation_sends_the_configured_whatsapp_template(): void
    {
        Mail::fake();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.invited']]], 200)]);
        config([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456789',
            'services.whatsapp.api_version' => 'v22.0',
            'services.whatsapp.invitation_template' => 'safelab_account_invitation',
            'services.whatsapp.language' => 'en_US',
        ]);

        $administrator = User::factory()->create([
            'role_id' => $this->role('System Administrator')->id,
            'user_status' => 'Active',
        ]);
        $this->actingAs($administrator);

        Livewire::test('admin.users-roles')
            ->call('openInvitationForm')
            ->set('invitationName', 'WhatsApp Invitee')
            ->set('invitationEmail', 'whatsapp.invitee@example.test')
            ->set('invitationPhone', '+60 12-345 6789')
            ->set('invitationRoleId', $this->role('Duty Personnel')->id)
            ->call('invite')
            ->assertHasNoErrors()
            ->assertSet('successMessage', 'Invitation created. Email recorded in the development mail log; copy the link for delivery. WhatsApp invitation sent.');

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://graph.facebook.com/v22.0/123456789/messages'
                && $request['to'] === '60123456789'
                && $request['template']['name'] === 'safelab_account_invitation';
        });
        $this->assertDatabaseHas('activity_logs', ['action' => 'invitation.whatsapp_sent']);
    }

    public function test_alert_filters_and_details_use_the_selected_alert_data(): void
    {
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-020'));
        $highAlert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Low Battery', 'severity_level' => 'Low', 'alert_status' => 'Resolved', 'triggered_at' => now()->subHour()]);

        Livewire::test('admin.alerts')
            ->set('severity', 'High')
            ->set('nodeId', $node->id)
            ->call('selectAlert', $highAlert->id)
            ->assertSee('High Temperature')
            ->assertDontSee('Low Battery')
            ->assertSee('Trigger Reading')
            ->assertSee('is-critical', false);
    }

    public function test_alert_list_starts_compact_and_only_opens_details_after_selection(): void
    {
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-COMPACT'));
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'Compact Smoke Alert',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);

        Livewire::test('admin.alerts')
            ->assertSeeHtml('apple-alert-card--compact')
            ->assertSee('Select an alert to inspect its details.')
            ->call('selectAlert', $alert->id)
            ->assertSee('ID: AL-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT));
    }

    public function test_notification_log_status_filter_uses_telegram_delivery_status(): void
    {
        $user = User::factory()->create(['role_id' => $this->role('Duty Personnel')->id, 'full_name' => 'Ason']);
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-021'));
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Smoke Alert', 'severity_level' => 'Warning', 'alert_status' => 'New', 'triggered_at' => now()]);
        NotificationLog::query()->create(['alert_id' => $alert->id, 'user_id' => $user->id, 'telegram_chat_id' => '111', 'message_status' => 'sent', 'sent_at' => now()]);
        NotificationLog::query()->create(['alert_id' => $alert->id, 'telegram_chat_id' => '222', 'message_status' => 'failed', 'sent_at' => now()]);

        Livewire::test('admin.notification-logs')
            ->set('status', 'sent')
            ->assertSee('Ason')
            ->assertDontSee('222');
    }

    public function test_an_administrator_can_retry_a_failed_telegram_notification(): void
    {
        config(['services.telegram.chat_id' => '123', 'services.telegram.bot_token' => 'test-token']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-RETRY'));
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Smoke Alert', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);
        $log = NotificationLog::query()->create(['alert_id' => $alert->id, 'telegram_chat_id' => '123', 'message_status' => 'failed', 'attempt_count' => 1]);

        Livewire::test('admin.notification-logs')
            ->call('retry', $log->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('notification_logs', ['id' => $log->id, 'message_status' => 'sent', 'attempt_count' => 2]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'notification.retried', 'subject_id' => $log->id]);
    }

    public function test_audit_log_tab_shows_recorded_management_actions(): void
    {
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-AUDIT'));
        ActivityLog::query()->create([
            'action' => 'sensor_node.updated',
            'subject_type' => $node->getMorphClass(),
            'subject_id' => $node->id,
            'metadata' => ['node_code' => $node->node_code],
            'created_at' => now(),
        ]);

        Livewire::test('admin.notification-logs')
            ->set('logView', 'audit')
            ->assertSee('Audit Logs')
            ->assertSee('Sensor changed')
            ->assertSee('NODE-AUDIT')
            ->assertSee('SensorNode #'.$node->id);
    }

    private function role(string $name): Role
    {
        return Role::query()->firstOrCreate(['role_name' => $name], ['description' => $name]);
    }

    private function nodeAttributes(string $nodeCode): array
    {
        return ['node_code' => $nodeCode, 'location' => 'Testing Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active'];
    }
}
