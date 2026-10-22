<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class SmartFloorPlanThreeDDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AreaDigitalTwinDemoSeeder::class);
        $building = Building::query()->where('code', 'BLD-SCI')->firstOrFail();
        $plan = $building->floorPlans()->where('floor_label', 'Ground')->firstOrFail();
        $source = base_path('../artifacts/smart-floor-plan-3d-room/demo/science-block-ground-floor.png');
        $imagePath = 'floor-plans/science-block-ground-floor-3d-demo.png';
        if (is_file($source)) {
            Storage::disk('public')->put($imagePath, file_get_contents($source));
            $plan->update(['image_path' => $imagePath, 'scan_source' => 'contour-import', 'status' => 'Published']);
        }

        $rooms = Area::query()->where('building_id', $building->id)->whereIn('room_code', ['R01', 'R02'])->get()->keyBy('room_code');
        $rooms->each(fn (Area $room) => $room->update(['ceiling_height_m' => $room->room_code === 'R01' ? 3.2 : 3.0]));
        foreach (['R01' => 'Chemical Preparation Room', 'R02' => 'Instrument Room'] as $code => $name) {
            $room = $rooms->get($code);
            $plan->zones()->where('area_id', $room->id)->where('name', $name)->update([
                'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY,
                'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            ]);
        }
        $common = $building->rooms()->where('room_code', 'C01')->first();
        if ($common) {
            $plan->zones()->where('area_id', $common->id)->update([
                'geometry_role' => FloorPlanZone::ROLE_INTERNAL_ZONE,
                'zone_type' => FloorPlanZone::TYPE_EXIT,
            ]);
        }

        $plan->zones()->updateOrCreate(['name' => 'R01 Affected Zone'], [
            'area_id' => $rooms['R01']->id,
            'zone_type' => FloorPlanZone::TYPE_HAZARD,
            'geometry_role' => FloorPlanZone::ROLE_INTERNAL_ZONE,
            'baseline_risk_level' => 'High',
            'polygon' => [[.12, .20], [.34, .20], [.34, .50], [.12, .50]],
        ]);
        $plan->zones()->updateOrCreate(['name' => 'R02 Equipment Zone'], [
            'area_id' => $rooms['R02']->id,
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'geometry_role' => FloorPlanZone::ROLE_INTERNAL_ZONE,
            'baseline_risk_level' => 'Medium',
            'polygon' => [[.62, .22], [.86, .22], [.86, .56], [.62, .56]],
        ]);

        foreach ([
            ['room' => 'R01', 'type' => FloorPlanFeature::TYPE_DOOR, 'label' => 'R01 Main Door', 'x' => .49, 'y' => .58, 'rotation' => 90],
            ['room' => 'R02', 'type' => FloorPlanFeature::TYPE_DOOR, 'label' => 'R02 Main Door', 'x' => .51, 'y' => .58, 'rotation' => 90],
            ['room' => 'R01', 'type' => FloorPlanFeature::TYPE_EMERGENCY_EXIT, 'label' => 'Emergency Exit A', 'x' => .10, 'y' => .72, 'rotation' => 180],
        ] as $item) {
            $plan->features()->updateOrCreate(['label' => $item['label']], [
                'area_id' => $rooms[$item['room']]->id,
                'feature_type' => $item['type'],
                'map_x' => $item['x'],
                'map_y' => $item['y'],
                'rotation_deg' => $item['rotation'],
            ]);
        }
    }
}
