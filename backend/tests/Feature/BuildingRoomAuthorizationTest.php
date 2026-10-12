<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BuildingRoomAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_reader_can_view_a_building_twin_but_cannot_manage_operations(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $reader = $this->userWithPermissions(['admin.access', 'dashboard.view']);

        $this->actingAs($reader)
            ->get(route('admin.buildings.twin', $building))
            ->assertOk();

        $this->actingAs($reader)
            ->get(route('admin.operations'))
            ->assertForbidden();
    }

    public function test_user_without_dashboard_or_settings_permission_cannot_view_a_building_twin(): void
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);

        $this->actingAs($this->userWithPermissions(['admin.access']))
            ->get(route('admin.buildings.twin', $building))
            ->assertForbidden();
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Hierarchy '.uniqid()]);
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
