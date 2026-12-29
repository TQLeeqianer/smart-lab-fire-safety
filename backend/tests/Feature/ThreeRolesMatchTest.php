<?php

namespace Tests\Feature;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\RoomSignInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** One class and one fire, seen from all three phones: what a student does is what the lecturer and lab manager see. */
class ThreeRolesMatchTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $lecturer;

    private User $manager;

    private Area $room;

    private SensorNode $node;

    private LabClass $class;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-28 10:00', config('app.operational_timezone')));
        $this->student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $this->lecturer = $this->person('Lecturer', ['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Farid');
        $this->manager = $this->person('Lab Manager', ['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge', 'alert.resolve', 'sensor.manage', 'safety.respond'], 'Pn Rosmah');
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $this->room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'floor' => '1']);
        $this->node = SensorNode::query()->create(['area_id' => $this->room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $this->class = LabClass::query()->create(['name' => 'CHM101', 'area_id' => $this->room->id, 'lecturer_id' => $this->lecturer->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '11:00']);
        $this->class->students()->attach($this->student->id);
        MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A', 'latitude' => 1.5, 'longitude' => 103.6, 'radius_m' => 60, 'backup_name' => 'Field behind Block C', 'backup_latitude' => 1.51, 'backup_longitude' => 103.61]);
    }

    public function test_a_door_scan_shows_on_all_three_phones(): void
    {
        $this->as($this->student)->getJson('/api/my-day')->assertOk()
            ->assertJsonPath('signed_in', null)
            ->assertJsonPath('classes.0.name', 'CHM101')->assertJsonPath('classes.0.now', true)->assertJsonPath('classes.0.scanned_in', false);
        $this->as($this->lecturer)->getJson('/api/dashboard')->assertJsonPath('classes.0.register.came', 0);

        app(RoomSignInService::class)->signIn($this->room, 'phone-1', 'Siti Aminah', $this->student);

        $this->as($this->student)->getJson('/api/my-day')->assertJsonPath('classes.0.scanned_in', true)
            ->assertJsonPath('signed_in.title', 'You are signed in to Chemistry Lab');
        $this->as($this->lecturer)->getJson('/api/dashboard')->assertJsonPath('classes.0.register.came', 1);
        foreach ([$this->lecturer, $this->manager] as $staff) {
            $this->as($staff)->getJson('/api/roll-calls')->assertJsonPath('buildings.0.signed_in.0.name', 'Siti Aminah');
        }
    }

    public function test_a_student_scans_the_door_inside_the_app_like_on_the_web(): void
    {
        $token = app(RoomSignInService::class)->codeFor($this->room)->token;
        $this->as($this->student)->getJson('/api/my-day')->assertOk()
            ->assertJsonPath('person', ['name' => 'Siti Aminah', 'role' => 'Student'])->assertJsonPath('door.scan', 'Scan door QR code')->assertJsonPath('records', [])
            ->assertJsonPath('week.next.name', 'CHM101')->assertJsonPath('week.next.now', true)
            ->assertJsonCount(7, 'week.days')->assertJsonPath('week.classes.0.line', '09:00–11:00 · Chemistry Lab, Science Block')
            ->assertJsonPath('facts.items.0.value', 'Car park A')->assertJsonStructure(['quiz' => ['title', 'question', 'answers', 'right', 'why'], 'settings' => ['title', 'sign_out'], 'languages' => ['en', 'ms', 'zh']]);

        $this->postJson('/api/my-day/scan', ['text' => 'https://example.com/hello'])->assertOk()
            ->assertJsonPath('outcome', 'refused')->assertJsonPath('message', 'This is not a SafeLab door QR code.');
        $this->postJson('/api/my-day/scan', ['text' => 'https://old-address.trycloudflare.com/door/'.$token, 'latitude' => 1.5, 'longitude' => 103.6, 'accuracy_m' => 9])->assertOk()
            ->assertJsonPath('outcome', 'signed_in')->assertJsonPath('message', 'Signed in to Chemistry Lab. You are marked present for CHM101.');
        $this->getJson('/api/my-day')->assertJsonPath('classes.0.scanned_in', true)->assertJsonPath('records.0.class', 'CHM101');
        $this->as($this->lecturer)->getJson('/api/dashboard')->assertJsonPath('classes.0.register.came', 1);

        // The same door again asks first; only Sign out signs out.
        $this->as($this->student)->postJson('/api/my-day/scan', ['text' => url('/door/'.$token)])->assertJsonPath('outcome', 'leaving');
        $this->getJson('/api/my-day')->assertJsonPath('signed_in.title', 'You are signed in to Chemistry Lab');
        $this->postJson('/api/my-day/leave')->assertOk()->assertJsonPath('message', 'Signed out of Chemistry Lab.');
        $this->getJson('/api/my-day')->assertJsonPath('signed_in', null);

        $this->fire();
        $this->postJson('/api/my-day/scan', ['text' => url('/door/'.$token)])->assertJsonPath('outcome', 'refused')->assertJsonPath('signed_in', null);
    }

    public function test_safe_help_and_the_assembly_point_read_the_same_for_everyone(): void
    {
        $this->fire();
        $call = RollCall::query()->sole();
        foreach ([$this->student, $this->lecturer, $this->manager] as $person) {
            $this->as($person)->getJson('/api/emergency/alarm')->assertJsonPath('ringing', true)->assertJsonPath('situation.muster_point', 'Car park A');
        }

        $this->as($this->student)->postJson('/api/emergency/help')->assertCreated();
        $this->postJson('/api/emergency/help/answers', ['answers' => ['trapped' => true, 'breathing' => true]])->assertOk();
        foreach ([$this->lecturer, $this->manager] as $staff) {
            $this->as($staff)->getJson('/api/roll-calls')
                ->assertJsonPath('buildings.0.running.help.0.name', 'Siti Aminah')
                ->assertJsonPath('buildings.0.running.help.0.room', 'Chemistry Lab')
                ->assertJsonPath('buildings.0.running.help.0.answers', ['trapped' => true, 'breathing' => true])
                ->assertJsonPath('buildings.0.running.classes.0.students.0.state', 'help')
                ->assertJsonPath('buildings.0.running.classes.0.students.0.scanned_in', false);
        }

        // The lecturer closes the main point: every phone names the same new place.
        $this->as($this->lecturer)->postJson("/api/roll-calls/{$call->id}/assembly-point")->assertOk()->assertJsonPath('buildings.0.point.moved', true);
        $this->as($this->manager)->getJson('/api/roll-calls')->assertJsonPath('buildings.0.point.name', 'Field behind Block C');
        $this->as($this->student)->getJson('/api/emergency/alarm')->assertJsonPath('situation.muster_point', 'Field behind Block C');
        $this->postJson("/api/roll-calls/{$call->id}/assembly-point")->assertForbidden();

        // Safe at the new point, and the phone's place agrees.
        $this->postJson('/api/emergency/safe', ['latitude' => 1.51, 'longitude' => 103.61, 'accuracy_m' => 10])->assertJsonPath('my_status', 'safe');
        $this->as($this->lecturer)->getJson('/api/roll-calls')->assertJsonPath('buildings.0.running.classes.0.students.0.state', 'phone_out');

        // The lecturer's tick reaches the student and the lab manager.
        $this->postJson("/api/roll-calls/{$call->id}/people/{$this->student->id}/confirm")->assertOk();
        $this->as($this->manager)->getJson('/api/roll-calls')->assertJsonPath('buildings.0.running.classes.0.students.0.state', 'confirmed');
        $this->as($this->student)->getJson('/api/emergency/alarm')->assertJsonPath('my_status', 'confirmed');
        $this->as($this->lecturer)->postJson("/api/roll-calls/{$call->id}/assembly-point", ['back' => true])->assertJsonPath('buildings.0.point.name', 'Car park A');
    }

    public function test_every_role_can_register_its_phone_for_push(): void
    {
        foreach ([$this->student, $this->lecturer, $this->manager] as $index => $person) {
            $this->as($person)->postJson('/api/push-devices', ['device_token' => str_repeat('t', 40).$index, 'platform' => 'android'])->assertSuccessful();
        }
    }

    public function test_a_lecturers_web_home_is_as_short_as_the_app_and_the_lab_manager_keeps_the_charts(): void
    {
        $this->actingAs($this->lecturer)->get('/admin/dashboard')->assertOk()
            ->assertSee('My teaching week')->assertSee('Active Alerts')->assertSee('On duty now')
            ->assertDontSee('All buildings')->assertDontSee('Hot work permits')->assertDontSee('Shift handover')->assertDontSee('<span>Labs</span>', false)
            ->assertDontSee('Sensor Network Health')->assertDontSee('Sensors in use')->assertDontSee('Early warning this month')
            ->assertDontSee('Room temperatures')->assertDontSee('Recent Activity')->assertDontSee('in 3D');
        $this->actingAs($this->manager)->get('/admin/dashboard')->assertOk()
            ->assertSee('Sensor Network Health')->assertSee('Early warning this month')->assertSee('Room temperatures')->assertSee('Recent Activity');
    }

    private function fire(): AlertEvent
    {
        return AlertEvent::query()->create(['node_id' => $this->node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
    }

    private function as(User $user): static
    {
        Sanctum::actingAs($user);

        return $this;
    }

    /** @param list<string> $permissions */
    private function person(string $role, array $permissions, string $name): User
    {
        $record = Role::query()->firstOrCreate(['role_name' => $role]);
        $record->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $record->id, 'user_status' => 'Active', 'full_name' => $name]);
    }
}
