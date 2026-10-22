<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class AreaDigitalTwinDemoSeeder extends Seeder
{
    public function run(): void
    {
        $building = Building::query()->where('code', 'BLD-SCI')->first()
            ?? Building::query()->where('name', 'Science Block')->first()
            ?? new Building;
        $building->fill(['code' => 'BLD-SCI', 'name' => 'Science Block', 'status' => 'Active'])->save();
        $chemicalRoom = Area::query()->updateOrCreate(['code' => 'LAB-01'], ['building_id' => $building->id, 'name' => 'Chemical Preparation Room', 'area_type' => 'Laboratory', 'building' => $building->name, 'floor' => 'Ground', 'room_code' => 'R01', 'status' => 'Active']);
        $instrumentRoom = Area::query()->updateOrCreate(['code' => 'STORE-01'], ['building_id' => $building->id, 'name' => 'Instrument Room', 'area_type' => 'Laboratory', 'building' => $building->name, 'floor' => 'Ground', 'room_code' => 'R02', 'status' => 'Active']);
        $commonRoom = Area::query()->updateOrCreate(['code' => 'COMMON-01'], ['building_id' => $building->id, 'name' => 'Common Safety Area', 'area_type' => 'Other', 'building' => $building->name, 'floor' => 'Ground', 'room_code' => 'C01', 'status' => 'Active']);
        $types = collect([
            ['name' => 'Flammable Chemical', 'category' => 'Chemical', 'category_code' => 'CHEM', 'type_code' => 'CHEM-FLAM', 'default_risk_level' => 'High'],
            ['name' => 'Laboratory Equipment', 'category' => 'Laboratory Equipment', 'category_code' => 'LABE', 'type_code' => 'LABE-EQUIP', 'default_risk_level' => 'Medium'],
            ['name' => 'IT Infrastructure', 'category' => 'Electrical / IT', 'category_code' => 'ELEC', 'type_code' => 'ELEC-IT', 'default_risk_level' => 'High'],
            ['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'category_code' => 'SAFE', 'type_code' => 'SAFE-FIRE', 'default_risk_level' => 'Low'],
        ])->mapWithKeys(fn ($item) => [$item['name'] => AssetType::query()->updateOrCreate(['name' => $item['name']], [...$item, 'is_active' => true])]);
        Storage::disk('public')->put('floor-plans/main-laboratory.png', file_get_contents(public_path('images/main-laboratory-floor-plan.png')));
        $plan = $building->floorPlans()->updateOrCreate(['floor_label' => 'Ground'], ['area_id' => null, 'name' => 'Science Block Ground Floor', 'location' => $building->name, 'image_path' => 'floor-plans/main-laboratory.png', 'scan_source' => 'manual', 'status' => 'Published', 'created_by' => User::query()->value('id')]);
        $zones = collect([
            ['name' => 'Chemical Preparation Room', 'area' => $chemicalRoom, 'risk' => 'High', 'polygon' => [[.04, .08], [.49, .08], [.49, .72], [.04, .72]]],
            ['name' => 'Instrument Room', 'area' => $instrumentRoom, 'risk' => 'Medium', 'polygon' => [[.51, .08], [.96, .08], [.96, .72], [.51, .72]]],
            ['name' => 'Common Safety Area', 'area' => $commonRoom, 'risk' => 'Low', 'polygon' => [[.04, .74], [.96, .74], [.96, .96], [.04, .96]]],
        ])->mapWithKeys(fn ($item) => [$item['name'] => $plan->zones()->updateOrCreate(['name' => $item['name']], ['area_id' => $item['area']->id, 'baseline_risk_level' => $item['risk'], 'polygon' => $item['polygon']])]);
        $chemicalNode = SensorNode::query()->updateOrCreate(['node_code' => 'NODE-001'], ['area_id' => $chemicalRoom->id, 'floor_plan_zone_id' => $zones['Chemical Preparation Room']->id, 'map_x' => .28, 'map_y' => .35, 'location' => $chemicalRoom->name, 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $instrumentNode = SensorNode::query()->updateOrCreate(['node_code' => 'NODE-003'], ['area_id' => $instrumentRoom->id, 'floor_plan_zone_id' => $zones['Instrument Room']->id, 'map_x' => .70, 'map_y' => .36, 'location' => $instrumentRoom->name, 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        foreach ([
            ['name' => 'Acetone Stock', 'code' => 'CHEM-FLAM-001', 'room' => $chemicalRoom, 'node' => $chemicalNode, 'legacy' => 'Chemical', 'type' => 'Flammable Chemical', 'zone' => 'Chemical Preparation Room', 'x' => .20, 'y' => .30, 'value' => 120],
            ['name' => 'Centrifuge 5810', 'code' => 'LABE-EQUIP-001', 'room' => $instrumentRoom, 'node' => $instrumentNode, 'legacy' => 'Lab Equipment', 'type' => 'Laboratory Equipment', 'zone' => 'Instrument Room', 'x' => .72, 'y' => .48, 'value' => 8500],
            ['name' => 'Fire Extinguisher', 'code' => 'SAFE-FIRE-001', 'room' => $commonRoom, 'node' => $chemicalNode, 'legacy' => 'Safety Equipment', 'type' => 'Fire Safety Equipment', 'zone' => 'Common Safety Area', 'x' => .50, 'y' => .84, 'value' => 350],
        ] as $item) {
            Asset::withTrashed()->updateOrCreate(['asset_name' => $item['name']], ['deleted_at' => null, 'node_id' => $item['node']->id, 'area_id' => $item['room']->id, 'asset_type_id' => $types[$item['type']]->id, 'asset_code' => $item['code'], 'floor_plan_zone_id' => $zones[$item['zone']]->id, 'map_x' => $item['x'], 'map_y' => $item['y'], 'asset_type' => $item['legacy'], 'location' => $item['room']->name, 'estimated_value' => $item['value'], 'asset_status' => 'Active']);
        }
    }
}
