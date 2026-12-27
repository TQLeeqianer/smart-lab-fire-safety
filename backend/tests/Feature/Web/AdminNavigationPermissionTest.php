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

        $response->assertSee('<span class="apple-sidebar-nav-label">Menu</span>', false);
        $response->assertSee(route('admin.dashboard'), false);
        $response->assertSee(route('admin.alerts'), false);
        $response->assertDontSee(route('admin.sensor-nodes'), false);
        $response->assertDontSee(route('admin.users'), false);
        $response->assertDontSee(route('admin.reports'), false);
        $response->assertDontSee(route('admin.settings'), false);
    }

    public function test_sidebar_has_eight_main_entries_and_settings_with_the_rest_under_advanced(): void
    {
        $role = Role::query()->create(['role_name' => 'System Administrator', 'description' => 'System Administrator']);
        $administrator = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        AccessRequest::query()->create([
            'full_name' => 'Waiting Person', 'email' => 'waiting@example.test', 'email_normalized' => 'waiting@example.test', 'phone_number' => '0123456789', 'phone_normalized' => '60123456789', 'staff_id' => 'S-77',
            'staff_id_normalized' => 'S77', 'department' => 'Lab', 'status' => 'Pending',
        ]);

        $response = $this->actingAs($administrator)->get(route('admin.repairs'))->assertOk();

        // Home, Alerts, Duty roster, Roll call, Labs, All sensors, Loss & claims, People, then Settings; every other page is folded under Advanced.
        $response->assertSeeInOrder(['<span class="apple-sidebar-nav-label">Menu</span>', '<span>Home</span>', '<span>Alerts</span>', '<span>Duty roster</span>', '<span>Roll call</span>', '<span>Labs</span>', '<span>All sensors</span>', '<span>Loss &amp; claims</span>', '<span>People</span>', '<span>Settings</span>', 'Advanced · 16', '<span>Help</span>', '<span>All equipment</span>', '<span>Repairs</span>', '<span>Notifications</span>', '<span>Reports</span>', '<span>System check</span>'], false);
        $response->assertDontSee('<span class="apple-sidebar-nav-label">Places</span>', false);
        // Repairs is under Advanced, so Advanced is open while it is on screen.
        $response->assertSee('<details  open >', false);
        $response->assertSee('aria-current="page" ><i data-lucide="wrench"></i><span>Repairs</span>', false);
        $response->assertSee('<b class="apple-sidebar-badge" aria-label="1 waiting">1</b>', false);
        $response->assertDontSee('<span>My safety</span>', false);
    }

    public function test_a_student_sees_only_their_own_safety_page_and_settings(): void
    {
        $role = Role::query()->create(['role_name' => 'Student']);
        $role->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'safety.respond'])->get());
        $student = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->assertSame('admin.my-safety', $student->adminHomeRoute());
        $groups = AdminNavigation::for($student, Request::create(route('admin.my-safety')));
        $this->assertSame([['My safety', 'Settings'], ['Help']], array_map(fn (array $group) => array_column($group['items'], 'label'), $groups));
        $this->actingAs($student)->get(route('admin.my-safety'))->assertOk()->assertSee('No fire alarm now');
        foreach (['admin.dashboard', 'admin.alerts', 'admin.claims', 'admin.classes', 'admin.users'] as $route) {
            $this->actingAs($student)->get(route($route))->assertForbidden();
        }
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
        $this->assertCount(25, $labels);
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
