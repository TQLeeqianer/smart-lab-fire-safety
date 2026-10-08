<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('assets')
            ->whereNotIn('asset_status', ['Active', 'Maintenance', 'Inactive'])
            ->update(['asset_status' => 'Active']);

        DB::table('duty_rosters')
            ->where('roster_status', 'Active')
            ->update(['roster_status' => 'Scheduled']);
    }

    public function down(): void
    {
        // Normalized operational state cannot be reconstructed safely.
    }
};
