<?php

namespace Tests\Feature\Web;

use Tests\TestCase;

class GraphiteCopperThemeTest extends TestCase
{
    public function test_admin_styles_publish_the_ios_light_and_dark_design_contract(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('--ios-bg: #f2f2f7', $css);
        $this->assertStringContainsString('--ios-accent: #007aff', $css);
        $this->assertStringContainsString('@media (prefers-color-scheme: dark)', $css);
        $this->assertStringContainsString('--ios-bg: #000000', $css);
        $this->assertStringContainsString('--ios-accent: #ff9f0a', $css);
        $this->assertStringContainsString('--gc-graphite: var(--ios-accent)', $css);
        $this->assertStringContainsString('.gc-primary-button', $css);
        $this->assertStringContainsString('.gc-secondary-button', $css);
        $this->assertStringContainsString('.admin-toolbar', $css);
        $this->assertStringContainsString('.admin-actions', $css);
        $this->assertStringContainsString('.admin-icon-button', $css);
        $this->assertStringContainsString('.admin-icon-button.is-danger', $css);
        $this->assertStringContainsString('.admin-date-field', $css);
        $this->assertStringContainsString('white-space: nowrap', $css);
        $this->assertStringContainsString(':focus-visible', $css);
        $this->assertStringContainsString('.stitch-sidebar-nav a.is-active', $css);

        $this->assertStringContainsString('.is-red', $css);
        $this->assertStringContainsString('.is-amber', $css);
        $this->assertStringContainsString('.is-green', $css);
    }

    public function test_asset_building_filter_uses_a_registered_icon(): void
    {
        $view = file_get_contents(resource_path('views/livewire/admin/assets.blade.php'));

        $this->assertStringContainsString('data-lucide="building-2"', $view);
        $this->assertStringNotContainsString('data-lucide="layout-grid"', $view);
    }

    public function test_management_tables_use_the_shared_action_contract(): void
    {
        foreach (['assets', 'users-roles'] as $name) {
            $view = file_get_contents(resource_path("views/livewire/admin/{$name}.blade.php"));

            $this->assertStringContainsString('class="admin-actions"', $view, $name);
            $this->assertStringContainsString('class="admin-icon-button', $view, $name);
            $this->assertStringContainsString('title="', $view, $name);
        }

        $assetView = file_get_contents(resource_path('views/livewire/admin/assets.blade.php'));
        $this->assertStringContainsString('admin-icon-button is-danger', $assetView);
    }

    public function test_system_settings_uses_the_shared_profile_page_header(): void
    {
        $view = file_get_contents(resource_path('views/livewire/admin/system-settings.blade.php'));

        $this->assertStringContainsString('apple-page-header apple-settings-header', $view);
        $this->assertStringNotContainsString('apple-settings-hero', $view);
    }

    public function test_dashboard_uses_a_compact_operations_masthead(): void
    {
        $view = file_get_contents(resource_path('views/livewire/admin/dashboard.blade.php'));
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('apple-dashboard-masthead', $view);
        $this->assertStringNotContainsString('OPERATIONS OVERVIEW', $view);
        $this->assertStringContainsString('.apple-dashboard-masthead h1', $css);
        $this->assertStringContainsString('font-size: 36px', $css);
    }

    public function test_management_page_icons_are_registered_in_the_lucide_bundle(): void
    {
        $javascript = file_get_contents(resource_path('js/app.js'));

        foreach (['Table2', 'Network', 'CalendarDays', 'CalendarRange', 'List', 'Cpu', 'Filter', 'DoorOpen', 'Power'] as $icon) {
            $this->assertStringContainsString($icon, $javascript, $icon);
        }
    }
}
