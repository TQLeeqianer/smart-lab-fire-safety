<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A second assembly point per building, for a day the main one is closed, and the roll call that was moved to it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('muster_points', function (Blueprint $table) {
            $table->string('backup_name', 120)->nullable()->after('radius_m');
            $table->decimal('backup_latitude', 10, 7)->nullable()->after('backup_name');
            $table->decimal('backup_longitude', 10, 7)->nullable()->after('backup_latitude');
        });
        Schema::table('roll_calls', function (Blueprint $table) {
            $table->timestamp('moved_to_backup_at')->nullable()->after('ended_at');
            $table->foreignId('moved_by')->nullable()->after('moved_to_backup_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('roll_calls', function (Blueprint $table) {
            $table->dropConstrainedForeignId('moved_by');
            $table->dropColumn('moved_to_backup_at');
        });
        Schema::table('muster_points', fn (Blueprint $table) => $table->dropColumn(['backup_name', 'backup_latitude', 'backup_longitude']));
    }
};
