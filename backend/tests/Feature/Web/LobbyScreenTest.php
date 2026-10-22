<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\LobbyController;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Models\MusterPoint;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\RollCallService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

class LobbyScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_lobby_screen_needs_its_signed_link_and_shows_all_clear(): void
    {
        [$building] = $this->building();
        $link = URL::signedRoute('lobby.show', $building, absolute: false);

        $this->get(route('lobby.show', $building))->assertForbidden();
        $this->get($link)->assertOk()
            ->assertSee('Science Block')
            ->assertSee('All clear')
            ->assertSee('Chemistry Lab')
            ->assertSee('Physics Lab')
            ->assertSee('No sensor')
            ->assertSee('If there is a fire: leave by the nearest emergency exit')
            ->assertSee('Emergency Exit A')
            ->assertSee('<script>', false);
        // The page refreshes itself with just its contents.
        $this->get($link, ['X-Lobby-Refresh' => '1'])->assertOk()->assertSee('All clear')->assertDontSee('<html', false);

        $this->assertStringStartsWith('http', LobbyController::link($building));
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);
        Livewire::actingAs($admin)->test('admin.roll-call-board')->assertSee('Lobby screen')->assertSee(e(URL::signedRoute('lobby.show', $building, absolute: false)), false);
    }

    public function test_a_fire_shows_which_exit_to_use_where_to_gather_and_the_roll_call(): void
    {
        [$building, $chemistry, $node] = $this->building();
        $point = MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        $link = URL::signedRoute('lobby.show', $building, absolute: false);

        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Smoke Rising', 'severity_level' => 'Warning', 'alert_status' => 'New', 'triggered_at' => now()]);
        $this->get($link)->assertSee('Smoke Rising in Chemistry Lab')->assertSee('There is no need to leave')->assertDontSee('FIRE ALARM');

        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        app(RollCallService::class)->checkIn($point->activeRollCall, 'phone-1', 'Siti Aminah', 'Chemistry Lab', false, null);

        $this->get($link)->assertOk()
            ->assertSee('FIRE ALARM. LEAVE THE BUILDING NOW.')
            ->assertSee('立即离开大楼')
            ->assertSee('Flame Detected in <b>Chemistry Lab</b>', false)
            ->assertSeeInOrder(['Use', 'Emergency Exit B', 'Do not use Emergency Exit A (in Chemistry Lab)'])
            ->assertSee('Car park A')
            ->assertSee('999')
            ->assertSeeInOrder(['Roll call at Car park A', '1', 'safe'])
            ->assertSee('FIRE: Chemistry Lab')
            ->assertDontSee('PRACTICE DRILL');
    }

    public function test_a_drill_is_labelled_as_practice(): void
    {
        [$building, , $node] = $this->building();
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'Critical', 'alert_status' => 'Acknowledged', 'triggered_at' => now(), 'source' => 'simulation']);

        $this->get(URL::signedRoute('lobby.show', $building, absolute: false))->assertSee('PRACTICE DRILL')->assertSee('The fire assembly point')->assertSee('No roll call is running');
    }

    /** @return array{0: Building, 1: Area, 2: SensorNode} */
    private function building(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $chemistry = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'room_code' => 'R01', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $physics = Area::query()->create(['building_id' => $building->id, 'code' => 'PHY', 'room_code' => 'R02', 'name' => 'Physics Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $chemistry->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'last_heartbeat_at' => now()]);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground floor', 'floor_label' => 'Ground', 'location' => 'Science Block', 'image_path' => 'floor-plans/test.png', 'status' => 'Published']);
        foreach ([[$chemistry, [[0.05, 0.1], [0.48, 0.1], [0.48, 0.7], [0.05, 0.7]]], [$physics, [[0.52, 0.1], [0.95, 0.1], [0.95, 0.7], [0.52, 0.7]]]] as [$room, $polygon]) {
            FloorPlanZone::query()->create(['floor_plan_id' => $plan->id, 'area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'baseline_risk_level' => 'Medium', 'polygon' => $polygon]);
        }
        FloorPlanFeature::query()->create(['floor_plan_id' => $plan->id, 'area_id' => $chemistry->id, 'feature_type' => 'emergency_exit', 'label' => 'Emergency Exit A', 'map_x' => 0.1, 'map_y' => 0.7]);
        FloorPlanFeature::query()->create(['floor_plan_id' => $plan->id, 'area_id' => $physics->id, 'feature_type' => 'emergency_exit', 'label' => 'Emergency Exit B', 'map_x' => 0.9, 'map_y' => 0.7]);

        return [$building, $chemistry, $node];
    }
}
