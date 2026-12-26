<?php

namespace Tests\Feature\Web;

use Tests\TestCase;

class AdminResponsiveLayoutTest extends TestCase
{
    public function test_table_cells_keep_native_table_layout(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('.apple-data-table td:last-child { display: table-cell', $css);
        $this->assertStringContainsString('.apple-data-table td:last-child > .admin-actions', $css);
        [$desktopCss] = explode("@media (max-width: 1100px) {\n    .apple-table-scroll", $css, 2);
        $this->assertStringNotContainsString('.apple-data-table td:last-child { display: flex', $desktopCss);
    }

    public function test_access_request_columns_form_a_complete_width_contract(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        foreach (range(1, 5) as $column) {
            $this->assertStringContainsString(".apple-access-request-table th:nth-child({$column})", $css);
        }
    }

    public function test_management_tables_expose_mobile_field_labels(): void
    {
        foreach (['assets', 'users-roles', 'access-requests', 'notification-logs', 'operations-management', 'duty-roster'] as $viewName) {
            $view = file_get_contents(resource_path("views/livewire/admin/{$viewName}.blade.php"));

            $this->assertStringContainsString('data-label=', $view, $viewName);
        }

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertStringContainsString('.apple-data-table td::before', $css);
    }

    public function test_the_phone_menu_can_be_closed_once_it_covers_its_toggle(): void
    {
        $layout = file_get_contents(resource_path('views/layouts/admin.blade.php'));

        $this->assertStringContainsString('class="apple-sidebar-close" type="button" data-sidebar-close', $layout);
        $this->assertMatchesRegularExpression('/<\/aside>\s*(\{\{--.*?--\}\}\s*)?<button class="apple-sidebar-backdrop" type="button" data-sidebar-close/', $layout);
        $this->assertStringContainsString("querySelectorAll('[data-sidebar-close]')", file_get_contents(resource_path('js/app.js')));
        $this->assertStringContainsString('.apple-sidebar.is-open + .apple-sidebar-backdrop {', file_get_contents(resource_path('css/app.css')));
    }

    public function test_primary_page_titles_share_the_compact_scale(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('.apple-page-header h1 {', $css);
        $this->assertStringContainsString('font-size: 36px', $css);
        $this->assertStringContainsString('.apple-settings-hero h1 { margin: 8px 0 5px !important; color: #fff; font-size: 36px !important;', $css);
        $this->assertStringContainsString('.apple-profile-hero h1 { font-size: 36px;', $css);
        $this->assertStringNotContainsString('OPERATIONS OVERVIEW', file_get_contents(resource_path('views/livewire/admin/dashboard.blade.php')));
    }

    public function test_operations_tabs_have_a_mobile_grid_contract(): void
    {
        $view = file_get_contents(resource_path('views/livewire/admin/operations-management.blade.php'));
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('apple-operations-tabs', $view);
        $this->assertStringContainsString('.apple-operations-tabs { display: grid;', $css);
    }

    public function test_sensor_policy_uses_a_compact_toggle_and_short_action_label(): void
    {
        $view = file_get_contents(resource_path('views/livewire/admin/sensor-nodes.blade.php'));
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('sensor-policy-control', $view);
        $this->assertStringContainsString('sensor-policy-toggle', $view);
        $this->assertMatchesRegularExpression('/sensor-policy-toggle[^>]*><span>Use global sensor policy<\/span><input/', $view);
        $this->assertStringContainsString('Save &amp; Generate Key', $view);
        $this->assertStringContainsString('.stitch-node-drawer .sensor-policy-toggle { display: flex;', $css);
        $this->assertStringContainsString('.sensor-policy-toggle input {', $css);
        $this->assertStringContainsString('width: 18px', $css);
    }
}
