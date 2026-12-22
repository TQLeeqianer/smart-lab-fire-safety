<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A lecturer can move one week's class to another date and time ("Tuesday's class is on next Thursday instead").
 * The date it leaves is marked moved, the date it goes to gets the class at its new times. Kept apart from status,
 * which says who teaches, so a moved class can still be covered or confirmed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('class_days', function (Blueprint $table): void {
            // moved: no class on this date; extra: the class runs on this date at starts_at to ends_at.
            $table->string('session', 10)->nullable()->after('status');
            $table->time('starts_at')->nullable()->after('session');
            $table->time('ends_at')->nullable()->after('starts_at');
            $table->date('moved_to')->nullable()->after('ends_at');
            $table->date('moved_from')->nullable()->after('moved_to');
        });
    }

    public function down(): void
    {
        Schema::table('class_days', function (Blueprint $table): void {
            $table->dropColumn(['session', 'starts_at', 'ends_at', 'moved_to', 'moved_from']);
        });
    }
};
