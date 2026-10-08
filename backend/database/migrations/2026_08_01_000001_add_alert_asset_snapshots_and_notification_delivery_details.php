<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_asset_snapshots', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('alert_id')->constrained('alert_events')->cascadeOnDelete();
            $table->foreignId('asset_id')->nullable()->constrained('assets')->nullOnDelete();
            $table->string('asset_name');
            $table->string('asset_type');
            $table->string('location');
            $table->decimal('estimated_value', 12, 2)->default(0);
            $table->string('asset_status');
            $table->timestamps();
        });

        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->unsignedSmallInteger('attempt_count')->default(0)->after('message_status');
            $table->text('last_error')->nullable()->after('attempt_count');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->dropColumn(['attempt_count', 'last_error']);
        });
        Schema::dropIfExists('alert_asset_snapshots');
    }
};
