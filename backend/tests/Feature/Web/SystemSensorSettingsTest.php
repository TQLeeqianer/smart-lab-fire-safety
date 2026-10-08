<?php

namespace Tests\Feature\Web;

use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SystemSensorSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_administrator_can_save_global_sensor_thresholds_from_settings(): void
    {
        $this->actingAs($this->administrator());

        Livewire::test('admin.system-settings')
            ->set('temperatureThreshold', 50)
            ->set('smokeThreshold', 600)
            ->set('flameThreshold', true)
            ->call('saveSensorThresholds')
            ->assertHasNoErrors()
            ->assertDispatched('settings-saved');

        $this->assertSame(50, SystemSetting::settingValue('sensor_thresholds')['temperature_threshold']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.sensor_thresholds_updated']);
    }

    public function test_global_sensor_thresholds_are_validated(): void
    {
        $this->actingAs($this->administrator());

        Livewire::test('admin.system-settings')
            ->set('temperatureThreshold', 0)
            ->set('smokeThreshold', -1)
            ->call('saveSensorThresholds')
            ->assertHasErrors(['temperatureThreshold', 'smokeThreshold']);
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id,
            'user_status' => 'Active',
        ]);
    }
}
