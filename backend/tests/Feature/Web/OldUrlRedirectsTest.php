<?php

namespace Tests\Feature\Web;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OldUrlRedirectsTest extends TestCase
{
    use RefreshDatabase;

    public function test_old_tab_and_log_links_open_their_new_pages(): void
    {
        $admin = $this->user(['settings.manage', 'audit.view']);

        foreach ([
            '/admin/operations?tab=asset-types' => 'admin.equipment-kinds',
            '/admin/operations?tab=maintenance' => 'admin.repairs',
            '/admin/operations?tab=recipients' => 'admin.notifications',
            '/admin/operations?tab=scheduled-reports' => 'admin.reports.scheduled',
            '/admin/notification-logs' => 'admin.notifications.sent',
            '/admin/notification-logs?logView=notifications' => 'admin.notifications.sent',
            '/admin/notification-logs?logView=audit' => 'admin.activity-log',
            '/admin/notification-logs?logView=sensor-health' => 'admin.reports.sensor-health',
        ] as $old => $new) {
            $this->actingAs($admin)->get($old)->assertRedirect(route($new));
        }

        // Buildings and rooms are set up on Places and each building's page now.
        $this->actingAs($admin)->get('/admin/operations')->assertRedirect(route('admin.places'));
        $this->actingAs($admin)->get('/admin/operations?tab=floor-plans')->assertRedirect(route('admin.places'));
    }

    public function test_old_links_keep_their_permission_checks_and_login_lands_on_a_page_that_exists(): void
    {
        $viewer = $this->user(['dashboard.view']);
        $this->actingAs($viewer)->get('/admin/operations?tab=maintenance')->assertForbidden();
        $this->actingAs($viewer)->get('/admin/notification-logs?logView=audit')->assertForbidden();

        $this->assertSame('admin.activity-log', $this->user(['audit.view'])->adminHomeRoute());
        $this->assertSame('admin.places', $this->user(['settings.manage'])->adminHomeRoute());
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Old Url Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
