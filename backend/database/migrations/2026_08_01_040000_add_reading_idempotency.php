<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensor_readings', function (Blueprint $table): void {
            $table->unsignedBigInteger('device_sequence_number')->nullable()->after('node_id');
            $table->timestamp('received_at')->nullable()->after('recorded_at');
            $table->unique(['node_id', 'device_sequence_number']);
        });
    }

    public function down(): void
    {
        Schema::table('sensor_readings', function (Blueprint $table): void {
            $table->dropUnique(['node_id', 'device_sequence_number']);
            $table->dropColumn(['device_sequence_number', 'received_at']);
        });
    }
};
