<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class SafetyDrillStudioSeeder extends Seeder
{
    public function run(): void
    {
        $administrator = User::query()->where('email', 'admin@smartlab.test')->firstOrFail();
        $responder = User::query()->where('email', 'duty@smartlab.test')->firstOrFail();
        $responderPermission = Permission::query()->firstOrCreate(['name' => 'drill.respond']);
        $responder->role?->permissions()->syncWithoutDetaching([$responderPermission->id]);
        $managerPermissions = collect(['drill.manage', 'drill.view'])
            ->map(fn (string $name): int => Permission::query()->firstOrCreate(['name' => $name])->id)
            ->all();
        $administrator->role?->permissions()->syncWithoutDetaching($managerPermissions);

        $building = Building::query()->updateOrCreate(['code' => 'BLD-SCI'], ['name' => 'Science Block', 'status' => 'Active']);
        $area = Area::query()->updateOrCreate(['code' => 'LAB-01'], [
            'building_id' => $building->id,
            'name' => 'Chemical Preparation Room',
            'area_type' => 'Laboratory',
            'building' => 'Science Block',
            'floor' => 'Ground',
            'room_code' => 'R01',
            'status' => 'Active',
        ]);
        $instrumentRoom = Area::query()->updateOrCreate(['code' => 'STORE-01'], ['building_id' => $building->id, 'name' => 'Instrument Room', 'area_type' => 'Laboratory', 'building' => $building->name, 'floor' => 'Ground', 'room_code' => 'R02', 'status' => 'Active']);
        $commonRoom = Area::query()->updateOrCreate(['code' => 'COMMON-01'], ['building_id' => $building->id, 'name' => 'Common Safety Area', 'area_type' => 'Other', 'building' => $building->name, 'floor' => 'Ground', 'room_code' => 'C01', 'status' => 'Active']);
        $types = collect([
            ['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High'],
            ['name' => 'Laboratory Equipment', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Medium'],
            ['name' => 'IT Infrastructure', 'category' => 'Electrical / IT', 'default_risk_level' => 'High'],
            ['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low'],
        ])->mapWithKeys(fn (array $item) => [
            $item['name'] => AssetType::query()->updateOrCreate(['name' => $item['name']], [...$item, 'is_active' => true]),
        ]);
        $planImage = file_get_contents(public_path('images/main-laboratory-floor-plan.png'));
        Storage::disk('public')->put('floor-plans/main-laboratory.png', $planImage);
        $plan = $building->floorPlans()->updateOrCreate(['floor_label' => 'Ground'], [
            'area_id' => null,
            'name' => 'Science Block Ground Floor',
            'location' => $building->name,
            'image_path' => 'floor-plans/main-laboratory.png',
            'scan_source' => 'manual',
            'status' => 'Published',
            'created_by' => $administrator->id,
        ]);
        $chemicalZone = $plan->zones()->updateOrCreate(['name' => 'Chemical Preparation Room'], [
            'area_id' => $area->id,
            'zone_type' => FloorPlanZone::TYPE_HAZARD,
            'baseline_risk_level' => 'High',
            'polygon' => [[.04, .08], [.49, .08], [.49, .72], [.04, .72]],
        ]);
        $equipmentZone = $plan->zones()->updateOrCreate(['name' => 'Instrument Room'], [
            'area_id' => $instrumentRoom->id,
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'baseline_risk_level' => 'Medium',
            'polygon' => [[.51, .08], [.96, .08], [.96, .72], [.51, .72]],
        ]);
        $exitZone = $plan->zones()->updateOrCreate(['name' => 'Common Safety Area'], [
            'area_id' => $commonRoom->id,
            'zone_type' => FloorPlanZone::TYPE_EXIT,
            'baseline_risk_level' => 'Low',
            'polygon' => [[.04, .74], [.96, .74], [.96, .96], [.04, .96]],
        ]);

        $chemicalNode = SensorNode::query()->updateOrCreate(['node_code' => 'NODE-001'], [
            'area_id' => $area->id,
            'floor_plan_zone_id' => $chemicalZone->id,
            'map_x' => .28,
            'map_y' => .35,
            'location' => $area->name,
            'smoke_threshold' => 450,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        $equipmentNode = SensorNode::query()->updateOrCreate(['node_code' => 'NODE-003'], [
            'area_id' => $instrumentRoom->id,
            'floor_plan_zone_id' => $equipmentZone->id,
            'map_x' => .70,
            'map_y' => .36,
            'location' => $instrumentRoom->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 45,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);
        foreach ([
            ['name' => 'Server Rack Alpha', 'legacy' => 'IT Infrastructure', 'type' => 'IT Infrastructure', 'zone' => $equipmentZone, 'node' => $equipmentNode, 'x' => .68, 'y' => .28, 'value' => 45000],
            ['name' => 'Acetone Stock', 'legacy' => 'Chemical', 'type' => 'Flammable Chemical', 'zone' => $chemicalZone, 'node' => $chemicalNode, 'x' => .20, 'y' => .30, 'value' => 120],
            ['name' => 'Centrifuge 5810', 'legacy' => 'Lab Equipment', 'type' => 'Laboratory Equipment', 'zone' => $equipmentZone, 'node' => $equipmentNode, 'x' => .72, 'y' => .48, 'value' => 8500],
            ['name' => 'Fire Extinguisher', 'legacy' => 'Safety Equipment', 'type' => 'Fire Safety Equipment', 'zone' => $exitZone, 'node' => $chemicalNode, 'x' => .50, 'y' => .84, 'value' => 350],
        ] as $item) {
            $room = $item['zone']->area_id === $instrumentRoom->id ? $instrumentRoom : ($item['zone']->area_id === $commonRoom->id ? $commonRoom : $area);
            Asset::query()->updateOrCreate(['asset_name' => $item['name']], [
                'node_id' => $item['node']->id,
                'area_id' => $room->id,
                'asset_type_id' => $types[$item['type']]->id,
                'floor_plan_zone_id' => $item['zone']->id,
                'map_x' => $item['x'],
                'map_y' => $item['y'],
                'asset_type' => $item['legacy'],
                'location' => $room->name,
                'estimated_value' => $item['value'],
                'asset_status' => 'Active',
            ]);
        }

        DutyRoster::query()->updateOrCreate([
            'user_id' => $responder->id,
            'shift_date' => now(config('app.operational_timezone'))->toDateString(),
        ], [
            'start_time' => '08:00:00',
            'end_time' => '16:00:00',
            'roster_status' => 'Scheduled',
        ]);
        SystemSetting::putValue('safety_drill_training_profile', [
            'version' => 1,
            'acknowledgement_target_seconds' => 60,
            'response_start_target_seconds' => 120,
        ], false, $administrator->id);

        Storage::disk('public')->put('floor-plans/builder-practice.png', $planImage);
        $draftArea = Area::query()->updateOrCreate(['code' => 'LAB-BUILDER'], [
            'building_id' => $building->id,
            'name' => 'Builder Practice Laboratory',
            'area_type' => 'Laboratory',
            'building' => 'Science Block',
            'floor' => 'Ground',
            'room_code' => 'B01',
            'status' => 'Active',
        ]);
        $draftPlan = $draftArea->floorPlans()->updateOrCreate(['name' => 'Builder Practice Draft'], [
            'location' => $draftArea->name,
            'image_path' => 'floor-plans/builder-practice.png',
            'scan_source' => 'manual',
            'status' => 'Draft',
            'created_by' => $administrator->id,
        ]);
        $draftPlan->zones()->updateOrCreate(['name' => 'Unfinished Work Area'], [
            'zone_type' => FloorPlanZone::TYPE_OPERATIONAL,
            'baseline_risk_level' => 'Medium',
            'polygon' => [[.10, .10], [.80, .10], [.80, .70], [.10, .70]],
        ]);
    }
}
