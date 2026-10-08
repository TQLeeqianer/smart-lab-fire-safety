<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Asset;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_view_and_acknowledge_an_alert(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $role->permissions()->attach(Permission::query()->whereIn('name', [
            'alert.view', 'alert.acknowledge',
        ])->get());
        $user = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        Sanctum::actingAs($user);
        $node = SensorNode::query()->create([
            'node_code' => 'NODE-002',
            'location' => 'Chemical Storage',
            'smoke_threshold' => 380,
            'temperature_threshold' => 40,
            'flame_threshold' => true,
            'node_status' => 'Warning',
        ]);
        $alert = AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
        ]);
        $asset = Asset::query()->create([
            'node_id' => $node->id,
            'asset_name' => 'Solvent Cabinet',
            'asset_type' => 'Chemical',
            'location' => 'Chemical Storage',
            'estimated_value' => 800,
            'asset_status' => 'High Risk',
        ]);
        $alert->assetSnapshots()->create([
            'asset_id' => $asset->id,
            'asset_name' => $asset->asset_name,
            'asset_type' => $asset->asset_type,
            'location' => $asset->location,
            'estimated_value' => $asset->estimated_value,
            'asset_status' => $asset->asset_status,
        ]);
        $alert->notifications()->create([
            'telegram_chat_id' => '123456789',
            'message_status' => 'sent',
            'sent_at' => now(),
        ]);

        $this->getJson('/api/alerts')
            ->assertOk()
            ->assertJsonPath('data.0.alert_type', 'High Temperature');

        $this->getJson("/api/alerts/{$alert->id}")
            ->assertOk()
            ->assertJsonPath('asset_snapshots.0.asset_id', $asset->id)
            ->assertJsonMissing(['telegram_chat_id' => '123456789']);

        $this->postJson("/api/alerts/{$alert->id}/acknowledgements", [
            'remarks' => 'Duty personnel inspected the storage area.',
        ])
            ->assertOk()
            ->assertJsonPath('alert_status', 'Acknowledged')
            ->assertJsonMissingPath('acknowledgements.0.user.email')
            ->assertJsonMissingPath('acknowledgements.0.user.last_login_at')
            ->assertJsonMissingPath('acknowledgements.0.user.emergency_contact_name')
            ->assertJsonMissingPath('acknowledgements.0.user.emergency_contact_phone');

        $this->assertDatabaseHas('alert_acknowledgements', [
            'alert_id' => $alert->id,
            'user_id' => $user->id,
            'remarks' => 'Duty personnel inspected the storage area.',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'alert.acknowledged', 'subject_id' => $alert->id]);

        $this->patchJson("/api/alerts/{$alert->id}/remarks", [
            'remarks' => 'Follow-up inspection completed; ventilation restored.',
        ])
            ->assertOk()
            ->assertJsonPath('acknowledgements.0.remarks', 'Follow-up inspection completed; ventilation restored.');

        $this->assertDatabaseHas('alert_acknowledgements', [
            'alert_id' => $alert->id,
            'remarks' => 'Follow-up inspection completed; ventilation restored.',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'alert.remarks_updated', 'subject_id' => $alert->id]);

        $this->postJson("/api/alerts/{$alert->id}/acknowledgements", ['remarks' => 'Repeat'])
            ->assertUnprocessable();

        $administratorRole = Role::query()->create(['role_name' => 'System Administrator']);
        Sanctum::actingAs(User::factory()->create(['role_id' => $administratorRole->id, 'user_status' => 'Active']));
        $this->postJson("/api/alerts/{$alert->id}/resolve", [
            'resolution_type' => 'Resolved',
            'remarks' => 'Area cleared after inspection.',
        ])
            ->assertOk()
            ->assertJsonPath('alert_status', 'Resolved');

        $this->assertDatabaseHas('alert_events', ['id' => $alert->id, 'resolution_type' => 'Resolved']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'alert.resolved', 'subject_id' => $alert->id]);
    }
}
