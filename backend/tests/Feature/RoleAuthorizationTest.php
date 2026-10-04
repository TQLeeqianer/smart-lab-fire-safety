<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_duty_personnel_cannot_create_assets(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        Sanctum::actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));

        $this->postJson('/api/assets', [])->assertForbidden();
    }

    public function test_drill_permissions_support_full_super_admin_and_responder_only_access(): void
    {
        foreach (['drill.view', 'drill.respond', 'drill.manage'] as $permission) {
            $this->assertDatabaseHas('permissions', ['name' => $permission]);
        }

        $superAdminRole = Role::query()->create([
            'role_name' => 'Super Admin',
            'is_super_admin' => true,
            'is_system_role' => true,
        ]);
        $responderRole = Role::query()->create(['role_name' => 'Drill Responder']);
        $responderRole->permissions()->attach(
            Permission::query()->where('name', 'drill.respond')->firstOrFail(),
        );
        $superAdmin = User::factory()->create(['role_id' => $superAdminRole->id]);
        $responder = User::factory()->create(['role_id' => $responderRole->id]);

        $this->assertTrue($superAdmin->hasPermission('drill.view'));
        $this->assertTrue($superAdmin->hasPermission('drill.respond'));
        $this->assertTrue($superAdmin->hasPermission('drill.manage'));
        $this->assertFalse($responder->hasPermission('drill.view'));
        $this->assertTrue($responder->hasPermission('drill.respond'));
        $this->assertFalse($responder->hasPermission('drill.manage'));
    }
}
