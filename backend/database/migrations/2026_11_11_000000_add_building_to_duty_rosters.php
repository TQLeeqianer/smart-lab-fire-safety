<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Which building a shift looks after. Existing shifts stay empty, which means every building, as before.
    public function up(): void
    {
        Schema::table('duty_rosters', function (Blueprint $table): void {
            $table->foreignId('building_id')->nullable()->after('substitute_user_id')->constrained('buildings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('duty_rosters', fn (Blueprint $table) => $table->dropConstrainedForeignId('building_id'));
    }
};
