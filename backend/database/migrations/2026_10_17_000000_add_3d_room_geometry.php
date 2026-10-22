<?php

use App\Models\FloorPlanZone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('areas', function (Blueprint $table): void {
            $table->decimal('ceiling_height_m', 5, 2)->default(3.20)->after('floor');
        });
        Schema::table('floor_plan_zones', function (Blueprint $table): void {
            $table->string('geometry_role')->default(FloorPlanZone::ROLE_INTERNAL_ZONE)->after('zone_type');
        });
        Schema::create('floor_plan_features', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('floor_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('area_id')->nullable()->constrained('areas')->nullOnDelete();
            $table->string('feature_type');
            $table->string('label')->nullable();
            $table->decimal('map_x', 8, 6);
            $table->decimal('map_y', 8, 6);
            $table->decimal('rotation_deg', 7, 2)->default(0);
            $table->timestamps();
        });

        DB::table('floor_plan_zones')
            ->whereNotNull('area_id')
            ->whereIn('floor_plan_id', DB::table('floor_plans')->select('id')->whereNull('area_id'))
            ->update(['geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY]);
    }

    public function down(): void
    {
        Schema::dropIfExists('floor_plan_features');
        Schema::table('floor_plan_zones', fn (Blueprint $table) => $table->dropColumn('geometry_role'));
        Schema::table('areas', fn (Blueprint $table) => $table->dropColumn('ceiling_height_m'));
    }
};
