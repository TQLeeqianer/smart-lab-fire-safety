<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** QR codes on lab doors and who signed in behind them, so a roll call knows who may still be inside. Only adds tables. */
    public function up(): void
    {
        Schema::create('door_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('area_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('token', 40)->unique();
            $table->timestamps();
        });

        Schema::create('room_presences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('area_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('device', 64)->nullable();
            $table->string('name');
            $table->timestamp('signed_in_at');
            $table->timestamp('signed_out_at')->nullable();
            $table->timestamps();
            $table->index(['area_id', 'signed_out_at']);
            $table->index(['device', 'signed_out_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_presences');
        Schema::dropIfExists('door_codes');
    }
};
