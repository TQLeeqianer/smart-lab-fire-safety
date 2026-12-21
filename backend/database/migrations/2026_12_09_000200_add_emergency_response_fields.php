<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a person's answer during a fire carries: where they are (room, GPS, the lab beacon their phone still hears),
 * how they are (the bot's questions), who confirmed them, and whether a call for help was taken back or escalated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roll_call_check_ins', function (Blueprint $table): void {
            $table->string('source', 20)->default('self')->after('needs_help');
            $table->foreignId('area_id')->nullable()->after('room')->constrained('areas')->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->foreignId('heard_area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->timestamp('heard_at')->nullable();
            $table->json('answers')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->unsignedSmallInteger('escalations')->default(0);
        });
        Schema::table('muster_points', function (Blueprint $table): void {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('radius_m')->default(60);
        });
        Schema::table('assets', function (Blueprint $table): void {
            $table->date('purchase_date')->nullable()->after('estimated_value');
            $table->text('contents')->nullable()->after('purchase_date');
        });
    }

    public function down(): void
    {
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn(['purchase_date', 'contents']));
        Schema::table('muster_points', fn (Blueprint $table) => $table->dropColumn(['latitude', 'longitude', 'radius_m']));
        Schema::table('roll_call_check_ins', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('area_id');
            $table->dropConstrainedForeignId('heard_area_id');
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn(['source', 'latitude', 'longitude', 'accuracy_m', 'heard_at', 'answers', 'answered_at', 'confirmed_at', 'cancelled_at', 'escalated_at', 'escalations']);
        });
    }
};
