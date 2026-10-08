<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas', function (Blueprint $table): void {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('area_type')->default('Laboratory');
            $table->string('building')->nullable();
            $table->string('floor')->nullable();
            $table->string('room_code')->nullable();
            $table->foreignId('person_in_charge_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('Active');
            $table->timestamps();
        });

        Schema::create('asset_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('category');
            $table->string('default_risk_level')->default('Low');
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('floor_plans', function (Blueprint $table): void {
            $table->foreignId('area_id')->nullable()->after('id')->constrained('areas')->nullOnDelete();
            $table->string('status')->default('Draft')->after('scan_source');
        });
        Schema::table('floor_plan_zones', function (Blueprint $table): void {
            $table->string('baseline_risk_level')->default('Low')->after('name');
        });
        Schema::table('assets', function (Blueprint $table): void {
            $table->foreignId('area_id')->nullable()->after('node_id')->constrained('areas')->nullOnDelete();
            $table->foreignId('asset_type_id')->nullable()->after('area_id')->constrained('asset_types')->nullOnDelete();
            $table->foreignId('floor_plan_zone_id')->nullable()->after('asset_type_id')->constrained('floor_plan_zones')->nullOnDelete();
            $table->decimal('map_x', 8, 6)->nullable();
            $table->decimal('map_y', 8, 6)->nullable();
        });
        Schema::table('sensor_nodes', function (Blueprint $table): void {
            $table->foreignId('area_id')->nullable()->after('id')->constrained('areas')->nullOnDelete();
            $table->foreignId('floor_plan_zone_id')->nullable()->after('area_id')->constrained('floor_plan_zones')->nullOnDelete();
            $table->decimal('map_x', 8, 6)->nullable();
            $table->decimal('map_y', 8, 6)->nullable();
        });

        $locations = DB::table('sensor_nodes')->pluck('location')
            ->merge(DB::table('assets')->pluck('location'))
            ->merge(DB::table('floor_plans')->pluck('location'))
            ->filter()->unique()->values();
        foreach ($locations as $index => $location) {
            $areaId = DB::table('areas')->insertGetId([
                'code' => sprintf('AREA-%03d', $index + 1), 'name' => $location,
                'area_type' => 'Laboratory', 'status' => 'Active', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('sensor_nodes')->where('location', $location)->update(['area_id' => $areaId]);
            DB::table('assets')->where('location', $location)->update(['area_id' => $areaId]);
            DB::table('floor_plans')->where('location', $location)->update(['area_id' => $areaId]);
        }

        foreach (DB::table('assets')->pluck('asset_type')->filter()->unique()->values() as $assetType) {
            $typeId = DB::table('asset_types')->insertGetId([
                'name' => $assetType, 'category' => $this->category($assetType),
                'default_risk_level' => 'Low', 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('assets')->where('asset_type', $assetType)->update(['asset_type_id' => $typeId]);
        }
    }

    public function down(): void
    {
        Schema::table('sensor_nodes', fn (Blueprint $table) => $table->dropConstrainedForeignId('floor_plan_zone_id'));
        Schema::table('sensor_nodes', fn (Blueprint $table) => $table->dropConstrainedForeignId('area_id'));
        Schema::table('sensor_nodes', fn (Blueprint $table) => $table->dropColumn(['map_x', 'map_y']));
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('floor_plan_zone_id'));
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('asset_type_id'));
        Schema::table('assets', fn (Blueprint $table) => $table->dropConstrainedForeignId('area_id'));
        Schema::table('assets', fn (Blueprint $table) => $table->dropColumn(['map_x', 'map_y']));
        Schema::table('floor_plan_zones', fn (Blueprint $table) => $table->dropColumn('baseline_risk_level'));
        Schema::table('floor_plans', fn (Blueprint $table) => $table->dropConstrainedForeignId('area_id'));
        Schema::table('floor_plans', fn (Blueprint $table) => $table->dropColumn('status'));
        Schema::dropIfExists('asset_types');
        Schema::dropIfExists('areas');
    }

    private function category(string $type): string
    {
        $value = strtolower($type);

        return str_contains($value, 'chemical') || str_contains($value, 'reagent') ? 'Chemical'
            : (str_contains($value, 'safety') || str_contains($value, 'extinguisher') ? 'Safety Equipment' : 'Laboratory Equipment');
    }
};
