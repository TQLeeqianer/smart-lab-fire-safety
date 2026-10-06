<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $now = now();

        $administratorRoleId = DB::table('roles')->insertGetId([
            'role_name' => 'System Administrator',
            'description' => 'Manages system configuration and records.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $dutyRoleId = DB::table('roles')->insertGetId([
            'role_name' => 'Duty Personnel',
            'description' => 'Monitors alerts and acknowledges incidents.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $administratorId = DB::table('users')->insertGetId([
            'name' => 'System Administrator',
            'full_name' => 'System Administrator',
            'email' => 'admin@smartlab.test',
            'password' => Hash::make('password'),
            'role_id' => $administratorRoleId,
            'phone_number' => '+60123456789',
            'user_status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $dutyPersonnelId = DB::table('users')->insertGetId([
            'name' => 'Duty Personnel',
            'full_name' => 'Duty Personnel',
            'email' => 'duty@smartlab.test',
            'password' => Hash::make('password'),
            'role_id' => $dutyRoleId,
            'phone_number' => '+60129876543',
            'user_status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $mainLabNodeId = DB::table('sensor_nodes')->insertGetId([
            'node_code' => 'NODE-001',
            'location' => 'Main Laboratory',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45.00,
            'flame_threshold' => true,
            'node_status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $chemicalStorageNodeId = DB::table('sensor_nodes')->insertGetId([
            'node_code' => 'NODE-002',
            'location' => 'Chemical Storage',
            'smoke_threshold' => 380,
            'temperature_threshold' => 40.00,
            'flame_threshold' => true,
            'node_status' => 'Warning',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('sensor_readings')->insert([
            [
                'node_id' => $mainLabNodeId,
                'temperature' => 28.40,
                'humidity' => 61.50,
                'smoke_level' => 180,
                'flame_detected' => false,
                'recorded_at' => $now->copy()->subMinutes(2),
            ],
            [
                'node_id' => $chemicalStorageNodeId,
                'temperature' => 42.10,
                'humidity' => 57.00,
                'smoke_level' => 410,
                'flame_detected' => false,
                'recorded_at' => $now->copy()->subMinute(),
            ],
        ]);

        DB::table('assets')->insert([
            ['node_id' => $mainLabNodeId, 'asset_name' => 'Server Rack Alpha', 'asset_type' => 'IT Infrastructure', 'location' => 'Main Laboratory', 'estimated_value' => 45000.00, 'asset_status' => 'OK', 'created_at' => $now, 'updated_at' => $now],
            ['node_id' => $chemicalStorageNodeId, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Chemical', 'location' => 'Chemical Storage', 'estimated_value' => 120.00, 'asset_status' => 'High Risk', 'created_at' => $now, 'updated_at' => $now],
            ['node_id' => $mainLabNodeId, 'asset_name' => 'Centrifuge 5810', 'asset_type' => 'Lab Equipment', 'location' => 'Main Laboratory', 'estimated_value' => 8500.00, 'asset_status' => 'OK', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('duty_rosters')->insert([
            'user_id' => $dutyPersonnelId,
            'shift_date' => $now->toDateString(),
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'roster_status' => 'Scheduled',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $alertId = DB::table('alert_events')->insertGetId([
            'node_id' => $chemicalStorageNodeId,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'Acknowledged',
            'triggered_at' => $now->copy()->subMinutes(10),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('alert_acknowledgements')->insert([
            'alert_id' => $alertId,
            'user_id' => $dutyPersonnelId,
            'remarks' => 'Duty personnel inspected the chemical storage area.',
            'acknowledged_at' => $now->copy()->subMinutes(5),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('notification_logs')->insert([
            'alert_id' => $alertId,
            'user_id' => $administratorId,
            'telegram_chat_id' => 'smart-lab-admin',
            'message_status' => 'Sent',
            'sent_at' => $now->copy()->subMinutes(9),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->call(SafetyDrillStudioSeeder::class);
    }
}
