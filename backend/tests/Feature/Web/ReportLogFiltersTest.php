<?php

namespace Tests\Feature\Web;

use App\Models\ActivityLog;
use App\Models\AlertEvent;
use App\Models\SensorNode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ReportLogFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_report_date_range_applies_only_after_validation(): void
    {
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-REPORT', 'location' => 'Main Lab', 'smoke_threshold' => 450,
            'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Smoke', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::test('admin.reports')
            ->assertViewHas('totalAlerts', 1)
            ->set('startDate', now()->addDay()->toDateString())
            ->set('endDate', now()->toDateString())
            ->call('applyFilters')
            ->assertHasErrors(['endDate'])
            ->set('startDate', now()->subDay()->toDateString())
            ->call('applyFilters')
            ->assertHasNoErrors()
            ->assertSet('appliedStartDate', now()->subDay()->toDateString())
            ->call('resetFilters')
            ->assertSet('startDate', today(config('app.operational_timezone'))->startOfMonth()->toDateString())
            ->assertSet('endDate', today(config('app.operational_timezone'))->toDateString());
    }

    public function test_audit_log_dates_use_apply_and_reset_controls(): void
    {
        ActivityLog::query()->create(['action' => 'asset.created', 'subject_type' => 'Asset', 'subject_id' => 1]);

        Livewire::test('admin.notification-logs')
            ->set('logView', 'audit')
            ->set('auditStartDate', now()->addDay()->toDateString())
            ->set('auditEndDate', now()->toDateString())
            ->call('applyAuditFilters')
            ->assertHasErrors(['auditEndDate'])
            ->assertSee('Apply')
            ->assertSee('Reset')
            ->assertSee('admin-date-field', false);
    }
}
