<?php

namespace Tests\Feature\Web;

use App\Models\AccessRequest;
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

    public function test_sidebar_uses_four_groups_and_marks_the_open_section(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'System Administrator']);
        $administrator = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        AccessRequest::query()->create([
            'full_name' => 'Waiting Person', 'email' => 'waiting@example.test', 'email_normalized' => 'waiting@example.test', 'phone_number' => '0123456789', 'phone_normalized' => '60123456789', 'staff_id' => 'S-77',
            'staff_id_normalized' => 'S77', 'department' => 'Lab', 'status' => 'Pending',
        ]);

        $response = $this->actingAs($administrator)->get(route('admin.repairs'))->assertOk();

        $response->assertSeeInOrder(['OVERVIEW', 'PLACES', 'RESPONSE', 'ADMIN']);
        $response->assertSeeInOrder(['Home', 'Buildings &amp; rooms', 'All equipment', 'All sensors', 'Alerts', 'Duty roster', 'Repairs', 'People &amp; access', 'Notifications', 'Reports', 'Activity log', 'Settings'], false);
        $response->assertSee('aria-current="page" ><i data-lucide="wrench"></i><span>Repairs</span>', false);
        $response->assertSee('<b class="apple-sidebar-badge" aria-label="1 waiting">1</b>', false);
        $response->assertDontSee('<span class="apple-sidebar-nav-label">MONITORING</span>', false);
    }
}
