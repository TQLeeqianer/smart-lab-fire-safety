<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Monthly checks of fire extinguishers and other fire safety equipment. Only adds a table. */
    public function up(): void
    {
        Schema::create('fire_equipment_checks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('asset_id')->constrained()->cascadeOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at');
            $table->boolean('passed');
            $table->json('failed_items')->nullable();
            $table->date('service_due_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['asset_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fire_equipment_checks');
    }
};
