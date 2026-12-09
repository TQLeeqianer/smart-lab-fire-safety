<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A weekly class held in one lab: its lecturer and its students. During a fire the lecturer ticks off this list. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lab_classes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->foreignId('lecturer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedTinyInteger('weekday');
            $table->time('starts_at');
            $table->time('ends_at');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('lab_class_student', function (Blueprint $table): void {
            $table->foreignId('lab_class_id')->constrained('lab_classes')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['lab_class_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lab_class_student');
        Schema::dropIfExists('lab_classes');
    }
};
