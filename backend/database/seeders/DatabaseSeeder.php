<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (DB::table('roles')->exists()) {
            $this->call(SmartFloorPlanThreeDDemoSeeder::class);

            return;
        }

        $now = now();

        $superAdminRoleId = DB::table('roles')->insertGetId([
            'role_name' => 'Lab Manager',
            'description' => 'Runs the lab: sets up rooms, sensors and equipment, adds lecturers and students, closes alerts and files insurance claims.',
            'is_super_admin' => true,
            'is_system_role' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $administratorRoleId = DB::table('roles')->insertGetId([
            'role_name' => 'Admin',
            'description' => 'Manages the modules granted by a Lab Manager role profile.',
            'is_super_admin' => false,
            'is_system_role' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $dutyRoleId = DB::table('roles')->insertGetId([
            'role_name' => 'Lecturer',
            'description' => 'Teaches in the lab. Answers alerts, leads the class out and confirms every student reached the assembly point.',
            'is_super_admin' => false,
            'is_system_role' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $studentRoleId = DB::table('roles')->insertGetId([
            'role_name' => 'Student',
            'description' => 'Uses the app. When the alarm rings, leaves the lab and presses I am safe, or I need help.',
            'is_super_admin' => false,
            'is_system_role' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $permissionIds = DB::table('permissions')->pluck('id', 'name');
        foreach ($permissionIds as $permissionId) {
            DB::table('permission_role')->insertOrIgnore([
                'permission_id' => $permissionId,
                'role_id' => $administratorRoleId,
            ]);
        }
        foreach ([$dutyRoleId => ['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge', 'safety.respond', 'drill.view', 'drill.respond'], $studentRoleId => ['admin.access', 'safety.respond']] as $roleId => $names) {
            foreach ($names as $permissionName) {
                if ($permissionId = $permissionIds->get($permissionName)) {
                    DB::table('permission_role')->insertOrIgnore([
                        'permission_id' => $permissionId,
                        'role_id' => $roleId,
                    ]);
                }
            }
        }

        $administratorId = DB::table('users')->insertGetId([
            'name' => 'System Administrator',
            'full_name' => 'System Administrator',
            'email' => 'admin@smartlab.test',
            'password' => Hash::make('password'),
            'role_id' => $superAdminRoleId,
            'phone_number' => '+60123456789',
            'staff_id' => 'SL-ADM-0001',
            'department' => 'Laboratory Safety',
            'job_title' => 'Safety Operations Manager',
            'emergency_contact_name' => 'Campus Emergency Desk',
            'emergency_contact_phone' => '+6071234567',
            'user_status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $dutyPersonnelId = DB::table('users')->insertGetId([
            'name' => 'Duty Lecturer',
            'full_name' => 'Duty Lecturer',
            'email' => 'duty@smartlab.test',
            'password' => Hash::make('password'),
            'role_id' => $dutyRoleId,
            'phone_number' => '+60129876543',
            'staff_id' => 'SL-DUTY-0001',
            'department' => 'Laboratory Safety',
            'job_title' => 'Lecturer',
            'emergency_contact_name' => 'Campus Emergency Desk',
            'emergency_contact_phone' => '+6071234567',
            'user_status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('users')->insert([
            'name' => 'Demo Student',
            'full_name' => 'Demo Student',
            'email' => 'student@smartlab.test',
            'password' => Hash::make('password'),
            'role_id' => $studentRoleId,
            'staff_id' => 'SL-STU-0001',
            'department' => 'Faculty of Science',
            'job_title' => 'Student',
            'user_status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $buildingId = DB::table('buildings')->insertGetId(['code' => 'BLD-SCI', 'name' => 'Science Block', 'status' => 'Active', 'created_at' => $now, 'updated_at' => $now]);
        $mainAreaId = DB::table('areas')->insertGetId(['building_id' => $buildingId, 'code' => 'LAB-01', 'name' => 'Chemical Preparation Room', 'area_type' => 'Laboratory', 'building' => 'Science Block', 'floor' => 'Ground', 'room_code' => 'R01', 'status' => 'Active', 'created_at' => $now, 'updated_at' => $now]);
        $storageAreaId = DB::table('areas')->insertGetId(['building_id' => $buildingId, 'code' => 'STORE-01', 'name' => 'Instrument Room', 'area_type' => 'Laboratory', 'building' => 'Science Block', 'floor' => 'Ground', 'room_code' => 'R02', 'status' => 'Active', 'created_at' => $now, 'updated_at' => $now]);
        $commonAreaId = DB::table('areas')->insertGetId(['building_id' => $buildingId, 'code' => 'COMMON-01', 'name' => 'Common Safety Area', 'area_type' => 'Other', 'building' => 'Science Block', 'floor' => 'Ground', 'room_code' => 'C01', 'status' => 'Active', 'created_at' => $now, 'updated_at' => $now]);
        $chemicalTypeId = DB::table('asset_types')->insertGetId(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $equipmentTypeId = DB::table('asset_types')->insertGetId(['name' => 'Laboratory Equipment', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Medium', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $itTypeId = DB::table('asset_types')->insertGetId(['name' => 'IT Infrastructure', 'category' => 'Electrical / IT', 'default_risk_level' => 'High', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        $safetyTypeId = DB::table('asset_types')->insertGetId(['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low', 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        Storage::disk('public')->put('floor-plans/main-laboratory.png', file_get_contents(public_path('images/main-laboratory-floor-plan.png')));
        $planId = DB::table('floor_plans')->insertGetId(['building_id' => $buildingId, 'area_id' => null, 'name' => 'Science Block Ground Floor', 'floor_label' => 'Ground', 'location' => 'Science Block', 'image_path' => 'floor-plans/main-laboratory.png', 'scan_source' => 'manual', 'status' => 'Published', 'created_by' => $administratorId, 'created_at' => $now, 'updated_at' => $now]);
        $chemicalZoneId = DB::table('floor_plan_zones')->insertGetId(['floor_plan_id' => $planId, 'area_id' => $mainAreaId, 'name' => 'Chemical Preparation Room', 'baseline_risk_level' => 'High', 'polygon' => json_encode([[.04, .08], [.49, .08], [.49, .72], [.04, .72]]), 'created_at' => $now, 'updated_at' => $now]);
        $equipmentZoneId = DB::table('floor_plan_zones')->insertGetId(['floor_plan_id' => $planId, 'area_id' => $storageAreaId, 'name' => 'Instrument Room', 'baseline_risk_level' => 'Medium', 'polygon' => json_encode([[.51, .08], [.96, .08], [.96, .72], [.51, .72]]), 'created_at' => $now, 'updated_at' => $now]);
        $exitZoneId = DB::table('floor_plan_zones')->insertGetId(['floor_plan_id' => $planId, 'area_id' => $commonAreaId, 'name' => 'Common Safety Area', 'baseline_risk_level' => 'Low', 'polygon' => json_encode([[.04, .74], [.96, .74], [.96, .96], [.04, .96]]), 'created_at' => $now, 'updated_at' => $now]);

        $mainLabNodeId = DB::table('sensor_nodes')->insertGetId([
            'area_id' => $mainAreaId,
            'floor_plan_zone_id' => $chemicalZoneId,
            'map_x' => .28,
            'map_y' => .35,
            'node_code' => 'NODE-001',
            'location' => 'Chemical Preparation Room',
            'smoke_threshold' => 450,
            'temperature_threshold' => 45.00,
            'flame_threshold' => true,
            'node_status' => 'Active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $chemicalStorageNodeId = DB::table('sensor_nodes')->insertGetId([
            'area_id' => $storageAreaId,
            'node_code' => 'NODE-002',
            'location' => 'Instrument Room',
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
            ['node_id' => $chemicalStorageNodeId, 'area_id' => $storageAreaId, 'asset_type_id' => $itTypeId, 'floor_plan_zone_id' => $equipmentZoneId, 'map_x' => .68, 'map_y' => .28, 'asset_name' => 'Server Rack Alpha', 'asset_type' => 'IT Infrastructure', 'location' => 'Instrument Room', 'estimated_value' => 45000.00, 'asset_status' => 'Active', 'created_at' => $now, 'updated_at' => $now],
            ['node_id' => $mainLabNodeId, 'area_id' => $mainAreaId, 'asset_type_id' => $chemicalTypeId, 'floor_plan_zone_id' => $chemicalZoneId, 'map_x' => .20, 'map_y' => .30, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Chemical', 'location' => 'Chemical Preparation Room', 'estimated_value' => 120.00, 'asset_status' => 'Active', 'created_at' => $now, 'updated_at' => $now],
            ['node_id' => $chemicalStorageNodeId, 'area_id' => $storageAreaId, 'asset_type_id' => $equipmentTypeId, 'floor_plan_zone_id' => $equipmentZoneId, 'map_x' => .72, 'map_y' => .48, 'asset_name' => 'Centrifuge 5810', 'asset_type' => 'Lab Equipment', 'location' => 'Instrument Room', 'estimated_value' => 8500.00, 'asset_status' => 'Active', 'created_at' => $now, 'updated_at' => $now],
            ['node_id' => $mainLabNodeId, 'area_id' => $commonAreaId, 'asset_type_id' => $safetyTypeId, 'floor_plan_zone_id' => $exitZoneId, 'map_x' => .50, 'map_y' => .84, 'asset_name' => 'Fire Extinguisher', 'asset_type' => 'Safety Equipment', 'location' => 'Common Safety Area', 'estimated_value' => 350.00, 'asset_status' => 'Active', 'created_at' => $now, 'updated_at' => $now],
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

        $this->call(SmartFloorPlanThreeDDemoSeeder::class);
        $this->call(SafetyDrillStudioSeeder::class);
    }
}
