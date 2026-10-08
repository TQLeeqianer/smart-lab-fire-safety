<?php

namespace Tests\Feature\Web;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminNavigationPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_sidebar_is_grouped_and_hides_links_outside_the_role_profile(): void
    {
        $role = Role::query()->create(['role_name' => 'Response Administrator']);
        $role->permissions()->attach(Permission::query()->whereIn('name', [
            'admin.access', 'dashboard.view', 'alert.view',
        ])->get());
        $user = User::factory()->create([
            'role_id' => $role->id,
            'user_status' => 'Active',
        ]);

        $response = $this->actingAs($user)->get('/admin/dashboard')->assertOk();

        $response->assertSee('OVERVIEW')->assertSee('RESPONSE');
        $response->assertSee(route('admin.dashboard'), false);
        $response->assertSee(route('admin.alerts'), false);
        $response->assertDontSee(route('admin.sensor-nodes'), false);
        $response->assertDontSee(route('admin.users'), false);
        $response->assertDontSee(route('admin.reports'), false);
        $response->assertDontSee(route('admin.settings'), false);
    }
}
