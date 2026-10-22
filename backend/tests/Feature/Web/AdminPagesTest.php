<?php

namespace Tests\Feature\Web;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_administrator_can_render_every_apple_style_management_page(): void
    {
        $role = Role::query()->create([
            'role_name' => 'System Administrator',
            'description' => 'System Administrator',
        ]);
        $administrator = User::factory()->create([
            'role_id' => $role->id,
            'user_status' => 'Active',
        ]);

        $this->actingAs($administrator);

        $this->get('/admin/alerts')->assertOk()->assertSee('apple-alert-workspace', false);
        $this->get('/admin/sensor-nodes')->assertOk()->assertSee('apple-collection-page', false);
        $this->get('/admin/assets')->assertOk()->assertSee('apple-collection-page', false);
        $this->get('/admin/duty-roster')->assertOk()->assertSee('apple-roster-page', false);
        $this->get('/admin/users')->assertOk()->assertSee('apple-directory-page', false);
        $this->get('/admin/notification-logs')->assertRedirect(route('admin.notifications.sent'));
        $this->get('/admin/notifications/sent')->assertOk()->assertSee('apple-directory-page', false);
        $this->get('/admin/reports')->assertOk()->assertSee('apple-reports-page', false);
        $this->get('/admin/settings')->assertOk()->assertSee('apple-settings-page', false);
        $this->get('/admin/dashboard')->assertSee('wire:navigate', false);
    }

    public function test_an_administrator_can_export_reports_from_the_web_portal(): void
    {
        $role = Role::query()->create([
            'role_name' => 'System Administrator',
            'description' => 'System Administrator',
        ]);
        $administrator = User::factory()->create([
            'role_id' => $role->id,
            'user_status' => 'Active',
        ]);

        $this->actingAs($administrator);

        $this->get('/admin/reports/export/pdf')
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
        $this->get('/admin/reports/export/excel')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_settings_show_when_the_device_key_is_configured(): void
    {
        config(['services.device.api_key' => 'configured-device-key']);

        Livewire::test('admin.system-settings')
            ->assertSee('Device Ingestion Key')
            ->assertSee('Configured securely');
    }

    public function test_settings_explain_why_telegram_is_kept_as_a_backup_channel(): void
    {
        Livewire::test('admin.system-settings')
            ->assertSee('out-of-app backup channel')
            ->assertSee('delivery history')
            ->assertSee('Device Ingestion');
    }

    public function test_filterable_management_pages_render_the_shared_toolbar_contract(): void
    {
        $role = Role::query()->create([
            'role_name' => 'System Administrator',
            'description' => 'System Administrator',
        ]);
        $administrator = User::factory()->create([
            'role_id' => $role->id,
            'user_status' => 'Active',
        ]);

        $this->actingAs($administrator);

        foreach (['/admin/assets', '/admin/sensor-nodes', '/admin/users', '/admin/notifications/sent', '/admin/reports'] as $url) {
            $this->get($url)->assertOk()->assertSee('admin-toolbar', false);
        }
    }
}
