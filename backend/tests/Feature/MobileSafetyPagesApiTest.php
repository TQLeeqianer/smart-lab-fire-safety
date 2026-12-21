<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FireEquipmentCheck;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\RollCallCheckIn;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The web pages the phone now has too: roll call, fire safety checks, room risk and a sensor's reading history. */
class MobileSafetyPagesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_duty_staff_start_follow_and_end_a_roll_call_from_the_phone(): void
    {
        [$building] = $this->lab();
        $point = MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        Sanctum::actingAs($this->user(['alert.view', 'alert.acknowledge'], 'Hafiz Rahman'));

        $this->getJson('/api/roll-calls')->assertOk()
            ->assertJsonPath('can_run', true)
            ->assertJsonPath('buildings.0.name', 'Science Block')
            ->assertJsonPath('buildings.0.point.name', 'Car park A')
            ->assertJsonPath('buildings.0.running', null);

        $response = $this->postJson("/api/muster-points/{$point->id}/roll-calls")->assertOk()
            ->assertJsonPath('buildings.0.running.started_by', 'Hafiz Rahman');
        $call = RollCall::query()->sole();
        RollCallCheckIn::query()->create(['roll_call_id' => $call->id, 'device' => 'phone-1', 'name' => 'Nur Aisyah', 'room' => 'Chemistry Lab', 'needs_help' => false, 'checked_in_at' => now()]);
        RollCallCheckIn::query()->create(['roll_call_id' => $call->id, 'device' => 'phone-2', 'name' => 'Lim Wei', 'needs_help' => true, 'checked_in_at' => now()]);
        $this->assertNotNull($response->json('buildings.0.running.id'));

        $this->getJson('/api/roll-calls')->assertOk()
            ->assertJsonPath('buildings.0.running.safe.0.name', 'Nur Aisyah')
            ->assertJsonPath('buildings.0.running.safe.0.room', 'Chemistry Lab')
            ->assertJsonPath('buildings.0.running.help.0.name', 'Lim Wei');

        $this->postJson("/api/roll-calls/{$call->id}/end")->assertOk()
            ->assertJsonPath('buildings.0.running', null)
            ->assertJsonPath('buildings.0.recent.0.safe', 1)
            ->assertJsonPath('buildings.0.recent.0.help', 1);
        $this->assertNotNull($call->fresh()->ended_at);
    }

    public function test_someone_who_only_views_alerts_sees_the_roll_call_but_cannot_start_one(): void
    {
        [$building] = $this->lab();
        $point = MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        Sanctum::actingAs($this->user(['alert.view']));

        $this->getJson('/api/roll-calls')->assertOk()->assertJsonPath('can_run', false);
        $this->postJson("/api/muster-points/{$point->id}/roll-calls")->assertForbidden();
        $this->assertSame(0, RollCall::query()->count());
    }

    public function test_fire_safety_checks_are_listed_and_recorded_from_the_phone(): void
    {
        [, $room] = $this->lab();
        $extinguisher = $this->equipment($room, 'CO2 Extinguisher');
        Sanctum::actingAs($this->user(['asset.manage'], 'Aina Responder'));

        $this->getJson('/api/fire-safety')->assertOk()
            ->assertJsonPath('label', 'Needs work')
            ->assertJsonPath('equipment.0.name', 'CO2 Extinguisher')
            ->assertJsonPath('equipment.0.monthly', 'never')
            ->assertJsonPath('equipment.0.items.0.label', 'Pressure gauge needle is in the green')
            ->assertJsonFragment(['CO2 Extinguisher (Chemistry Lab): never checked']);

        // An extinguisher needs the next service date from its tag.
        $this->postJson("/api/fire-safety/{$extinguisher->id}/checks", ['answers' => ['pressure' => false]])
            ->assertUnprocessable()->assertJsonValidationErrors('service_due_on');

        $this->postJson("/api/fire-safety/{$extinguisher->id}/checks", [
            'answers' => ['pressure' => false, 'seal' => true, 'body' => true, 'access' => true, 'tag' => true],
            'service_due_on' => now()->addMonths(8)->toDateString(),
            'notes' => 'Needle in the red, sent for refill',
        ])->assertOk()
            ->assertJsonPath('message', 'CO2 Extinguisher checked: 1 problem recorded. Get it fixed or replaced.')
            ->assertJsonPath('equipment.0.monthly', 'problem')
            ->assertJsonPath('equipment.0.problems.0', 'Pressure gauge needle is in the green')
            ->assertJsonPath('equipment.0.checked_by', 'Aina Responder');
        $this->assertSame(['pressure'], FireEquipmentCheck::query()->sole()->failed_items);
    }

    public function test_only_fire_safety_equipment_can_be_checked(): void
    {
        [, $room] = $this->lab();
        $type = AssetType::query()->create(['name' => 'Fume Hood', 'category' => 'Laboratory Equipment', 'default_risk_level' => 'Low']);
        $hood = Asset::query()->create(['node_id' => $room->sensorNodes()->value('id'), 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'Fume Hood 1', 'asset_type' => $type->name, 'location' => 'Wall', 'asset_status' => 'Active']);
        Sanctum::actingAs($this->user(['asset.manage']));

        $this->postJson("/api/fire-safety/{$hood->id}/checks", ['answers' => []])->assertNotFound();
        Sanctum::actingAs($this->user(['alert.view']));
        $this->getJson('/api/fire-safety')->assertForbidden();
    }

    public function test_room_risk_lists_rooms_with_their_reasons(): void
    {
        [, , $node] = $this->lab();
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'triggered_at' => now()->subDays(3)]);
        Sanctum::actingAs($this->user(['asset.manage']));

        $response = $this->getJson('/api/room-risk')->assertOk()
            ->assertJsonPath('rooms.0.name', 'Chemistry Lab')
            ->assertJsonPath('rooms.0.building', 'Science Block')
            ->assertJsonPath('rooms.0.parts.1.label', 'Recent alerts');
        $this->assertContains($response->json('rooms.0.level'), ['low', 'medium', 'high']);
        $this->assertGreaterThan(0, $response->json('rooms.0.parts.1.points'));
        $this->assertIsArray($response->json('first_fixes'));
    }

    public function test_a_sensors_history_comes_with_its_alarm_levels_and_alerts(): void
    {
        [, , $node] = $this->lab();
        foreach ([[30, 40, 120], [10, 44, 380], [2, 52, 610]] as [$minutesAgo, $temperature, $smoke]) {
            SensorReading::query()->create(['node_id' => $node->id, 'temperature' => $temperature, 'humidity' => 50, 'smoke_level' => $smoke, 'flame_detected' => false, 'recorded_at' => now()->subMinutes($minutesAgo)]);
        }
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()->subMinutes(2)]);
        Sanctum::actingAs($this->user(['dashboard.view']));

        $this->getJson("/api/sensor-nodes/{$node->id}/history")->assertOk()
            ->assertJsonPath('range', '1h')
            ->assertJsonPath('node.room', 'Chemistry Lab')
            ->assertJsonPath('reading_count', 3)
            ->assertJsonPath('peak_temperature', 52)
            ->assertJsonPath('peak_smoke', 610)
            ->assertJsonPath('smoke_limit', 400)
            ->assertJsonPath('latest.smoke', 610)
            ->assertJsonPath('latest.humidity', 50)
            ->assertJsonPath('latest.flame', false)
            ->assertJsonCount(3, 'points')
            ->assertJsonPath('alerts.0.type', 'High Smoke Level')
            ->assertJsonPath('alerts.0.early_warning', false);

        $this->getJson("/api/sensor-nodes/{$node->id}/history?range=7d")->assertOk()->assertJsonPath('range', '7d')->assertJsonCount(6, 'ranges');
    }

    private function lab(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'building_id' => $building->id]);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'health_status' => 'Online']);

        return [$building, $room, $node];
    }

    private function equipment(Area $room, string $name): Asset
    {
        $type = AssetType::query()->firstOrCreate(['name' => 'Fire Safety Equipment'], ['category' => 'Safety Equipment', 'default_risk_level' => 'Low']);

        return Asset::query()->create(['node_id' => $room->sensorNodes()->value('id'), 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => $name, 'asset_type' => $type->name, 'location' => 'Door', 'asset_status' => 'Active']);
    }

    /** @param list<string> $permissions */
    private function user(array $permissions, string $name = 'Viewer'): User
    {
        $role = Role::query()->create(['role_name' => 'Role '.uniqid()]);
        $role->permissions()->attach(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => $name]);
    }
}
