<?php

namespace App\Services;

use App\Models\Building;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BuildingRoomBackfill
{
    public function run(): void
    {
        DB::transaction(function (): void {
            DB::table('areas')->orderBy('id')->get()->each(function (object $room): void {
                $name = trim((string) ($room->building ?? ''));
                $building = $this->findOrCreateBuilding($name);

                DB::table('areas')->where('id', $room->id)->update([
                    'building_id' => $building->id,
                    'updated_at' => now(),
                ]);
            });

            DB::table('floor_plans')->whereNotNull('area_id')->orderBy('id')->get()
                ->each(function (object $floorPlan): void {
                    $buildingId = DB::table('areas')->where('id', $floorPlan->area_id)->value('building_id');

                    DB::table('floor_plans')->where('id', $floorPlan->id)->update([
                        'building_id' => $buildingId,
                        'updated_at' => now(),
                    ]);
                });

            DB::table('floor_plan_zones')->orderBy('id')->get()->each(function (object $zone): void {
                $roomId = DB::table('floor_plans')->where('id', $zone->floor_plan_id)->value('area_id');

                DB::table('floor_plan_zones')->where('id', $zone->id)->update([
                    'area_id' => $roomId,
                    'updated_at' => now(),
                ]);
            });
        });
    }

    private function findOrCreateBuilding(string $legacyName): Building
    {
        if ($legacyName === '') {
            return Building::query()->firstOrCreate(
                ['code' => 'BLD-UNASSIGNED'],
                ['name' => 'Unassigned Building', 'status' => 'Active'],
            );
        }

        $existing = Building::query()->where('name', $legacyName)->first();
        if ($existing !== null) {
            return $existing;
        }

        $baseCode = 'BLD-'.strtoupper(Str::slug($legacyName));
        $code = $baseCode;
        if (Building::query()->where('code', $code)->exists()) {
            $code .= '-'.strtoupper(substr(sha1($legacyName), 0, 6));
        }

        return Building::query()->create([
            'code' => $code,
            'name' => $legacyName,
            'status' => 'Active',
        ]);
    }
}
