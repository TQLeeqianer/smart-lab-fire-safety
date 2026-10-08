<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('staff_id')->nullable()->unique()->after('phone_number');
            $table->string('department')->nullable()->after('staff_id');
            $table->string('job_title')->nullable()->after('department');
            $table->string('emergency_contact_name')->nullable()->after('job_title');
            $table->string('emergency_contact_phone')->nullable()->after('emergency_contact_name');
        });

        DB::table('users')->where('email', 'admin@smartlab.test')->update([
            'staff_id' => 'SL-ADM-0001',
            'department' => 'Laboratory Safety',
            'job_title' => 'Safety Operations Manager',
            'emergency_contact_name' => 'Campus Emergency Desk',
            'emergency_contact_phone' => '+6071234567',
        ]);
        DB::table('users')->where('email', 'duty@smartlab.test')->update([
            'staff_id' => 'SL-DUTY-0001',
            'department' => 'Laboratory Safety',
            'job_title' => 'Duty Safety Officer',
            'emergency_contact_name' => 'Campus Emergency Desk',
            'emergency_contact_phone' => '+6071234567',
        ]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['staff_id']);
            $table->dropColumn([
                'staff_id',
                'department',
                'job_title',
                'emergency_contact_name',
                'emergency_contact_phone',
            ]);
        });
    }
};
