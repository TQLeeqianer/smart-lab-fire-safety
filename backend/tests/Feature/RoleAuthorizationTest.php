<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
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

    public function test_duty_personnel_can_read_operational_data_but_cannot_export_reports(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $role->permissions()->attach(Permission::query()->whereIn('name', [
            'dashboard.view',
            'alert.view',
            'alert.acknowledge',
        ])->get());
        Sanctum::actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-100', 'location' => 'Lab', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        $this->getJson('/api/assets')->assertOk();
        $this->getJson('/api/sensor-nodes')->assertOk()->assertJsonPath('data.0.node_code', 'NODE-100');
        $this->getJson('/api/duty-rosters')->assertOk();
        $this->getJson('/api/personnel')->assertOk();
        $this->getJson('/api/reports/summary')->assertOk();
        $this->get('/api/reports/export/pdf')->assertForbidden();
        $this->postJson('/api/duty-rosters', [
            'user_id' => 1, 'shift_date' => today()->toDateString(), 'start_time' => '08:00', 'end_time' => '16:00', 'roster_status' => 'Active',
        ])->assertForbidden();

        $alert = AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'Smoke Level', 'severity_level' => 'High',
            'alert_status' => 'Acknowledged', 'triggered_at' => now(),
        ]);
        $this->postJson("/api/alerts/{$alert->id}/resolve", ['resolution_type' => 'Resolved'])
            ->assertForbidden();
    }

    public function test_a_restricted_admin_role_can_only_open_pages_matching_its_permissions(): void
    {
        $role = Role::query()->create(['role_name' => 'Incident Viewer']);
        $role->permissions()->attach(Permission::query()->whereIn('name', [
            'admin.access',
            'dashboard.view',
            'alert.view',
        ])->get());
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->actingAs($user)->get('/admin/dashboard')->assertOk();
        $this->actingAs($user)->get('/admin/alerts')->assertOk();
        $this->actingAs($user)->get('/admin/assets')->assertForbidden();
        $this->actingAs($user)->get('/admin/users')->assertForbidden();
        $this->actingAs($user)->get('/admin/settings')->assertForbidden();
    }

    public function test_duty_personnel_mobile_permissions_do_not_grant_admin_portal_access(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $role->permissions()->attach(Permission::query()->whereIn('name', [
            'dashboard.view',
            'alert.view',
            'alert.acknowledge',
        ])->get());
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->actingAs($user)->get('/admin/dashboard')->assertForbidden();
    }

    public function test_alert_permissions_are_enforced_per_api_action(): void
    {
        $role = Role::query()->create(['role_name' => 'Incident Viewer']);
        $role->permissions()->attach(Permission::query()->whereIn('name', [
            'dashboard.view',
            'alert.view',
        ])->get());
        Sanctum::actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-PERMISSION', 'location' => 'Lab', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High',
            'alert_status' => 'New', 'triggered_at' => now(),
        ]);

        $this->getJson('/api/alerts')->assertOk();
        $this->postJson("/api/alerts/{$alert->id}/acknowledgements", ['remarks' => 'Checked'])
            ->assertForbidden();
        $this->postJson("/api/alerts/{$alert->id}/resolve", ['resolution_type' => 'Resolved'])
            ->assertForbidden();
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
