<?php

namespace Tests\Feature\Web;

use App\Models\Role;
use App\Models\SensorHealthEvent;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SensorHealthLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_logs_page_shows_sensor_health_timeline_with_export(): void
    {
        $this->actingAs(User::factory()->create([
            'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id,
            'user_status' => 'Active',
        ]));
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-FORENSIC', 'location' => 'Chemical Storage',
            'smoke_threshold' => 450, 'temperature_threshold' => 45,
            'flame_threshold' => true, 'node_status' => 'Active',
        ]);
        SensorHealthEvent::query()->create([
            'node_id' => $node->id,
            'from_status' => 'Online',
            'to_status' => 'Offline',
            'reason' => 'No authenticated heartbeat received for more than 60 seconds.',
            'observed_at' => '2026-08-25 10:02:01',
            'context' => ['last_heartbeat_at' => '2026-08-25T10:01:00+00:00'],
        ]);

        Livewire::test('admin.notification-logs')
            ->set('logView', 'sensor-health')
            ->assertSee('Sensor Health Logs')
            ->assertSee('NODE-FORENSIC')
            ->assertSee('Online')
            ->assertSee('Offline')
            ->assertSee('No authenticated heartbeat received for more than 60 seconds.')
            ->assertSeeHtml('sensor-health/export/csv');
    }
}
