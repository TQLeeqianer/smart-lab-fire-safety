<?php

namespace Tests\Feature;

use App\Mail\UserInvitationMail;
use App\Models\AccessRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AccessRequestLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_person_can_request_access_with_normalized_identity_fields(): void
    {
        $this->post('/request-access', [
            'full_name' => '  Ason Lee  ',
            'email' => ' ASON@Example.COM ',
            'phone_number' => '+60 12-345 6789',
            'staff_id' => ' sl-duty-002 ',
            'department' => 'Laboratory Safety',
        ])->assertRedirect('/request-access/submitted');

        $this->assertDatabaseHas('access_requests', [
            'full_name' => 'Ason Lee',
            'email_normalized' => 'ason@example.com',
            'phone_normalized' => '60123456789',
            'staff_id_normalized' => 'SLDUTY002',
            'status' => 'Pending',
        ]);
    }

    public function test_existing_or_pending_identity_cannot_submit_another_request(): void
    {
        User::factory()->create([
            'email' => 'person@example.com',
            'phone_number' => '+60112223333',
            'staff_id' => 'SL-DUTY-003',
        ]);

        $this->from('/request-access')->post('/request-access', [
            'full_name' => 'Another Person',
            'email' => 'new@example.com',
            'phone_number' => '011-222-3333',
            'staff_id' => 'OTHER-001',
        ])->assertRedirect('/request-access')->assertSessionHasErrors('identity');

        AccessRequest::query()->create([
            'full_name' => 'Pending Person',
            'email' => 'pending@example.com',
            'email_normalized' => 'pending@example.com',
            'phone_number' => '+60129998888',
            'phone_normalized' => '60129998888',
            'staff_id' => 'SL-004',
            'staff_id_normalized' => 'SL004',
            'status' => 'Pending',
        ]);

        $this->from('/request-access')->post('/request-access', [
            'full_name' => 'Pending Again',
            'email' => 'PENDING@example.com',
            'phone_number' => '+60127776666',
            'staff_id' => 'SL-005',
        ])->assertRedirect('/request-access')->assertSessionHasErrors('identity');
    }

    public function test_authorized_admin_can_approve_or_reject_requests_and_actions_are_audited(): void
    {
        Mail::fake();
        $adminRole = Role::query()->create(['role_name' => 'Access Administrator']);
        $adminRole->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'user.manage'])->get());
        $dutyRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'user_status' => 'Active']);
        $approved = $this->makeRequest('approved@example.com', '60121110001', 'STAFF001');
        $rejected = $this->makeRequest('rejected@example.com', '60121110002', 'STAFF002');

        $this->actingAs($admin);
        Livewire::test('admin.access-requests')
            ->set('selectedRoleId', $dutyRole->id)
            ->call('approve', $approved->id)
            ->assertHasNoErrors();
        Livewire::test('admin.access-requests')
            ->set('rejectionReason', 'Staff record could not be verified.')
            ->call('reject', $rejected->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('access_requests', ['id' => $approved->id, 'status' => 'Approved', 'reviewed_by' => $admin->id]);
        $this->assertDatabaseHas('access_requests', ['id' => $rejected->id, 'status' => 'Rejected', 'reviewed_by' => $admin->id]);
        $this->assertDatabaseHas('user_invitations', ['email' => 'approved@example.com', 'role_id' => $dutyRole->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'access_request.approved']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'access_request.rejected']);
        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail): bool {
            return $mail->hasTo('approved@example.com')
                && $mail->roleName === 'Duty Personnel'
                && str_contains($mail->activationUrl, '/activate-account/');
        });
        $this->assertDatabaseHas('activity_logs', ['action' => 'invitation.email_previewed']);
    }

    private function makeRequest(string $email, string $phone, string $staffId): AccessRequest
    {
        return AccessRequest::query()->create([
            'full_name' => 'Applicant',
            'email' => $email,
            'email_normalized' => $email,
            'phone_number' => $phone,
            'phone_normalized' => $phone,
            'staff_id' => $staffId,
            'staff_id_normalized' => $staffId,
            'status' => 'Pending',
        ]);
    }
}
