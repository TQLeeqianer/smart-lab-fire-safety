<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Fire assembly points with a QR code, and the roll calls people answer by scanning it. Only adds tables. */
    public function up(): void
    {
        Schema::create('muster_points', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('building_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('token', 40)->unique();
            $table->timestamps();
        });

        Schema::create('roll_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('muster_point_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_event_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('practice')->default(false);
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
            $table->index(['muster_point_id', 'ended_at']);
        });

        Schema::create('roll_call_check_ins', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('roll_call_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device', 64)->nullable();
            $table->string('name');
            $table->string('room')->nullable();
            $table->boolean('needs_help')->default(false);
            $table->timestamp('checked_in_at');
            $table->timestamps();
            $table->index(['roll_call_id', 'device']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roll_call_check_ins');
        Schema::dropIfExists('roll_calls');
        Schema::dropIfExists('muster_points');
    }
};
