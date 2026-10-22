<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hot_work_permits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('area_id')->constrained('areas')->cascadeOnDelete();
            $table->string('work', 160);
            $table->string('done_by', 120);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // Someone keeps watching the area for this long after the work stops.
            $table->unsignedSmallInteger('fire_watch_minutes')->default(30);
            $table->json('precautions');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('signed_off_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['area_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hot_work_permits');
    }
};
