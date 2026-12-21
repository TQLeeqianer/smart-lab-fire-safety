<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The three people in a university lab: the lab manager who runs it, the lecturer who teaches in it and the student.
 * Super Admin becomes Lab Manager and Duty Personnel becomes Lecturer, so every existing account keeps working.
 * Lecturers no longer close alerts: the lab manager decides when a fire is over.
 */
return new class extends Migration
{
    public const NEW_PERMISSIONS = ['safety.respond', 'class.manage', 'claim.manage'];

    public const LECTURER = ['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge', 'safety.respond', 'drill.view', 'drill.respond'];

    public const STUDENT = ['admin.access', 'safety.respond'];

    public function up(): void
    {
        foreach (self::NEW_PERMISSIONS as $name) {
            DB::table('permissions')->updateOrInsert(['name' => $name], ['created_at' => now(), 'updated_at' => now()]);
        }
        if (! DB::table('roles')->exists()) {
            return;
        }

        DB::table('roles')->where('role_name', 'Super Admin')->update([
            'role_name' => 'Lab Manager',
            'description' => 'Runs the lab: sets up rooms, sensors and equipment, adds lecturers and students, closes alerts and files insurance claims.',
            'updated_at' => now(),
        ]);
        DB::table('roles')->where('role_name', 'Duty Personnel')->update([
            'role_name' => 'Lecturer',
            'description' => 'Teaches in the lab. Answers alerts, leads the class out and confirms every student reached the assembly point.',
            'updated_at' => now(),
        ]);
        if (! DB::table('roles')->where('role_name', 'Student')->exists()) {
            DB::table('roles')->insert([
                'role_name' => 'Student',
                'description' => 'Uses the app. When the alarm rings, leaves the lab and presses I am safe, or I need help.',
                'is_super_admin' => false,
                'is_system_role' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $this->grantExactly('Lecturer', self::LECTURER);
        $this->grantExactly('Student', self::STUDENT);
        $admin = DB::table('roles')->where('role_name', 'Admin')->value('id');
        if ($admin) {
            foreach (DB::table('permissions')->whereIn('name', self::NEW_PERMISSIONS)->pluck('id') as $permissionId) {
                DB::table('permission_role')->insertOrIgnore(['permission_id' => $permissionId, 'role_id' => $admin]);
            }
        }
    }

    private function grantExactly(string $role, array $names): void
    {
        $roleId = DB::table('roles')->where('role_name', $role)->value('id');
        if (! $roleId) {
            return;
        }
        DB::table('permission_role')->where('role_id', $roleId)->delete();
        foreach (DB::table('permissions')->whereIn('name', $names)->pluck('id') as $permissionId) {
            DB::table('permission_role')->insert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        }
    }

    public function down(): void
    {
        DB::table('roles')->where('role_name', 'Lab Manager')->update(['role_name' => 'Super Admin']);
        DB::table('roles')->where('role_name', 'Lecturer')->update(['role_name' => 'Duty Personnel']);
    }
};
