<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\ChemicalStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ChemicalStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_items_are_sorted_into_storage_groups_by_their_names(): void
    {
        $groups = fn (string $name, string $category) => ChemicalStorage::groupsFor(new Asset(['asset_name' => $name, 'asset_type' => $category]));

        $this->assertSame(['flammable'], $groups('Acetone Stock', 'Chemical'));
        $this->assertSame(['oxidizer'], $groups('Hydrogen Peroxide 30%', 'Chemical'));
        $this->assertSame(['oxidizer', 'acid'], $groups('Nitric Acid 65%', 'Chemical'));
        $this->assertSame(['base'], $groups('Sodium Hydroxide pellets', 'Chemical'));
        $this->assertSame(['oxidizer', 'bleach'], $groups('Bleach (sodium hypochlorite)', 'Chemical'));
        $this->assertSame([], $groups('Amino acid kit', 'Chemical'));
        // Outside the chemical store only gas cylinders count: a lead acid battery is not a stored acid.
        $this->assertSame([], $groups('Lead acid battery', 'Electrical / IT'));
        $this->assertSame(['fuelGas'], $groups('LPG cylinder', 'General'));
        $this->assertSame(['oxidizer'], $groups('Oxygen cylinder', 'General'));
        $this->assertSame([], $groups('CO2 Extinguisher', 'Safety Equipment'));
    }

    public function test_rooms_list_each_pair_that_must_be_kept_apart_with_the_most_dangerous_reason(): void
    {
        [$lab, $chemical] = $this->lab();
        $office = Area::query()->create(['building_id' => $lab->building_id, 'code' => 'OFF', 'name' => 'Office', 'area_type' => 'Office']);
        foreach (['Acetone', 'Hydrogen Peroxide 30%', 'Hydrochloric Acid 37%', 'Bleach', 'Sodium Hydroxide'] as $name) {
            $this->item($lab, $chemical, $name);
        }
        $this->item($office, $chemical, 'Ethanol 70%');

        $rooms = app(ChemicalStorage::class)->rooms();
        $this->assertSame(['Chemistry Lab'], $rooms->pluck('room.name')->all());
        $pairs = collect($rooms->first()['clashes'])->map(fn (array $clash) => $clash['a']->asset_name.' + '.$clash['b']->asset_name)->all();
        $this->assertEqualsCanonicalizing([
            'Acetone + Hydrogen Peroxide 30%',
            'Acetone + Bleach',
            'Bleach + Hydrochloric Acid 37%',
            'Hydrochloric Acid 37% + Sodium Hydroxide',
        ], $pairs);
        $chlorine = collect($rooms->first()['clashes'])->firstWhere('a.asset_name', 'Bleach');
        $this->assertStringContainsString('chlorine gas', $chlorine['why']);
    }

    public function test_adding_a_chemical_next_to_one_it_reacts_with_warns_and_the_pages_list_it(): void
    {
        [$lab, $chemical, $node] = $this->lab();
        $this->item($lab, $chemical, 'Acetone Stock');
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test('admin.assets')
            ->assertDontSee('stored together that should be kept apart')
            ->set('buildingId', $lab->building_id)->set('areaId', $lab->id)->set('assetCategory', 'Chemical')->set('assetTypeId', $chemical->id)
            ->set('nodeId', $node->id)->set('assetName', 'Potassium Permanganate')->set('estimatedValue', 40)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Saved. Acetone Stock and Potassium Permanganate are both in Chemistry Lab.')
            ->assertSee('1 pair of chemicals stored together that should be kept apart');

        $plan = FloorPlan::query()->create(['building_id' => $lab->building_id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => 'Science Block', 'scan_source' => 'manual', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $lab->id, 'name' => $lab->name, 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.9, 0.1], [0.9, 0.9], [0.1, 0.9]]]);
        $this->actingAs($admin)->get(route('admin.buildings.rooms.twin-3d', [$lab->building_id, $lab]))->assertOk()->assertSee('Chemicals to keep apart')->assertSee('Keep oxidizers in their own cabinet');
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('1 room keeps chemicals together that should be apart');
    }

    /** @return array{0: Area, 1: AssetType, 2: SensorNode} */
    private function lab(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $chemical = AssetType::query()->create(['name' => 'Lab Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);

        return [$room, $chemical, $node];
    }

    private function item(Area $room, AssetType $type, string $name): Asset
    {
        $node = SensorNode::query()->where('area_id', $room->id)->first();

        return Asset::query()->create(['node_id' => $node?->id ?? SensorNode::query()->value('id'), 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => $name, 'asset_type' => $type->name, 'location' => $room->name, 'asset_status' => 'Active']);
    }
}
