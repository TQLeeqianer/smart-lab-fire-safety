<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EnterpriseUpgradeSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_enterprise_upgrade_tables_and_columns_exist(): void
    {
        foreach ([
            'access_requests',
            'duty_attendance_events',
            'roster_handovers',
            'sensor_heartbeats',
            'sensor_health_events',
            'alert_receipts',
            'push_devices',
            'telegram_bot_settings',
            'system_settings',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing {$table} table.");
        }

        $this->assertTrue(Schema::hasColumns('roles', ['is_super_admin', 'is_system_role']));
        $this->assertTrue(Schema::hasColumns('duty_rosters', [
            'substitute_user_id', 'attendance_status', 'absence_escalated_at',
        ]));
        $this->assertTrue(Schema::hasColumns('sensor_nodes', [
            'use_global_thresholds', 'health_status', 'last_heartbeat_at',
        ]));
    }
}
