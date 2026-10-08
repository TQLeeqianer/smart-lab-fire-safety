<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensor_readings', fn (Blueprint $table) => $table->string('source')->default('device')->after('received_at'));
        Schema::table('alert_events', fn (Blueprint $table) => $table->string('source')->default('device')->after('alert_status'));
    }

    public function down(): void
    {
        Schema::table('alert_events', fn (Blueprint $table) => $table->dropColumn('source'));
        Schema::table('sensor_readings', fn (Blueprint $table) => $table->dropColumn('source'));
    }
};
