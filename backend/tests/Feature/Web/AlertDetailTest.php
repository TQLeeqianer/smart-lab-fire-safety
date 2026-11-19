<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\FloorPlanZone;
use App\Models\NotificationLog;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class AlertDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_open_alert_shows_progress_escalation_readings_and_equipment_distance(): void
    {
        Carbon::setTestNow('2026-10-19 06:02:00');
        $admin = $this->administrator();
        [$building, $room, $node] = $this->mappedRoom();
        $asset = Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_name' => 'Acetone Cabinet', 'asset_type' => 'Chemical', 'location' => $room->name, 'estimated_value' => 1200, 'asset_status' => 'Active', 'map_x' => .2, 'map_y' => .4]);
        $alert = $this->alert($node, ['triggered_at' => now()->subMinutes(2)]);
        $alert->assetSnapshots()->create(['asset_id' => $asset->id, 'asset_name' => 'Acetone Cabinet', 'asset_type' => 'Chemical', 'location' => $room->name, 'estimated_value' => 1200, 'asset_status' => 'Active']);
        NotificationLog::query()->create(['alert_id' => $alert->id, 'user_id' => $admin->id, 'telegram_chat_id' => '1', 'message_status' => 'sent', 'sent_at' => now()->subMinute()]);

        Livewire::actingAs($admin)->test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertSeeInOrder(['Detected', 'Team notified', 'Someone responding', 'Resolved'])
            ->assertSee('Nobody has responded yet.')
            ->assertSee('the team is alerted again at')
            ->assertSee(now()->subMinutes(2)->addMinutes(5)->local()->format('H:i'))
            ->assertSee('(5 minutes after the alert)')
            ->assertSee('Alert sent to '.$admin->full_name.'.')
            ->assertSeeInOrder(['Temperature', '62.0', 'Over', '45.0'])
            ->assertSeeInOrder(['Acetone Cabinet', 'about 5.0 m', 'RM 1,200.00'])
            ->assertSee('Recorded when the alert started.')
            ->assertSee('class="alert-map"', false)
            ->assertSee(route('admin.buildings.rooms.twin-3d', [$building, $room]), false)
            ->assertSee(route('admin.areas.twin', $room).'?presentation=1', false)
            ->assertSeeInOrder(['High Temperature detected by NODE-1', 'Telegram alert sent to '.$admin->full_name]);
    }

    public function test_acknowledged_and_escalated_alerts_show_who_is_responding(): void
    {
        $admin = $this->administrator();
        [, , $node] = $this->mappedRoom();
        $alert = $this->alert($node, ['triggered_at' => now()->subMinutes(9), 'escalated_at' => now()->subMinutes(4), 'alert_status' => 'Acknowledged']);
        $alert->acknowledgements()->create(['user_id' => $admin->id, 'remarks' => 'Checking the fume hood', 'acknowledged_at' => now()->subMinutes(3)]);

        Livewire::actingAs($admin)->test('admin.alerts')
            ->call('selectAlert', $alert->id)
            ->assertSee('Escalated at')
            ->assertSee('because nobody responded within 5 minutes')
            ->assertSee($admin->full_name)
            ->assertSee('Checking the fume hood')
            ->assertSee($admin->full_name.' is responding')
            ->assertDontSee('Nobody has responded yet.');
    }

    public function test_alert_link_opens_that_alert(): void
    {
        $admin = $this->administrator();
        [, , $node] = $this->mappedRoom();
        $alert = $this->alert($node, ['triggered_at' => now()]);

        $this->actingAs($admin)->get(route('admin.alerts', ['alert' => $alert->id]))
            ->assertOk()
            ->assertSee('ID: AL-'.str_pad((string) $alert->id, 4, '0', STR_PAD_LEFT))
            ->assertDontSee('Select an alert to inspect its details.');
        $this->actingAs($admin)->get(route('admin.alerts', ['alert' => 999]))
            ->assertOk()
            ->assertSee('Select an alert to inspect its details.');
    }

    public function test_resolved_alert_leaves_the_open_list_but_stays_in_the_detail(): void
    {
        $admin = $this->administrator();
        [, , $node] = $this->mappedRoom();
        $open = $this->alert($node, ['triggered_at' => now()->subMinutes(30), 'alert_status' => 'Acknowledged']);
        $other = $this->alert($node, ['triggered_at' => now()->subMinutes(10), 'alert_type' => 'Smoke Detected']);
        $this->alert($node, ['triggered_at' => now()->subHour(), 'alert_type' => 'Old Flame', 'alert_status' => 'Resolved', 'resolved_at' => now()->subMinutes(50)]);

        $page = Livewire::actingAs($admin)->test('admin.alerts')
            ->assertSet('status', 'Open')
            ->assertSee('wire:key="alert-'.$open->id.'"', false)
            ->assertDontSee('Old Flame')
            ->call('selectAlert', $open->id)
            ->set('resolutionRemarks', 'Room checked, nothing burning.')
            ->call('resolve', $open->id, 'Resolved')
            ->assertDispatched('open-alerts-changed', url: route('admin.alerts'), count: 1)
            ->assertDontSee('wire:key="alert-'.$open->id.'"', false)
            ->assertSee('wire:key="alert-'.$other->id.'"', false)
            ->assertSee('Alert marked as Resolved.')
            ->assertSee('Resolved by Aina Responder');

        $page->set('status', 'All')->assertSee('Old Flame')->assertSee('wire:key="alert-'.$open->id.'"', false);
        $page->set('status', 'Open')->call('acknowledge', $other->id)->set('resolutionRemarks', 'Room checked, all clear.')->call('resolve', $other->id, 'Resolved')->assertSee('No open alerts. Everything is clear.');
    }

    /** @return array{0: Building, 1: Area, 2: SensorNode} */
    private function mappedRoom(): array
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-C01', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'C01']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground Floor', 'floor_label' => 'Ground', 'location' => $building->name, 'scan_source' => 'manual', 'status' => 'Published']);
        $zone = $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'floor_plan_zone_id' => $zone->id, 'map_x' => .2, 'map_y' => .2, 'node_code' => 'NODE-1', 'location' => $room->name, 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$building, $room, $node];
    }

    private function alert(SensorNode $node, array $attributes): AlertEvent
    {
        $reading = $node->readings()->create(['temperature' => 62, 'humidity' => 40, 'smoke_level' => 120, 'flame_detected' => false, 'recorded_at' => $attributes['triggered_at']]);

        return AlertEvent::query()->create([
            'node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New',
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400, 'flame_threshold' => true],
            ...$attributes,
        ]);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);
    }
}
