<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Area;
use App\Models\Building;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class EnterpriseAuditCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_floor_plan_and_zone_changes_are_audited(): void
    {
        Sanctum::actingAs($this->administrator());
        $area = Area::query()->create(['code' => 'LAB-AUDIT', 'name' => 'Building A', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create([
            'area_id' => $area->id, 'node_code' => 'NODE-AUDIT-ZONE', 'location' => 'Building A', 'smoke_threshold' => 400,
            'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active',
        ]);

        $planId = $this->postJson('/api/floor-plans', [
            'area_id' => $area->id, 'name' => 'Main Floor', 'scan_source' => 'manual',
        ])->assertCreated()->json('id');
        $zoneId = $this->postJson("/api/floor-plans/{$planId}/zones", [
            'name' => 'Chemical Zone', 'sensor_node_id' => $node->id,
            'polygon' => [[0, 0], [1, 0], [1, 1]],
        ])->assertCreated()->json('id');
        $this->putJson("/api/floor-plan-zones/{$zoneId}", ['name' => 'Updated Zone'])->assertOk();
        $this->deleteJson("/api/floor-plan-zones/{$zoneId}")->assertNoContent();
        $this->putJson("/api/floor-plans/{$planId}", ['name' => 'Updated Floor'])->assertOk();
        $this->deleteJson("/api/floor-plans/{$planId}")->assertNoContent();

        foreach (['floor_plan.created', 'floor_plan.updated', 'floor_plan.deleted', 'floor_plan_zone.created', 'floor_plan_zone.updated', 'floor_plan_zone.deleted'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action]);
        }
    }

    public function test_scheduled_report_and_notification_recipient_changes_are_audited_without_secrets(): void
    {
        Sanctum::actingAs($this->administrator());

        $reportId = $this->postJson('/api/scheduled-reports', [
            'name' => 'Weekly Safety', 'frequency' => 'weekly', 'format' => 'pdf',
            'recipient_email' => 'safety@example.test', 'is_active' => true,
        ])->assertCreated()->json('id');
        $this->putJson("/api/scheduled-reports/{$reportId}", ['name' => 'Updated Safety'])->assertOk();
        $this->deleteJson("/api/scheduled-reports/{$reportId}")->assertNoContent();

        $recipientId = $this->postJson('/api/notification-recipients', [
            'display_name' => 'Safety Group', 'telegram_chat_id' => 'secret-chat-id',
            'minimum_severity' => 'High', 'is_active' => true,
        ])->assertCreated()->json('id');
        $this->putJson("/api/notification-recipients/{$recipientId}", ['display_name' => 'Updated Group'])->assertOk();
        $this->deleteJson("/api/notification-recipients/{$recipientId}")->assertNoContent();

        foreach (['scheduled_report.created', 'scheduled_report.updated', 'scheduled_report.deleted', 'notification_recipient.created', 'notification_recipient.updated', 'notification_recipient.deleted'] as $action) {
            $this->assertDatabaseHas('activity_logs', ['action' => $action]);
        }
        $this->assertStringNotContainsString('secret-chat-id', json_encode(ActivityLog::query()->pluck('metadata')->all()));
    }

    public function test_room_update_audit_preserves_hierarchy_before_and_after_values(): void
    {
        $manager = $this->userWithPermissions(['settings.manage']);
        $this->actingAs($manager);
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        $room = Area::query()->create([
            'building_id' => $building->id,
            'code' => 'ROOM-R01',
            'name' => 'Preparation Room',
            'area_type' => 'Laboratory',
            'room_code' => 'R01',
            'status' => 'Active',
        ]);

        Livewire::test('admin.operations-management')
            ->call('editArea', $room->id)
            ->set('areaName', 'Chemical Preparation Room')
            ->set('areaRoomCode', 'R02')
            ->set('areaFloor', 'Ground')
            ->call('saveArea')
            ->assertHasNoErrors();

        $log = ActivityLog::query()->where('action', 'room.updated')->firstOrFail();
        $this->assertSame(Area::class, $log->subject_type);
        $this->assertSame($room->id, $log->subject_id);
        $this->assertSame($building->id, $log->metadata['before']['building_id']);
        $this->assertSame('R01', $log->metadata['before']['room_code']);
        $this->assertSame($building->id, $log->metadata['after']['building_id']);
        $this->assertSame('R02', $log->metadata['after']['room_code']);
    }

    private function administrator(): User
    {
        $role = Role::query()->create(['role_name' => 'System Administrator']);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Audit '.uniqid()]);
        foreach ($permissions as $permission) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $permission]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
