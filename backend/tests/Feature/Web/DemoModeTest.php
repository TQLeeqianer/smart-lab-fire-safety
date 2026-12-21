<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\MusterPoint;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DemoModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_demo_plays_a_whole_fire_as_practice_and_can_be_removed(): void
    {
        [$node, $admin] = $this->lab();
        MusterPoint::query()->create(['building_id' => $node->area->building_id, 'name' => 'Car park A']);

        $page = Livewire::actingAs($admin)->test('admin.demo-mode')
            ->assertSee('Start demo')
            ->call('start')
            ->assertSee('Step 1 of 6')
            ->assertSee('What to say:')
            ->assertSee('All clear');

        $page->call('next')->assertDispatched('alerts-announce')->assertSee('Early warning');
        $warning = AlertEvent::query()->sole();
        $this->assertSame(['Rapid Temperature Rise', 'simulation'], [$warning->alert_type, $warning->source]);
        $this->assertGreaterThan(0, $warning->threshold_snapshot['rate_of_rise']['temperature_rise_per_minute']);

        $this->travel(9)->seconds();
        $page->call('next')->assertSee('Fire');
        $fire = AlertEvent::query()->where('alert_type', 'Flame Detected')->sole();
        $this->assertSame('Escalated', $warning->fresh()->resolution_type);
        $this->assertSame(9, $fire->threshold_snapshot['pre_alarm']['lead_seconds']);
        $call = RollCall::query()->sole();
        $this->assertTrue((bool) $call->practice);

        $page->call('next')->call('next')->call('next')
            ->assertSee('Demo finished')
            ->assertSee('The early warning came 9 s before the flame.')
            ->assertSee('Aina Responder answered after');
        $fire->refresh();
        $this->assertSame(['Resolved', 'Resolved'], [$fire->alert_status, $fire->resolution_type]);
        $this->assertSame(3, $call->checkIns()->where('needs_help', false)->count());
        $this->assertSame(1, $call->checkIns()->where('needs_help', true)->count());
        $this->assertNotNull($call->fresh()->ended_at);
        $this->assertSame(4, SensorReading::query()->where('source', 'simulation')->count());
        // Practice never counts as a live alert.
        $this->assertSame(0, AlertEvent::query()->fromDevices()->count());

        $page->call('removeAndRestart')->assertSee('The practice records from that run were removed.')->assertSee('Start demo');
        $this->assertSame(0, AlertEvent::query()->count());
        $this->assertSame(0, RollCall::query()->count());
        $this->assertSame(0, SensorReading::query()->count());
    }

    public function test_the_demo_moves_on_by_itself_and_waits_while_paused(): void
    {
        [, $admin] = $this->lab();

        $page = Livewire::actingAs($admin)->test('admin.demo-mode')->set('pace', 8)->call('start')->assertSee('Next step in 8 s');
        $page->call('tick');
        $this->assertSame(1, $page->get('done'));
        $this->travel(8)->seconds();
        $page->call('tick');
        $this->assertSame(2, $page->get('done'));

        $page->call('pause')->assertSee('Paused.');
        $this->travel(30)->seconds();
        $page->call('tick');
        $this->assertSame(2, $page->get('done'));

        $page->set('pace', 0)->call('resume')->assertSee('Click Next step when you are ready.');
        $this->travel(30)->seconds();
        $page->call('tick');
        $this->assertSame(2, $page->get('done'));
        // No assembly point in this building: the fire makes one, so the roll call still runs.
        $page->call('next')->call('next')->call('next')->assertDontSee('This building has no assembly point yet');
        $this->assertSame(1, RollCall::query()->count());
        $this->assertSame('Fire assembly point', MusterPoint::query()->sole()->name);
    }

    public function test_the_demo_will_not_start_during_a_real_fire_and_needs_sensor_rights(): void
    {
        [$node, $admin] = $this->lab();
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::actingAs($admin)->test('admin.demo-mode')
            ->assertSee('There is a real fire alert open.')
            ->call('start');
        $this->assertSame(1, AlertEvent::query()->count());

        $viewer = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'Viewer'])->id, 'user_status' => 'Active']);
        $this->actingAs($viewer)->get(route('admin.demo'))->assertForbidden();
    }

    /** @return array{0: SensorNode, 1: User} */
    private function lab(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        // The old free-text building column must not hide the building the room belongs to.
        $room = Area::query()->create(['building_id' => $building->id, 'building' => 'Science', 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'use_global_thresholds' => false]);
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);

        return [$node, $admin];
    }
}
