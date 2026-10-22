<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    public function test_one_box_finds_rooms_sensors_equipment_alerts_people_pages_and_help(): void
    {
        [$room, $node, $alert] = $this->lab();
        $admin = User::factory()->create(['full_name' => 'Siti Aminah', 'email' => 'siti@lab.test', 'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $rooms = $this->found($admin, 'chem lab');
        $this->assertSame([['Chemistry Lab', 'R01 · Science Block · Laboratory', route('admin.buildings.rooms.twin-3d', [$room->building_id, $room])]], $this->rows($rooms, 'Rooms'));

        $this->assertSame('NODE-CHEM', $this->rows($this->found($admin, 'node-chem'), 'Sensors')[0][0]);
        $this->assertSame(route('admin.assets', ['search' => 'Acetone Stock']), $this->rows($this->found($admin, 'acetone'), 'Equipment')[0][2]);
        $this->assertSame(['Flame Detected · Chemistry Lab', '#'.$alert->id.' · Critical · New · 10 minutes ago', route('admin.alerts', ['alert' => $alert->id])], $this->rows($this->found($admin, '#'.$alert->id), 'Alerts')[0]);
        $this->assertSame('Siti Aminah', $this->rows($this->found($admin, 'siti'), 'People')[0][0]);
        $this->assertSame(route('admin.roll-call'), $this->rows($this->found($admin, 'roll'), 'Pages')[0][2]);
        $this->assertSame(route('admin.help').'#alerts', $this->rows($this->found($admin, 'handle an alert'), 'Help')[0][2]);
        // Every word must match: a room name and a word that is nowhere finds nothing.
        $this->assertSame([], $this->found($admin, 'chemistry zebra'));
        $this->assertSame([], $this->found($admin, '   '));
    }

    public function test_results_follow_what_the_user_may_open(): void
    {
        $this->lab();
        $role = Role::query()->create(['role_name' => 'Duty Staff']);
        $role->permissions()->attach(collect(['admin.access', 'alert.view'])->map(fn (string $name) => Permission::query()->firstOrCreate(['name' => $name])->id));
        $duty = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);

        $this->assertSame(['Alerts'], array_column($this->found($duty, 'flame'), 'label'));
        $this->assertSame([], $this->found($duty, 'acetone'));
        // Alerts in the room, but not the room itself: duty staff cannot open room pages.
        $this->assertSame(['Alerts'], array_column($this->found($duty, 'chemistry lab'), 'label'));
        $this->assertNotContains('People', array_column($this->found($duty, 'admin'), 'label'));

        $this->app['auth']->forgetGuards();
        $this->getJson(route('admin.search', ['q' => 'lab']))->assertUnauthorized();
    }

    public function test_search_links_open_the_page_already_filtered_and_the_top_bar_has_the_button(): void
    {
        $this->lab();
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::withQueryParams(['search' => 'Acetone'])->actingAs($admin)->test('admin.assets')->assertSet('search', 'Acetone')->assertSee('Acetone Stock')->assertDontSee('Bunsen Burner');
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee('data-search-open', false)->assertSee('Ctrl K');
    }

    private function found(User $user, string $query): array
    {
        return $this->actingAs($user)->getJson(route('admin.search', ['q' => $query]))->assertOk()->json('groups');
    }

    /** @return list<array{0: string, 1: string, 2: string}> */
    private function rows(array $groups, string $label): array
    {
        $group = collect($groups)->firstWhere('label', $label);
        $this->assertNotNull($group, "No {$label} group in ".json_encode(array_column($groups, 'label')));

        return array_map(fn (array $item) => [$item['label'], $item['sub'], $item['url']], $group['items']);
    }

    /** @return array{0: Area, 1: SensorNode, 2: AlertEvent} */
    private function lab(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'room_code' => 'R01', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        Area::query()->create(['building_id' => $building->id, 'code' => 'PHY', 'room_code' => 'R02', 'name' => 'Physics Lab', 'area_type' => 'Laboratory']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground floor', 'floor_label' => 'Ground', 'location' => 'Science Block', 'status' => 'Published']);
        FloorPlanZone::query()->create(['floor_plan_id' => $plan->id, 'area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'baseline_risk_level' => 'Medium', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.6], [0.1, 0.6]]]);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $type = AssetType::query()->create(['name' => 'Lab Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        foreach (['Acetone Stock', 'Bunsen Burner'] as $name) {
            Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => $name, 'asset_type' => $type->name, 'location' => 'Bench', 'asset_status' => 'Active']);
        }
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()->subMinutes(10)]);

        return [$room, $node, $alert];
    }
}
