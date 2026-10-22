<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shift_handovers', function (Blueprint $table) {
            $table->id();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            // False while the shift is still running, when someone made the handover early.
            $table->boolean('complete')->default(true);
            // What the shift looked like when it ended, kept as it was.
            $table->json('summary');
            $table->text('notes')->nullable();
            $table->foreignId('notes_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('notes_at')->nullable();
            $table->timestamps();
            $table->unique(['starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_handovers');
    }
};
