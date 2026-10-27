<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\RoomRisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoomRiskTest extends TestCase
{
    use RefreshDatabase;

    public function test_rooms_are_ranked_with_reasons_and_what_would_lower_the_score(): void
    {
        $chemical = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $safety = AssetType::query()->create(['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low']);
        $lab = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $office = Area::query()->create(['code' => 'OFF', 'name' => 'Office', 'area_type' => 'Office']);
        $node = SensorNode::query()->create(['area_id' => $lab->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'last_heartbeat_at' => now(), 'last_seen_at' => now()]);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $lab->id, 'asset_type_id' => $chemical->id, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Flammable Chemical', 'location' => 'Bench', 'asset_status' => 'Active', 'estimated_value' => 60000]);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $office->id, 'asset_type_id' => $safety->id, 'asset_name' => 'CO2 Extinguisher', 'asset_type' => 'Fire Safety Equipment', 'location' => 'Door', 'asset_status' => 'Active']);
        foreach (['Flame Detected', 'High Temperature'] as $type) {
            AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => $type, 'severity_level' => 'High', 'alert_status' => 'Resolved', 'resolution_type' => 'False Alarm', 'triggered_at' => now()->subDays(3)]);
        }
        // Practice alerts and alerts older than 90 days do not count.
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'Resolved', 'source' => 'simulation', 'triggered_at' => now()->subDay()]);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'Resolved', 'resolution_type' => 'Resolved', 'triggered_at' => now()->subDays(120)]);

        $rooms = app(RoomRisk::class)->rooms();
        $chemistry = $rooms->firstWhere('room.id', $lab->id);
        $parts = collect($chemistry['parts'])->keyBy('key');
        $this->assertSame(20, $parts['contents']['points']);
        $this->assertSame(0, $parts['alerts']['points'], 'False alarms are not counted as fires.');
        $this->assertSame(5, $parts['falseAlarms']['points']);
        $this->assertSame(10, $parts['equipment']['points']);
        $this->assertSame(7, $parts['value']['points']);
        $this->assertSame(array_sum(array_column($chemistry['parts'], 'points')), $chemistry['score']);
        $this->assertSame(100, array_sum(RoomRisk::PARTS));

        // An office with only an extinguisher still has nothing recorded that would burn, and no sensor.
        $officeParts = collect($rooms->firstWhere('room.id', $office->id)['parts'])->keyBy('key');
        $this->assertSame(10, $officeParts['contents']['points']);
        $this->assertSame(20, $officeParts['sensors']['points']);
        $this->assertSame([6, 'CO2 Extinguisher needs a check or service.'], [$officeParts['equipment']['points'], $officeParts['equipment']['reason']], 'An extinguisher never checked still counts.');

        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        Livewire::actingAs($admin)->test('admin.room-risk-ranking')
            ->assertSeeInOrder(['Do these first', 'Office:', 'Put a sensor in the room in All sensors.'])
            ->assertSee('2 of 2 closed alerts were false alarms.')
            ->assertSee('Flammable chemicals: Acetone Stock.');
    }

    public function test_rooms_can_be_filtered_by_name_building_and_risk(): void
    {
        $science = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $arts = Building::query()->create(['code' => 'BLD-ART', 'name' => 'Arts Block']);
        $lab = Area::query()->create(['building_id' => $science->id, 'code' => 'BLD-SCI-R01', 'room_code' => 'R01', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $studio = Area::query()->create(['building_id' => $arts->id, 'code' => 'BLD-ART-R01', 'room_code' => 'R01', 'name' => 'Pottery Studio', 'area_type' => 'Workshop']);
        $level = app(RoomRisk::class)->rooms()->first()['level'];
        $other = collect(['high', 'medium', 'low'])->first(fn (string $key) => $key !== $level);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $lab = 'wire:key="risk-'.$lab->id.'"';
        $studio = 'wire:key="risk-'.$studio->id.'"';

        // The filters narrow the All rooms list; the counts and Do these first still cover every room.
        Livewire::actingAs($admin)->test('admin.room-risk-ranking')
            ->assertSeeHtml([$lab, $studio])
            ->set('search', 'potter')
            ->assertSee('1 of 2 rooms')->assertSeeHtml($studio)->assertDontSeeHtml($lab)
            ->call('clearFilters')
            ->set('building', (string) $science->id)
            ->assertSeeHtml($lab)->assertDontSeeHtml($studio)
            ->set('building', '')
            ->call('showLevel', $other)
            ->assertSee('No rooms match.')
            ->call('showLevel', $other)
            ->assertSet('level', '')
            ->assertSeeHtml([$lab, $studio]);
    }
}
