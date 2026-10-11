<?php

use App\Services\BuildingRoomBackfill;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name')->unique();
            $table->string('address_or_block')->nullable();
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::table('areas', function (Blueprint $table): void {
            $table->foreignId('building_id')->nullable()->after('id')->constrained()->restrictOnDelete();
        });
        Schema::table('floor_plans', function (Blueprint $table): void {
            $table->foreignId('building_id')->nullable()->after('id')->constrained()->restrictOnDelete();
            $table->string('floor_label')->nullable()->after('name');
        });
        Schema::table('floor_plan_zones', function (Blueprint $table): void {
            $table->foreignId('area_id')->nullable()->after('floor_plan_id')->constrained('areas')->nullOnDelete();
        });

        app(BuildingRoomBackfill::class)->run();

        Schema::table('areas', function (Blueprint $table): void {
            $table->unique(['building_id', 'room_code']);
        });
    }

    public function down(): void
    {
        Schema::table('areas', function (Blueprint $table): void {
            $table->dropUnique(['building_id', 'room_code']);
            $table->dropConstrainedForeignId('building_id');
        });
        Schema::table('floor_plan_zones', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('area_id');
        });
        Schema::table('floor_plans', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('building_id');
            $table->dropColumn('floor_label');
        });
        Schema::dropIfExists('buildings');
    }
};
