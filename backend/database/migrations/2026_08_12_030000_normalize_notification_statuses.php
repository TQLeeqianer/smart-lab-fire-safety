<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('notification_logs')->update([
            'message_status' => DB::raw('LOWER(message_status)'),
        ]);
    }

    public function down(): void
    {
        // Lowercase status values are the canonical representation.
    }
};
