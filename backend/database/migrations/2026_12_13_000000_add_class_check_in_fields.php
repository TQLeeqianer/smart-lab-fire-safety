<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scanning a lab door's QR code is also class attendance, and keeps where the phone was at that moment: during a
 * fire, a phone still near that spot has not left the building.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('room_presences', function (Blueprint $table): void {
            $table->foreignId('lab_class_id')->nullable()->after('user_id')->constrained('lab_classes')->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable()->after('name');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->unsignedInteger('accuracy_m')->nullable()->after('longitude');
            // door (scanned out), safe (said "I am safe"), class_ended (signed out at the end of class).
            $table->string('signed_out_by', 20)->nullable()->after('signed_out_at');
        });
        // How an "I am safe" was backed up: assembly (GPS at the assembly point), moved (far from where they signed
        // in), lecturer (seen by their lecturer) or demo (the presentation button). Empty means only their word.
        Schema::table('roll_call_check_ins', function (Blueprint $table): void {
            $table->string('verified_by', 20)->nullable()->after('confirmed_at');
        });
    }

    public function down(): void
    {
        Schema::table('room_presences', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('lab_class_id');
            $table->dropColumn(['latitude', 'longitude', 'accuracy_m', 'signed_out_by']);
        });
        Schema::table('roll_call_check_ins', function (Blueprint $table): void {
            $table->dropColumn('verified_by');
        });
    }
};
