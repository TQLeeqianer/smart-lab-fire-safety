<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\FirefightingAdvice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FirefightingAdviceTest extends TestCase
{
    use RefreshDatabase;

    public function test_advice_follows_the_most_dangerous_kind_of_item_in_the_room(): void
    {
        $advice = app(FirefightingAdvice::class);
        $item = fn (string $name, ?string $category, ?float $metres = null, ?string $type = null) => ['name' => $name, 'type' => $type ?? $name, 'category' => $category, 'metres' => $metres];

        $paper = $advice->for([$item('Waste Bin A', 'General')]);
        $this->assertTrue($paper['water']);
        $this->assertSame([], $paper['avoid']);
        $this->assertSame('Water is safe for what is here', $paper['headline']);

        $lab = $advice->for([
            $item('Waste Bin A', 'General'),
            $item('Server Rack', 'Electrical / IT'),
            $item('Acetone Stock', 'Chemical', 1.5),
            $item('Fire Extinguisher', 'Safety Equipment', 4.2),
            $item('Fire Blanket', 'Safety Equipment', 2.0),
        ]);
        $this->assertFalse($lab['water']);
        $this->assertSame('Do not use water', $lab['headline']);
        $this->assertSame('CO2 or dry powder (ABC)', $lab['extinguisher']);
        $this->assertSame(['Water', 'Foam'], array_column($lab['avoid'], 'what'));
        $this->assertSame('it spreads burning liquid (Acetone Stock), and it can give an electric shock (Server Rack)', $lab['avoid'][0]['why']);
        $this->assertSame(['Water, foam or CO2'], array_column($advice->for([$item('Sodium metal jar', 'Chemical'), $item('Server Rack', 'Electrical / IT')])['avoid'], 'what'));
        $this->assertSame(['chemical', 'electrical', 'ordinary'], array_column($lab['hazards'], 'key'));
        $this->assertSame(['Acetone Stock (1.5 m from the sensor)'], $lab['hazards'][0]['items']);
        $this->assertSame(['Fire Blanket', 'Fire Extinguisher'], array_column($lab['equipment'], 'name'));

        $this->assertSame('Shut off the gas first', $advice->for([$item('LPG cylinder', 'General')])['headline']);
        // Hydrogen peroxide is a liquid oxidizer, not a gas cylinder.
        $this->assertSame('Acids, bases or oxidizers', $advice->for([$item('Hydrogen Peroxide 30%', 'Chemical')])['hazards'][0]['label']);
        $this->assertSame('Class D powder', $advice->for([$item('Sodium metal jar', 'Chemical')])['extinguisher']);
        $this->assertSame('chemical', $advice->for([$item('Sodium hydroxide pellets', 'Chemical')])['hazards'][0]['key']);
        // Acids and oxidizers are not called flammable.
        $this->assertSame('Acids, bases or oxidizers', $advice->for([$item('Hydrochloric acid', 'Chemical')])['hazards'][0]['label']);
        $this->assertSame('Flammable and other chemicals', $advice->for([$item('Acetone', 'Chemical'), $item('Bleach', 'Chemical')])['hazards'][0]['label']);
        $this->assertSame('Check what is burning first', $advice->for([$item('Fire Extinguisher', 'Safety Equipment')])['headline']);
    }

    public function test_the_alert_and_room_pages_show_how_to_fight_a_fire_there(): void
    {
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        $room = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $chemical = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $safety = AssetType::query()->create(['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $chemical->id, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Flammable Chemical', 'location' => 'Bench', 'asset_status' => 'Active']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $safety->id, 'asset_name' => 'CO2 Extinguisher', 'asset_type' => 'Fire Safety Equipment', 'location' => 'Door', 'asset_status' => 'Active']);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::actingAs($admin)->test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertSeeInOrder(['Do not use water', 'CO2 or dry powder (ABC)', 'Flammable chemicals', 'Acetone Stock', 'Nearest:', 'CO2 Extinguisher', 'call 999', "I'm responding"], false);

        $alert->update(['alert_status' => 'Resolved', 'resolved_at' => now(), 'resolution_type' => 'Resolved']);
        Livewire::actingAs($admin)->test('admin.alerts')->set('status', 'All')->call('selectAlert', $alert->id)->assertDontSee('Do not use water');
    }
}
