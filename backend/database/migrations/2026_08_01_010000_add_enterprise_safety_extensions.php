<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('last_login_at')->nullable()->after('user_status');
        });

        Schema::table('assets', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->unsignedTinyInteger('battery_percentage')->nullable()->after('last_seen_at');
            $table->smallInteger('wifi_rssi')->nullable()->after('battery_percentage');
            $table->string('firmware_version')->nullable()->after('wifi_rssi');
            $table->timestamp('calibrated_at')->nullable()->after('firmware_version');
            $table->softDeletes();
        });

        Schema::table('alert_events', function (Blueprint $table): void {
            $table->timestamp('escalated_at')->nullable()->after('resolved_at');
            $table->foreignId('escalated_by')->nullable()->after('escalated_at')->constrained('users')->nullOnDelete();
        });

        Schema::create('user_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('role_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->string('full_name');
            $table->string('email')->unique();
            $table->string('phone_number')->nullable();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notification_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('display_name');
            $table->string('telegram_chat_id');
            $table->string('minimum_severity')->default('Warning');
            $table->boolean('receive_escalations_only')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('telegram_chat_id');
        });

        Schema::create('floor_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('location');
            $table->string('image_path')->nullable();
            $table->string('scan_source')->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('floor_plan_zones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('floor_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sensor_node_id')->nullable()->constrained('sensor_nodes')->nullOnDelete();
            $table->string('name');
            $table->json('polygon');
            $table->timestamps();
        });

        Schema::create('maintenance_tickets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sensor_node_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('priority')->default('Medium');
            $table->string('status')->default('Open');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
            $table->index(['sensor_node_id', 'status']);
        });

        Schema::create('scheduled_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->string('frequency');
            $table->string('format')->default('pdf');
            $table->string('recipient_email');
            $table->foreignId('node_id')->nullable()->constrained('sensor_nodes')->nullOnDelete();
            $table->date('last_sent_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('two_factor_credentials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('secret');
            $table->json('recovery_codes')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('backup_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path')->nullable();
            $table->string('status');
            $table->string('operation');
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backup_logs');
        Schema::dropIfExists('two_factor_credentials');
        Schema::dropIfExists('scheduled_reports');
        Schema::dropIfExists('maintenance_tickets');
        Schema::dropIfExists('floor_plan_zones');
        Schema::dropIfExists('floor_plans');
        Schema::dropIfExists('notification_recipients');
        Schema::dropIfExists('user_invitations');
        Schema::table('alert_events', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('escalated_by');
            $table->dropColumn('escalated_at');
        });
        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn(['battery_percentage', 'wifi_rssi', 'firmware_version', 'calibrated_at']);
        });
        Schema::table('assets', fn (Blueprint $table) => $table->dropSoftDeletes());
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('last_login_at'));
    }
};
