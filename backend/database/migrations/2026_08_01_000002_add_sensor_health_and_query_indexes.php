<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->string('device_key_hash')->nullable()->after('node_status');
            $table->timestamp('last_seen_at')->nullable()->after('device_key_hash');
            $table->index('last_seen_at');
        });
        Schema::table('sensor_readings', function (Blueprint $table): void {
            $table->index(['node_id', 'recorded_at']);
        });
        Schema::table('alert_events', function (Blueprint $table): void {
            $table->index(['node_id', 'alert_status', 'triggered_at']);
            $table->index(['alert_status', 'triggered_at']);
        });
    }

    public function down(): void
    {
        Schema::table('alert_events', function (Blueprint $table): void {
            $table->dropIndex(['node_id', 'alert_status', 'triggered_at']);
            $table->dropIndex(['alert_status', 'triggered_at']);
        });
        Schema::table('sensor_readings', function (Blueprint $table): void {
            $table->dropIndex(['node_id', 'recorded_at']);
        });
        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->dropIndex(['last_seen_at']);
            $table->dropColumn(['device_key_hash', 'last_seen_at']);
        });
    }
};
