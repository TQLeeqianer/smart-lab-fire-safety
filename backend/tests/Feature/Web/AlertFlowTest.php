<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AlertFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_alert_pops_up_and_tells_open_pages_to_refresh(): void
    {
        $node = $this->node();
        $this->alert($node, ['alert_type' => 'High Temperature', 'severity_level' => 'High']);
        $watch = Livewire::actingAs($this->administrator())->test('admin.alert-watch');

        $watch->call('check')->assertNotDispatched('alerts-updated')->assertDontSee('New alert');

        $flame = $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical']);
        $watch->call('check')
            ->assertDispatched('alerts-updated')
            ->assertDispatched('open-alerts-changed', count: 2)
            ->assertSee('New alert: Flame Detected')
            ->assertSee('Chemical Room')
            ->assertSee(route('admin.alerts', ['alert' => $flame->id]), false);

        $watch->call('dismiss', $flame->id)->assertDontSee('New alert: Flame Detected');
    }

    public function test_new_alerts_are_handed_to_the_browser_to_read_out(): void
    {
        $node = $this->node();
        $admin = $this->administrator();
        $watch = Livewire::actingAs($admin)->test('admin.alert-watch');
        $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical']);

        $watch->call('check')->assertDispatched('alerts-announce', alerts: [['type' => 'Flame Detected', 'room' => 'Chemical Room']]);

        // A change to an alert already announced redraws pages but is not read out again.
        $this->travel(2)->seconds();
        AlertEvent::query()->first()->update(['alert_status' => 'Acknowledged']);
        $watch->call('check')->assertDispatched('alerts-updated')->assertNotDispatched('alerts-announce');

        $this->actingAs($admin)->get(route('admin.places'))->assertOk()->assertSee('data-voice-toggle', false);
    }

    public function test_closing_an_alert_elsewhere_refreshes_pages_and_drops_its_notice(): void
    {
        $node = $this->node();
        $watch = Livewire::actingAs($this->administrator())->test('admin.alert-watch');
        $alert = $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical']);
        $watch->call('check')->assertSee('New alert: Flame Detected');

        $alert->update(['alert_status' => 'Resolved', 'resolved_at' => now()]);

        $watch->call('check')
            ->assertDispatched('alerts-updated')
            ->assertDispatched('open-alerts-changed', count: 0)
            ->assertDontSee('New alert: Flame Detected');
    }

    public function test_alerts_and_home_pages_redraw_when_told(): void
    {
        $node = $this->node();
        $admin = $this->administrator();
        $alerts = Livewire::actingAs($admin)->test('admin.alerts')->assertSee('No open alerts');
        $home = Livewire::actingAs($admin)->test('admin.dashboard')->assertDontSee('Flame Detected');

        $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical']);

        $alerts->dispatch('alerts-updated')->assertSee('Flame Detected');
        $home->dispatch('alerts-updated')->assertSee('Flame Detected');
    }

    public function test_the_response_buttons_come_before_the_details(): void
    {
        $node = $this->node();
        $alert = $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical']);

        $page = Livewire::actingAs($this->administrator())->test('admin.alerts')->call('selectAlert', $alert->id)->assertDispatched('alert-selected');
        $html = $page->html();
        $this->assertLessThan(strpos($html, 'Who is responding'), strpos($html, "I'm responding"));

        $page->call('acknowledge', $alert->id);
        $html = $page->html();
        $this->assertLessThan(strpos($html, 'Who is responding'), strpos($html, 'wire:click="resolve('));
    }

    public function test_the_most_severe_open_alert_comes_first(): void
    {
        $node = $this->node();
        $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'triggered_at' => now()->subHours(2)]);
        $this->alert($node, ['alert_type' => 'High Temperature', 'severity_level' => 'High', 'triggered_at' => now()->subHour()]);
        $this->alert($node, ['alert_type' => 'Rapid Temperature Rise', 'severity_level' => 'Warning', 'triggered_at' => now()->subMinute()]);
        $this->alert($node, ['alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'Resolved', 'triggered_at' => now()]);
        $admin = $this->administrator();

        Livewire::actingAs($admin)->test('admin.alerts')
            ->assertSeeInOrder(['Flame Detected', 'High Temperature', 'Rapid Temperature Rise'])
            ->set('status', 'All')
            ->assertSeeInOrder(['Flame Detected', 'High Temperature', 'Rapid Temperature Rise', 'High Smoke Level']);
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertSeeInOrder(['Flame Detected in Chemical Room', 'Active Alerts', 'Flame Detected', 'High Temperature', 'Rapid Temperature Rise']);
    }

    public function test_acting_after_someone_else_explains_what_happened(): void
    {
        $node = $this->node();
        $alert = $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical']);
        $first = $this->administrator();
        $second = User::factory()->create(['role_id' => $first->role_id, 'user_status' => 'Active', 'full_name' => 'Ben Late']);
        $late = Livewire::actingAs($second)->test('admin.alerts')->call('selectAlert', $alert->id);

        Livewire::actingAs($first)->test('admin.alerts')->call('selectAlert', $alert->id)->call('acknowledge', $alert->id);

        $this->actingAs($second);
        $late->call('acknowledge', $alert->id)
            ->assertSee('Aina Responder already acknowledged this alert at')
            ->assertSee('wire:click="resolve(', false);
        $this->assertSame(1, $alert->acknowledgements()->count());

        Livewire::actingAs($first)->test('admin.alerts')->call('selectAlert', $alert->id)->set('resolutionRemarks', 'Steam from the kettle.')->call('resolve', $alert->id, 'False Alarm');
        $this->actingAs($second);
        $late->set('resolutionRemarks', 'Room checked.')->call('resolve', $alert->id, 'Resolved')
            ->assertSee('Aina Responder already closed this alert as a false alarm at')
            ->assertDontSee('Alert marked as Resolved.');
        $this->assertSame('False Alarm', $alert->fresh()->resolution_type);
    }

    public function test_demo_alerts_do_not_pop_up(): void
    {
        $node = $this->node();
        $watch = Livewire::actingAs($this->administrator())->test('admin.alert-watch');
        $this->alert($node, ['alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'source' => 'simulation']);

        $watch->call('check')->assertNotDispatched('alerts-updated')->assertDontSee('New alert');
    }

    public function test_every_admin_page_watches_alerts_for_people_who_can_see_them(): void
    {
        $this->actingAs($this->administrator())->get(route('admin.places'))->assertOk()->assertSee('wire:poll.5s="check"', false);

        $role = Role::query()->create(['role_name' => 'Places Only']);
        foreach (['admin.access', 'settings.manage'] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }
        $viewer = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        $this->actingAs($viewer)->get(route('admin.places'))->assertOk()->assertDontSee('wire:poll.5s="check"', false);
    }

    private function node(): SensorNode
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-C01', 'name' => 'Chemical Room', 'area_type' => 'Laboratory', 'room_code' => 'C01']);

        return SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-1', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    private function alert(SensorNode $node, array $attributes): AlertEvent
    {
        return AlertEvent::query()->create([
            'node_id' => $node->id, 'alert_status' => 'New', 'triggered_at' => now(),
            'threshold_snapshot' => ['temperature_threshold' => 45, 'smoke_threshold' => 400, 'flame_threshold' => true],
            ...$attributes,
        ]);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);
    }
}
