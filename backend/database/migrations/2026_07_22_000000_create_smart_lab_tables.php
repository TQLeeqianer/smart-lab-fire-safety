<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('role_name')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->constrained('roles');
            $table->string('full_name')->nullable();
            $table->string('phone_number')->nullable();
            $table->string('user_status')->default('Active');
        });
        Schema::create('sensor_nodes', function (Blueprint $table) {
            $table->id();
            $table->string('node_code')->unique();
            $table->string('location');
            $table->unsignedInteger('smoke_threshold');
            $table->decimal('temperature_threshold', 6, 2);
            $table->boolean('flame_threshold')->default(true);
            $table->string('node_status')->default('Active');
            $table->timestamps();
        });
        Schema::create('duty_rosters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('shift_date');
            $table->time('start_time');
            $table->time('end_time');
            $table->string('roster_status')->default('Active');
            $table->timestamps();
        });
        Schema::create('sensor_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained('sensor_nodes')->cascadeOnDelete();
            $table->decimal('temperature', 6, 2);
            $table->decimal('humidity', 6, 2);
            $table->unsignedInteger('smoke_level');
            $table->boolean('flame_detected')->default(false);
            $table->timestamp('recorded_at');
            $table->timestamps();
        });
        Schema::create('assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained('sensor_nodes');
            $table->string('asset_name');
            $table->string('asset_type');
            $table->string('location');
            $table->decimal('estimated_value', 12, 2)->default(0);
            $table->string('asset_status')->default('OK');
            $table->timestamps();
        });
        Schema::create('alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('node_id')->constrained('sensor_nodes');
            $table->string('alert_type');
            $table->string('severity_level');
            $table->string('alert_status')->default('New');
            $table->timestamp('triggered_at');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();
        });
        Schema::create('alert_acknowledgements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained('alert_events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('remarks')->nullable();
            $table->timestamp('acknowledged_at');
            $table->timestamps();
        });
        Schema::create('notification_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained('alert_events')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('telegram_chat_id')->nullable();
            $table->string('message_status')->default('pending');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('alert_acknowledgements');
        Schema::dropIfExists('alert_events');
        Schema::dropIfExists('assets');
        Schema::dropIfExists('sensor_readings');
        Schema::dropIfExists('duty_rosters');
        Schema::dropIfExists('sensor_nodes');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('role_id'));
        Schema::dropIfExists('roles');
    }
};
