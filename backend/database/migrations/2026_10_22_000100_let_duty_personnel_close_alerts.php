<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Duty staff may now close alerts (Resolved or False Alarm) from the phone, always with a remark, instead of waiting
 * for an administrator on the web.
 */
return new class extends Migration
{
    public function up(): void
    {
        $roleId = DB::table('roles')->where('role_name', 'Duty Personnel')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'alert.resolve')->value('id');
        if (! $roleId || ! $permissionId) {
            return;
        }
        DB::table('permission_role')->updateOrInsert(['permission_id' => $permissionId, 'role_id' => $roleId]);
        DB::table('roles')->where('id', $roleId)->where('description', 'Monitors alerts and acknowledges incidents.')
            ->update(['description' => 'Monitors alerts, acknowledges them and closes them with a remark.', 'updated_at' => now()]);
    }

    public function down(): void
    {
        $roleId = DB::table('roles')->where('role_name', 'Duty Personnel')->value('id');
        $permissionId = DB::table('permissions')->where('name', 'alert.resolve')->value('id');
        if ($roleId && $permissionId) {
            DB::table('permission_role')->where(['permission_id' => $permissionId, 'role_id' => $roleId])->delete();
        }
    }
};
