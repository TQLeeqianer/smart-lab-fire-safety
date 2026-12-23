<?php

namespace Tests\Feature\Web;

use App\Models\Building;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Nobody should be stuck on a 403 page: the home-screen app on an iPhone has no back button. Login goes back to the
 * page that asked for it only when the person may open it, and the 403 page itself always offers a way out.
 */
class NoDeadEndAfterLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_who_first_opened_the_dashboard_lands_on_their_own_page(): void
    {
        $student = $this->person('Student', ['admin.access', 'safety.respond']);

        $this->get('/admin/dashboard')->assertRedirect(route('admin.login'));
        $this->post(route('admin.login.store'), ['email' => $student->email, 'password' => 'password'])
            ->assertRedirect(route('admin.my-safety'));
        $this->assertNull(session('url.intended'));
    }

    public function test_a_page_the_person_may_open_still_opens_after_login(): void
    {
        $manager = $this->person('Lab Manager', ['admin.access', 'dashboard.view', 'alert.view']);

        $this->get('/admin/alerts')->assertRedirect(route('admin.login'));
        $this->post(route('admin.login.store'), ['email' => $manager->email, 'password' => 'password'])
            ->assertRedirect(url('/admin/alerts'));
    }

    public function test_a_link_to_another_site_or_an_unknown_page_goes_to_the_home_page(): void
    {
        $manager = $this->person('Lab Manager', ['admin.access', 'dashboard.view']);

        $this->withSession(['url.intended' => 'https://example.com/admin/dashboard'])
            ->post(route('admin.login.store'), ['email' => $manager->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));

        $this->post(route('admin.logout'));
        $this->withSession(['url.intended' => url('/admin/no-such-page')])
            ->post(route('admin.login.store'), ['email' => $manager->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
    }

    public function test_the_403_page_offers_the_way_to_the_person_own_page_in_their_language(): void
    {
        $student = $this->person('Student', ['admin.access', 'safety.respond']);

        $this->actingAs($student)->get('/admin/users')->assertForbidden()
            ->assertSee('You can&#039;t open this page', false)
            ->assertSee(route('admin.my-safety'), false)
            ->assertSee('Go to my page')
            ->assertSee(route('admin.logout'), false)
            ->assertSee('manifest.webmanifest', false);

        $student->update(['language' => 'zh']);
        $this->actingAs($student->fresh())->get('/admin/users')->assertForbidden()
            ->assertSee('你不能打开这一页')->assertSee('回到我的页面')->assertSee('换个账号登入');
    }

    public function test_a_signed_out_visitor_with_a_bad_link_is_sent_to_sign_in(): void
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);

        $this->get('/lobby/'.$building->id)->assertForbidden()
            ->assertSee('This link may have expired')
            ->assertSee(route('admin.login'), false)
            ->assertDontSee(route('admin.logout'), false);
    }

    /** @param list<string> $permissions */
    private function person(string $role, array $permissions): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => $role]);
        $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
