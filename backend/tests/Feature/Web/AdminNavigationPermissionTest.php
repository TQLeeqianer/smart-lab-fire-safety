<?php

namespace Tests\Feature\Web;

use App\Models\AccessRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\AdminNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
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

        $response->assertSee('<span class="apple-sidebar-nav-label">Overview</span>', false)->assertSee('<span class="apple-sidebar-nav-label">Response</span>', false);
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

        $response->assertSeeInOrder(['<span class="apple-sidebar-nav-label">Overview</span>', '<span class="apple-sidebar-nav-label">Places</span>', '<span class="apple-sidebar-nav-label">Response</span>', '<span class="apple-sidebar-nav-label">Admin</span>', 'More · 11'], false);
        // The four groups carry the main line; every other page follows under More.
        // All equipment, Drills and Roll call are used often, so they are on the main line too.
        $response->assertSeeInOrder(['<span>Home</span>', '<span>Buildings &amp; rooms</span>', '<span>All equipment</span>', '<span>All sensors</span>', '<span>Alerts</span>', '<span>Duty roster</span>', '<span>Drills</span>', '<span>Roll call</span>', '<span>People &amp; access</span>', '<span>Notifications</span>', '<span>Reports</span>', '<span>Settings</span>', 'More · 11', '<span>Repairs</span>', '<span>Activity log</span>', '<span>System check</span>'], false);
        // Repairs is a More page, so More is open while it is on screen.
        $response->assertSee('<details  open >', false);
        $response->assertSee('aria-current="page" ><i data-lucide="wrench"></i><span>Repairs</span>', false);
        $response->assertSee('<b class="apple-sidebar-badge" aria-label="1 waiting">1</b>', false);
        $response->assertDontSee('<span class="apple-sidebar-nav-label">Monitoring</span>', false);
    }

    public function test_more_stays_closed_on_a_main_line_page_and_section_tabs_keep_to_the_main_line(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'System Administrator']);
        $administrator = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $alerts = $this->actingAs($administrator)->get(route('admin.alerts'))->assertOk();
        $alerts->assertSee('<details >', false)->assertDontSee('<details  open >', false);
        // Every page is still one click away inside More.
        $alerts->assertSee(route('admin.repairs'), false)->assertSee(route('admin.hot-work'), false);

        $request = Request::create(route('admin.alerts'));
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
        $this->assertSame(['Alerts', 'Duty roster', 'Drills', 'Roll call'], array_column(AdminNavigation::tabs('Response', $administrator, $request), 0));

        // A More page shows itself next to the main-line tabs while it is open.
        $request = Request::create(route('admin.hot-work'));
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));
        $this->assertSame(['Alerts', 'Duty roster', 'Drills', 'Roll call', 'Hot work permits'], array_column(AdminNavigation::tabs('Response', $administrator, $request), 0));
    }

    public function test_every_page_in_the_menu_still_opens_including_the_ones_under_more(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'System Administrator']);
        $administrator = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $groups = AdminNavigation::for($administrator, Request::create(route('admin.dashboard')));
        $labels = [];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $labels[] = $item['label'];
                $this->actingAs($administrator)->get($item['url'])->assertOk();
            }
        }

        // Folding pages away must not lose any of them.
        $this->assertCount(24, $labels);
        $this->assertSame($labels, array_unique($labels));
    }

    public function test_a_page_under_more_keeps_its_own_permission(): void
    {
        $role = Role::query()->create(['role_name' => 'Response Administrator']);
        $role->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'dashboard.view', 'alert.view'])->get());
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $page = $this->actingAs($user)->get('/admin/dashboard')->assertOk();

        // Shown under More because the role may open it ...
        $page->assertSee(route('admin.roll-call'), false);
        $this->actingAs($user)->get(route('admin.roll-call'))->assertOk();
        // ... and neither listed nor reachable by typing the address when it may not.
        foreach (['admin.repairs', 'admin.system-check', 'admin.activity-log', 'admin.assets', 'admin.threshold-trial'] as $route) {
            $page->assertDontSee(route($route), false);
            $this->actingAs($user)->get(route($route))->assertForbidden();
        }
    }
}
