<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->boolean('is_super_admin')->default(false)->after('description');
            $table->boolean('is_system_role')->default(false)->after('is_super_admin');
        });

        Schema::table('duty_rosters', function (Blueprint $table): void {
            $table->foreignId('substitute_user_id')->nullable()->after('user_id')->constrained('users')->nullOnDelete();
            $table->string('attendance_status')->default('Not Started')->after('roster_status');
            $table->timestamp('absence_escalated_at')->nullable()->after('attendance_status');
        });

        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->boolean('use_global_thresholds')->default(false)->after('flame_threshold');
            $table->string('health_status')->default('Unknown')->after('node_status');
            $table->timestamp('last_heartbeat_at')->nullable()->after('last_seen_at');
            $table->index(['health_status', 'last_heartbeat_at']);
        });

        Schema::create('access_requests', function (Blueprint $table): void {
            $table->id();
            $table->string('full_name');
            $table->string('email');
            $table->string('email_normalized')->index();
            $table->string('phone_number');
            $table->string('phone_normalized')->index();
            $table->string('staff_id');
            $table->string('staff_id_normalized')->index();
            $table->string('department')->nullable();
            $table->string('status')->default('Pending')->index();
            $table->text('rejection_reason')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('cooldown_until')->nullable();
            $table->string('request_ip_hash', 64)->nullable()->index();
            $table->timestamps();
        });

        Schema::create('duty_attendance_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('duty_roster_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('event_type');
            $table->timestamp('occurred_at');
            $table->text('reason')->nullable();
            $table->json('context')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['duty_roster_id', 'occurred_at']);
        });

        Schema::create('roster_handovers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('duty_roster_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sensor_heartbeats', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('node_id')->constrained('sensor_nodes')->cascadeOnDelete();
            $table->unsignedBigInteger('device_sequence');
            $table->boolean('incident_mode')->default(false);
            $table->unsignedTinyInteger('battery_percentage')->nullable();
            $table->smallInteger('wifi_rssi')->nullable();
            $table->string('firmware_version')->nullable();
            $table->timestamp('reported_at');
            $table->timestamps();
            $table->unique(['node_id', 'device_sequence']);
            $table->index(['node_id', 'reported_at']);
        });

        Schema::create('sensor_health_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('node_id')->constrained('sensor_nodes')->cascadeOnDelete();
            $table->string('from_status')->nullable();
            $table->string('to_status');
            $table->string('reason');
            $table->timestamp('observed_at');
            $table->json('context')->nullable();
            $table->timestamps();
            $table->index(['node_id', 'observed_at']);
        });

        Schema::create('alert_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('alert_id')->constrained('alert_events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel')->default('mobile');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->timestamps();
            $table->unique(['alert_id', 'user_id', 'channel']);
        });

        Schema::create('push_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('platform');
            $table->text('device_token');
            $table->string('token_hash', 64)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'platform', 'is_active']);
        });

        Schema::create('telegram_bot_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('bot_token');
            $table->text('gemini_api_key')->nullable();
            $table->string('gemini_model')->default('gemini-3.1-pro-preview');
            $table->string('default_chat_id')->nullable();
            $table->boolean('is_active')->default(false)->index();
            $table->timestamp('tested_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('system_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->json('value');
            $table->boolean('is_secret')->default(false);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');
        Schema::dropIfExists('telegram_bot_settings');
        Schema::dropIfExists('push_devices');
        Schema::dropIfExists('alert_receipts');
        Schema::dropIfExists('sensor_health_events');
        Schema::dropIfExists('sensor_heartbeats');
        Schema::dropIfExists('roster_handovers');
        Schema::dropIfExists('duty_attendance_events');
        Schema::dropIfExists('access_requests');

        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->dropIndex(['health_status', 'last_heartbeat_at']);
            $table->dropColumn(['use_global_thresholds', 'health_status', 'last_heartbeat_at']);
        });
        Schema::table('duty_rosters', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('substitute_user_id');
            $table->dropColumn(['attendance_status', 'absence_escalated_at']);
        });
        Schema::table('roles', fn (Blueprint $table) => $table->dropColumn(['is_super_admin', 'is_system_role']));
    }
};
