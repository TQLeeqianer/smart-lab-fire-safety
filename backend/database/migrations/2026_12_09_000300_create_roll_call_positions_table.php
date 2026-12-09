<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a person's phone last was during a roll call: its GPS fix and the lab beacon it can still hear. It never
 * marks anyone safe by itself; it tells the lecturer who has probably arrived and whose "I am safe" does not fit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roll_call_positions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('roll_call_id')->constrained('roll_calls')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->foreignId('heard_area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->timestamp('reported_at');
            $table->unique(['roll_call_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('roll_call_positions');
    }
};
