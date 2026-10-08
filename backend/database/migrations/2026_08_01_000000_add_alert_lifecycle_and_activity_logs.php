<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('alert_events', function (Blueprint $table): void {
            $table->foreignId('sensor_reading_id')->nullable()->after('node_id')->constrained('sensor_readings')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->after('resolved_at')->constrained('users')->nullOnDelete();
            $table->string('resolution_type')->nullable()->after('resolved_by');
            $table->text('resolution_remarks')->nullable()->after('resolution_type');
        });

        Schema::create('activity_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('subject_type');
            $table->unsignedBigInteger('subject_id');
            $table->json('metadata')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::table('alert_events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sensor_reading_id');
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['resolution_type', 'resolution_remarks']);
        });
    }
};
