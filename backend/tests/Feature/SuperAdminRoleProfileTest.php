<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SuperAdminRoleProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_has_every_permission_without_pivot_rows(): void
    {
        $role = Role::query()->create([
            'role_name' => 'Super Admin',
            'is_super_admin' => true,
            'is_system_role' => true,
        ]);
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->hasPermission('settings.manage'));
        $this->assertTrue($user->hasPermission('future.permission'));
    }

    public function test_regular_admin_only_has_permissions_from_its_role_profile(): void
    {
        $role = Role::query()->create(['role_name' => 'Alert Administrator']);
        $role->permissions()->attach(Permission::query()->where('name', 'alert.view')->firstOrFail());
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->assertTrue($user->hasPermission('alert.view'));
        $this->assertFalse($user->hasPermission('settings.manage'));
    }

    public function test_only_super_admin_can_update_an_admin_role_profile(): void
    {
        $superRole = Role::query()->create([
            'role_name' => 'Super Admin',
            'is_super_admin' => true,
            'is_system_role' => true,
        ]);
        $adminRole = Role::query()->create(['role_name' => 'Lab Administrator']);
        $superAdmin = User::factory()->create(['role_id' => $superRole->id, 'user_status' => 'Active']);
        $ordinaryAdmin = User::factory()->create(['role_id' => $adminRole->id, 'user_status' => 'Active']);
        $permission = Permission::query()->where('name', 'sensor.manage')->firstOrFail();

        $this->actingAs($ordinaryAdmin);
        Livewire::test('admin.users-roles')
            ->set('editingRoleId', $adminRole->id)
            ->set('selectedPermissions', [$permission->id])
            ->call('saveRoleProfile')
            ->assertForbidden();

        $this->actingAs($superAdmin);
        Livewire::test('admin.users-roles')
            ->set('editingRoleId', $adminRole->id)
            ->set('selectedPermissions', [$permission->id])
            ->call('saveRoleProfile')
            ->assertHasNoErrors();

        $this->assertTrue($adminRole->fresh()->permissions()->whereKey($permission->id)->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'role.permissions_updated')->exists());
    }

    public function test_role_profile_controls_are_only_visible_to_super_admin(): void
    {
        $superRole = Role::query()->create([
            'role_name' => 'Super Admin',
            'is_super_admin' => true,
            'is_system_role' => true,
        ]);
        $adminRole = Role::query()->create(['role_name' => 'Admin']);
        $adminRole->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'user.manage'])->get());

        $this->actingAs(User::factory()->create(['role_id' => $superRole->id, 'user_status' => 'Active']));
        Livewire::test('admin.users-roles')->assertSee('Role Profiles');

        $this->actingAs(User::factory()->create(['role_id' => $adminRole->id, 'user_status' => 'Active']));
        Livewire::test('admin.users-roles')->assertDontSee('Role Profiles');
    }
}
