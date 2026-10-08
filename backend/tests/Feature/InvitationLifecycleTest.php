<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvitationLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_expired_invitation_can_be_reissued(): void
    {
        [$admin, $role] = $this->users();
        $this->actingAs($admin);
        UserInvitation::query()->create([
            'role_id' => $role->id,
            'invited_by' => $admin->id,
            'full_name' => 'Expired Officer',
            'email' => 'expired@example.test',
            'token_hash' => hash('sha256', 'expired'),
            'expires_at' => now()->subDay(),
        ]);

        Livewire::test('admin.users-roles')
            ->set('invitationName', 'Expired Officer')
            ->set('invitationEmail', 'expired@example.test')
            ->set('invitationRoleId', $role->id)
            ->call('invite')
            ->assertHasNoErrors()
            ->assertSet('successMessage', 'Invitation reissued. Email recorded in the development mail log; copy the link for delivery.');

        $this->assertDatabaseCount('user_invitations', 1);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.reinvited']);
    }

    public function test_a_valid_invitation_cannot_be_issued_twice(): void
    {
        [$admin, $role] = $this->users();
        $this->actingAs($admin);
        UserInvitation::query()->create([
            'role_id' => $role->id,
            'invited_by' => $admin->id,
            'full_name' => 'Pending Officer',
            'email' => 'pending@example.test',
            'token_hash' => hash('sha256', 'pending'),
            'expires_at' => now()->addDay(),
        ]);

        Livewire::test('admin.users-roles')
            ->set('invitationName', 'Pending Officer')
            ->set('invitationEmail', 'pending@example.test')
            ->set('invitationRoleId', $role->id)
            ->call('invite')
            ->assertHasErrors(['invitationEmail']);

        $this->assertDatabaseCount('user_invitations', 1);
    }

    /** @return array{User, Role} */
    private function users(): array
    {
        $adminRole = Role::query()->create(['role_name' => 'System Administrator']);
        $dutyRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $admin = User::factory()->create(['role_id' => $adminRole->id, 'user_status' => 'Active']);

        return [$admin, $dutyRole];
    }
}
