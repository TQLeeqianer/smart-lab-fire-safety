<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\LabClass;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The phone app's Home: a lecturer sees today's classes and who has come, a lab manager sees the sensors. */
class LecturerHomeApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_lecturer_gets_todays_classes_with_who_has_not_come(): void
    {
        $this->travelTo(Carbon::parse('2026-12-28 10:00', config('app.operational_timezone')));
        $lecturer = $this->person('Lecturer', ['dashboard.view', 'alert.view']);
        [$came, $missing] = [$this->person('Student', [], 'Aina'), $this->person('Student', [], 'Wei Ming')];
        $later = $this->lesson($lecturer, 'CHM201', '14:00', '16:00');
        $now = $this->lesson($lecturer, 'CHM101', '09:00', '11:00');
        $this->lesson($lecturer, 'CHM301', '09:00', '11:00', weekday: 2);
        $this->lesson($this->person('Lecturer', [], 'Someone else'), 'CHM401', '09:00', '11:00');
        $now->students()->attach([$came->id, $missing->id]);
        RoomPresence::query()->create(['area_id' => $now->area_id, 'user_id' => $came->id, 'name' => 'Aina', 'lab_class_id' => $now->id, 'signed_in_at' => now()->subMinutes(50)]);
        Sanctum::actingAs($lecturer);

        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('viewer', ['role' => 'Lecturer', 'manages_sensors' => false])
            ->assertJsonPath('classes.*.id', [$now->id, $later->id])
            ->assertJsonPath('classes.0.state', 'now')
            ->assertJsonPath('classes.0.starts_at', '09:00')
            ->assertJsonPath('classes.0.register', ['total' => 2, 'came' => 1, 'missing' => ['Wei Ming'], 'left' => [], 'students' => [
                ['id' => $came->id, 'name' => 'Aina', 'came_at' => '09:10', 'left' => false],
                ['id' => $missing->id, 'name' => 'Wei Ming', 'came_at' => null, 'left' => false],
            ]])
            ->assertJsonPath('classes.1.state', 'later')
            ->assertJsonPath('classes.1.register', null);
    }

    public function test_the_phone_can_ask_for_open_alerts_only(): void
    {
        $node = SensorNode::query()->create(['node_code' => 'NODE-001', 'location' => 'Lab', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        foreach (['New', 'Acknowledged', 'Resolved', 'False Alarm'] as $minutes => $status) {
            AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Smoke Level', 'severity_level' => 'High', 'alert_status' => $status, 'triggered_at' => now()->subMinutes($minutes)]);
        }
        Sanctum::actingAs($this->person('Lecturer', ['dashboard.view', 'alert.view']));

        $this->getJson('/api/alerts?open=1')->assertOk()->assertJsonPath('data.*.alert_status', ['New', 'Acknowledged']);
        $this->getJson('/api/alerts')->assertOk()->assertJsonCount(4, 'data');
    }

    public function test_a_lab_manager_keeps_the_sensor_home(): void
    {
        Sanctum::actingAs($this->person('Lab Manager', ['dashboard.view', 'sensor.manage']));
        $this->getJson('/api/dashboard')->assertOk()
            ->assertJsonPath('viewer', ['role' => 'Lab Manager', 'manages_sensors' => true])
            ->assertJsonPath('classes', []);
    }

    /** @param list<string> $permissions */
    private function person(string $role, array $permissions, string $name = 'Someone'): User
    {
        $record = Role::query()->firstOrCreate(['role_name' => $role]);
        $record->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $record->id, 'user_status' => 'Active', 'full_name' => $name]);
    }

    private function lesson(User $lecturer, string $name, string $from, string $to, int $weekday = 1): LabClass
    {
        $building = Building::query()->firstOrCreate(['code' => 'B1'], ['name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->firstOrCreate(['code' => 'R1'], ['building_id' => $building->id, 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'status' => 'Active']);

        return LabClass::query()->create(['name' => $name, 'area_id' => $room->id, 'lecturer_id' => $lecturer->id, 'weekday' => $weekday, 'starts_at' => $from.':00', 'ends_at' => $to.':00', 'is_active' => true]);
    }
}
