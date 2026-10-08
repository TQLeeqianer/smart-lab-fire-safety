<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->timestamp('next_calibration_at')->nullable()->after('calibrated_at');
            $table->string('calibration_status')->default('Current')->after('next_calibration_at');
        });
    }

    public function down(): void
    {
        Schema::table('sensor_nodes', fn (Blueprint $table) => $table->dropColumn(['next_calibration_at', 'calibration_status']));
    }
};
