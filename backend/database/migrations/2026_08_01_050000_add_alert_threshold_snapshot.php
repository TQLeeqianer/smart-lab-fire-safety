<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_events', function (Blueprint $table): void {
            $table->json('threshold_snapshot')->nullable()->after('sensor_reading_id');
        });
    }

    public function down(): void
    {
        Schema::table('alert_events', fn (Blueprint $table) => $table->dropColumn('threshold_snapshot'));
    }
};
