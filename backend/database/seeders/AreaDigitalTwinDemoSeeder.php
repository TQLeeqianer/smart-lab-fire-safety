<?php

namespace Database\Seeders;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class AreaDigitalTwinDemoSeeder extends Seeder
{
    public function run(): void
    {
        $area = Area::query()->updateOrCreate(['code' => 'LAB-01'], ['name' => 'Main Laboratory', 'area_type' => 'Laboratory', 'building' => 'Science Block', 'floor' => 'Ground', 'room_code' => 'G-01', 'status' => 'Active']);
        Area::query()->where('name', 'Main Laboratory')->whereKeyNot($area->id)->get()->each(function (Area $duplicate) use ($area): void {
            $duplicate->floorPlans()->update(['area_id' => $area->id]);
            $duplicate->assets()->update(['area_id' => $area->id]);
            $duplicate->sensorNodes()->update(['area_id' => $area->id]);
            $duplicate->delete();
        });
        $types = collect([
            ['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High'],
            ['name' => 'Laboratory Equipment', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Medium'],
            ['name' => 'IT Infrastructure', 'category' => 'Electrical / IT', 'default_risk_level' => 'High'],
            ['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low'],
        ])->mapWithKeys(fn ($item) => [$item['name'] => AssetType::query()->updateOrCreate(['name' => $item['name']], [...$item, 'is_active' => true])]);
        Storage::disk('public')->put('floor-plans/main-laboratory.png', file_get_contents(public_path('images/main-laboratory-floor-plan.png')));
        $plan = $area->floorPlans()->updateOrCreate(['name' => 'Main Laboratory Plan'], ['location' => $area->name, 'image_path' => 'floor-plans/main-laboratory.png', 'scan_source' => 'manual', 'status' => 'Published', 'created_by' => User::query()->value('id')]);
        $zones = collect([
            ['name' => 'Chemical Workbench', 'risk' => 'High', 'polygon' => [[.04, .08], [.49, .08], [.49, .72], [.04, .72]]],
            ['name' => 'Equipment Area', 'risk' => 'Medium', 'polygon' => [[.51, .08], [.96, .08], [.96, .72], [.51, .72]]],
            ['name' => 'Safety / Exit Area', 'risk' => 'Low', 'polygon' => [[.04, .74], [.96, .74], [.96, .96], [.04, .96]]],
        ])->mapWithKeys(fn ($item) => [$item['name'] => $plan->zones()->updateOrCreate(['name' => $item['name']], ['baseline_risk_level' => $item['risk'], 'polygon' => $item['polygon']])]);
        $node = SensorNode::query()->updateOrCreate(['node_code' => 'NODE-001'], ['area_id' => $area->id, 'floor_plan_zone_id' => $zones['Chemical Workbench']->id, 'map_x' => .28, 'map_y' => .35, 'location' => $area->name, 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        foreach ([
            ['name' => 'Acetone Stock', 'legacy' => 'Chemical', 'type' => 'Flammable Chemical', 'zone' => 'Chemical Workbench', 'x' => .20, 'y' => .30, 'value' => 120],
            ['name' => 'Centrifuge 5810', 'legacy' => 'Lab Equipment', 'type' => 'Laboratory Equipment', 'zone' => 'Equipment Area', 'x' => .72, 'y' => .48, 'value' => 8500],
            ['name' => 'Fire Extinguisher', 'legacy' => 'Safety Equipment', 'type' => 'Fire Safety Equipment', 'zone' => 'Safety / Exit Area', 'x' => .50, 'y' => .84, 'value' => 350],
        ] as $item) {
            Asset::withTrashed()->updateOrCreate(['asset_name' => $item['name']], ['deleted_at' => null, 'node_id' => $node->id, 'area_id' => $area->id, 'asset_type_id' => $types[$item['type']]->id, 'floor_plan_zone_id' => $zones[$item['zone']]->id, 'map_x' => $item['x'], 'map_y' => $item['y'], 'asset_type' => $item['legacy'], 'location' => $area->name, 'estimated_value' => $item['value'], 'asset_status' => 'Active']);
        }
    }
}
