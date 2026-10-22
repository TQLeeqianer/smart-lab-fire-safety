<?php

namespace Tests\Feature\Web;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class AdminProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_can_open_their_profile_page(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->get('/admin/profile')
            ->assertOk()
            ->assertSee('Personal Information');
    }

    public function test_the_profile_page_shows_the_administrators_role_and_permissions(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator)
            ->get('/admin/profile')
            ->assertOk()
            ->assertSee('Current access level', false)
            ->assertSee('System Administrator');
    }

    public function test_an_administrator_can_update_their_personal_information(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator);

        Livewire::test('admin.profile')
            ->set('fullName', 'Ason Lee')
            ->set('email', 'ason@safelab.test')
            ->set('emailPassword', 'password')
            ->set('phoneNumber', '+60 12-345 6789')
            ->set('staffId', 'SL-ADM-0007')
            ->set('department', 'Laboratory Safety')
            ->set('jobTitle', 'Safety Operations Manager')
            ->set('emergencyContactName', 'SafeLab Emergency Desk')
            ->set('emergencyContactPhone', '+60 7-555 0101')
            ->call('savePersonalInformation')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', [
            'id' => $administrator->id,
            'full_name' => 'Ason Lee',
            'email' => 'ason@safelab.test',
            'phone_number' => '+60 12-345 6789',
            'staff_id' => 'SL-ADM-0007',
            'department' => 'Laboratory Safety',
            'job_title' => 'Safety Operations Manager',
            'emergency_contact_name' => 'SafeLab Emergency Desk',
            'emergency_contact_phone' => '+60 7-555 0101',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $administrator->id,
            'action' => 'profile.updated',
        ]);
    }

    public function test_an_administrator_can_change_their_password_after_confirming_the_current_password(): void
    {
        $administrator = $this->administrator();
        $administrator->createToken('old-mobile-session');

        $this->actingAs($administrator);

        Livewire::test('admin.profile')
            ->set('currentPassword', 'password')
            ->set('newPassword', 'a-new-secure-password')
            ->set('newPasswordConfirmation', 'a-new-secure-password')
            ->call('changePassword')
            ->assertHasNoErrors();

        $this->assertTrue(Hash::check('a-new-secure-password', $administrator->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $administrator->id,
            'action' => 'password.changed',
        ]);
    }

    public function test_an_administrator_cannot_change_their_password_without_the_current_password(): void
    {
        $administrator = $this->administrator();

        $this->actingAs($administrator);

        Livewire::test('admin.profile')
            ->set('currentPassword', 'wrong-password')
            ->set('newPassword', 'a-new-secure-password')
            ->set('newPasswordConfirmation', 'a-new-secure-password')
            ->call('changePassword')
            ->assertHasErrors(['currentPassword']);

        $this->assertTrue(Hash::check('password', $administrator->fresh()->password));
    }

    public function test_an_administrator_can_sign_out_other_database_sessions(): void
    {
        $administrator = $this->administrator();
        config(['session.driver' => 'database']);

        DB::table('sessions')->insert([
            'id' => 'another-admin-device',
            'user_id' => $administrator->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'SafeLab test browser',
            'payload' => '',
            'last_activity' => now()->timestamp,
        ]);

        $this->actingAs($administrator);

        Livewire::test('admin.profile')
            ->call('signOutOtherSessions')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('sessions', ['id' => 'another-admin-device']);
    }

    private function administrator(): User
    {
        $role = Role::query()->create([
            'role_name' => 'System Administrator',
            'description' => 'Full system access.',
        ]);

        return User::factory()->create([
            'role_id' => $role->id,
            'full_name' => 'Jane Smith',
            'user_status' => 'Active',
        ]);
    }
}
