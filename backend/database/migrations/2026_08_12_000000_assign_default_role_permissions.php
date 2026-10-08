<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('permissions')->updateOrInsert(
            ['name' => 'admin.access'],
            ['created_at' => now(), 'updated_at' => now()],
        );
        $allPermissions = DB::table('permissions')->pluck('id', 'name');

        $this->attachPermissions('System Administrator', $allPermissions->keys()->all(), $allPermissions);
        $this->attachPermissions('Duty Personnel', [
            'dashboard.view',
            'alert.view',
            'alert.acknowledge',
        ], $allPermissions);
    }

    private function attachPermissions(string $roleName, array $names, $permissions): void
    {
        $roleId = DB::table('roles')->where('role_name', $roleName)->value('id');
        if (! $roleId) {
            return;
        }

        foreach ($names as $name) {
            if ($permissionId = $permissions->get($name)) {
                DB::table('permission_role')->updateOrInsert([
                    'permission_id' => $permissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void {}
};
