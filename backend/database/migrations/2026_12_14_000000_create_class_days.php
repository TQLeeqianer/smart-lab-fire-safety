<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row for one class on one date, only when that day differs from the timetable or needed a question: the lecturer
 * is on leave, someone covers, or the lecturer did not scan in and was asked. The weekly class itself never changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('class_days', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lab_class_id')->constrained('lab_classes')->cascadeOnDelete();
            $table->date('date');
            // leave: the lecturer is away; covered: substitute_id teaches; here: the lecturer said they came.
            $table->string('status', 20)->nullable();
            $table->foreignId('substitute_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('asked_at')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->timestamps();
            $table->unique(['lab_class_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('class_days');
    }
};
