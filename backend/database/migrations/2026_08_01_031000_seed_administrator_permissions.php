<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $permissions = ['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge', 'alert.resolve', 'sensor.manage', 'asset.manage', 'roster.manage', 'user.manage', 'report.export', 'audit.view', 'settings.manage'];
        foreach ($permissions as $permission) {
            DB::table('permissions')->updateOrInsert(['name' => $permission], ['created_at' => now(), 'updated_at' => now()]);
        }
        $roleId = DB::table('roles')->where('role_name', 'System Administrator')->value('id');
        if ($roleId) {
            foreach (DB::table('permissions')->pluck('id') as $permissionId) {
                DB::table('permission_role')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
            }
        }
    }

    public function down(): void {}
};
