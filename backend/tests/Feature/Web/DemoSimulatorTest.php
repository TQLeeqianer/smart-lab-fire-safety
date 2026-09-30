<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\SensorNode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DemoSimulatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_scenario_links_to_the_target_area_presentation(): void
    {
        [$area, $node] = $this->publishedScenario(true);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->call('run', 'flame')
            ->assertSee('Open Presentation Mode')
            ->assertSee(route('admin.areas.twin', $area).'?presentation=1', false);
    }

    public function test_unzoned_node_explains_why_presentation_focus_is_unavailable(): void
    {
        [, $node] = $this->publishedScenario(false);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->call('run', 'flame')
            ->assertSee('Assign this node to an area and zone for automatic incident focus.');
    }

    public function test_unpublished_area_does_not_offer_presentation_handoff(): void
    {
        [$area, $node] = $this->publishedScenario(true);
        $area->floorPlans()->update(['status' => 'Ready']);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->call('run', 'flame')
            ->assertDontSee('Open Presentation Mode')
            ->assertSee('Publish a floor plan to enable Presentation Mode.');
    }

    public function test_failed_optional_telegram_delivery_does_not_block_presentation_handoff(): void
    {
        [$area, $node] = $this->publishedScenario(true);

        Livewire::test('admin.demo-simulator')
            ->set('nodeId', $node->id)
            ->set('sendTelegram', true)
            ->call('run', 'flame')
            ->assertSee('Open Presentation Mode');

        $this->assertDatabaseHas('notification_logs', [
            'alert_id' => 1,
            'message_status' => 'failed',
        ]);
        $component = Livewire::test('admin.demo-simulator')->set('nodeId', $node->id);
        $this->assertSame(
            route('admin.areas.twin', $area).'?presentation=1',
            $component->instance()->presentationUrl(),
        );
    }

    private function publishedScenario(bool $zoned): array
    {
        $area = Area::query()->create([
            'code' => 'LAB-01',
            'name' => 'Main Laboratory',
            'area_type' => 'Laboratory',
        ]);
        $plan = $area->floorPlans()->create([
            'name' => 'Main Plan',
            'location' => $area->name,
            'scan_source' => 'manual',
            'status' => 'Published',
        ]);
        $zone = $plan->zones()->create([
            'name' => 'Chemical Workbench',
            'polygon' => [[.1, .1], [.4, .1], [.3, .4]],
        ]);
        $node = SensorNode::query()->create([
            'area_id' => $area->id,
            'floor_plan_zone_id' => $zoned ? $zone->id : null,
            'node_code' => 'NODE-DEMO',
            'location' => $area->name,
            'smoke_threshold' => 400,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Active',
        ]);

        return [$area, $node];
    }
}
