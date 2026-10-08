<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_user_without_audit_permission_cannot_export_audit_logs(): void
    {
        $role = Role::query()->create(['role_name' => 'Auditor']);
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->actingAs($user)->get('/admin/audit/export/csv')->assertForbidden();
    }

    public function test_an_active_user_with_audit_permission_can_export_audit_logs(): void
    {
        $role = Role::query()->create(['role_name' => 'Auditor']);
        $permissions = Permission::query()->whereIn('name', ['admin.access', 'audit.view', 'dashboard.view'])->get();
        $role->permissions()->attach($permissions);
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->actingAs($user)->get('/admin/audit/export/csv')->assertOk();
    }
}
