<?php

namespace Tests\Feature\Web;

use App\Models\AccessRequest;
use App\Models\ActivityLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class AdminSectionPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_waiting_access_requests_can_be_approved_together(): void
    {
        Mail::fake();
        $admin = $this->user(['user.manage']);
        $dutyRole = Role::query()->create(['role_name' => 'Duty Personnel']);
        $first = $this->accessRequest('Nur Aina', 'aina@example.test', 'S-1');
        $second = $this->accessRequest('Hafiz Rahman', 'hafiz@example.test', 'S-2');

        $this->actingAs($admin)->get(route('admin.users'))
            ->assertOk()
            ->assertSee('2 people waiting for access')
            ->assertSee(route('admin.access-requests', ['status' => 'Pending']), false);

        $this->actingAs($admin);
        Livewire::test('admin.access-requests')
            ->assertSee('2 people are waiting for access')
            ->assertSee('Approve both')
            ->call('approveAll')
            ->assertHasErrors('selectedRoleId')
            ->set('selectedRoleId', $dutyRole->id)
            ->call('approveAll')
            ->assertHasNoErrors()
            ->assertSee('2 requests approved as Duty Personnel.')
            ->assertSee('Activation links')
            ->assertSee('Nur Aina')
            ->assertSee('Hafiz Rahman');

        foreach ([$first, $second] as $request) {
            $this->assertDatabaseHas('access_requests', ['id' => $request->id, 'status' => 'Approved', 'reviewed_by' => $admin->id]);
            $this->assertDatabaseHas('user_invitations', ['email' => $request->email, 'role_id' => $dutyRole->id]);
        }
        $this->assertSame(2, ActivityLog::query()->where('action', 'access_request.approved')->count());
    }

    public function test_admin_pages_open_on_their_own_with_section_tabs(): void
    {
        $admin = $this->user(['settings.manage', 'audit.view', 'report.export', 'sensor.manage']);

        $this->actingAs($admin)->get(route('admin.notifications'))->assertOk()
            ->assertSee('<h1>Notifications</h1>', false)
            ->assertSee('Telegram Recipients')
            ->assertSeeInOrder(['Recipients', 'Sent messages']);
        $this->actingAs($admin)->get(route('admin.notifications.sent'))->assertOk()
            ->assertSee('<h1>Sent messages</h1>', false)
            ->assertDontSee('aria-label="Log type"', false);
        $this->actingAs($admin)->get(route('admin.reports.scheduled'))->assertOk()
            ->assertSee('<h1>Scheduled reports</h1>', false)
            ->assertSeeInOrder(['Reports', 'Scheduled reports', 'Sensor health']);
        $this->actingAs($admin)->get(route('admin.reports.sensor-health'))->assertOk()->assertSee('<h1>Sensor health</h1>', false);
        $this->actingAs($admin)->get(route('admin.activity-log'))->assertOk()
            ->assertSee('<h1>Activity log</h1>', false)
            ->assertSee('aria-current="page" ><i data-lucide="history"></i><span>Activity log</span>', false);

        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()
            ->assertSee('Open simulator')
            ->assertSee(route('admin.device-simulator'), false)
            ->assertDontSee('<span>Device simulator</span>', false);
    }

    public function test_entries_open_the_first_page_the_user_may_see(): void
    {
        $auditor = $this->user(['dashboard.view', 'audit.view']);
        $simulator = $this->user(['dashboard.view', 'sensor.manage']);

        $this->actingAs($auditor)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('href="'.route('admin.notifications.sent').'"', false)
            ->assertSee('href="'.route('admin.reports.sensor-health').'"', false);
        $this->actingAs($auditor)->get(route('admin.notifications'))->assertForbidden();

        $this->actingAs($simulator)->get(route('admin.device-simulator'))->assertOk()
            ->assertSee('aria-current="page" ><i data-lucide="settings"></i><span>Settings</span>', false);
    }

    private function accessRequest(string $name, string $email, string $staffId): AccessRequest
    {
        return AccessRequest::query()->create([
            'full_name' => $name, 'email' => $email, 'email_normalized' => $email, 'phone_number' => '0123'.random_int(100000, 999999),
            'phone_normalized' => '60123'.random_int(100000, 999999), 'staff_id' => $staffId, 'staff_id_normalized' => str_replace('-', '', $staffId), 'status' => 'Pending',
        ]);
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Admin Pages Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
