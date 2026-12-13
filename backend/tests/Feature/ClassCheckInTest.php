<?php

namespace Tests\Feature;

use App\Livewire\Admin\DemoMode;
use App\Livewire\Admin\MySafety;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DoorCode;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\EmergencyResponseService;
use App\Services\RollCallService;
use App\Services\RoomSignInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Scanning the lab door's QR code checks students and the lecturer in to class and keeps where the phone was. In a
 * fire, "I am safe" is checked against that spot, and the alarm comes back when nothing can confirm it.
 */
class ClassCheckInTest extends TestCase
{
    use RefreshDatabase;

    // The lab door, and a spot about 200 m away (the car park).
    private const LAB = ['latitude' => 1.5600000, 'longitude' => 103.6400000];

    private const CAR_PARK = ['latitude' => 1.5618000, 'longitude' => 103.6400000];

    protected function setUp(): void
    {
        parent::setUp();
        // A Wednesday morning in the lab's own time zone, so a class can run now without crossing midnight.
        $this->travelTo(now()->timezone(config('app.operational_timezone'))->next('Wednesday')->setTime(10, 0));
    }

    public function test_scanning_the_door_with_a_logged_in_phone_marks_class_attendance_and_keeps_the_location(): void
    {
        [, $room] = $this->building();
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $class = $this->classNow($room, $lecturer, [$student]);
        $token = DoorCode::query()->create(['area_id' => $room->id])->token;

        // A guest sees how to log in for class; logging in comes back to this door.
        $this->get("/door/{$token}")->assertOk()->assertSee('Log in to check in to class')->assertSee('share its location', false);
        $this->get("/door/{$token}/login")->assertRedirect(route('admin.login'));
        $this->assertSame(route('door.show', $token), session('url.intended'));

        $this->actingAs($student)->get("/door/{$token}")->assertOk()->assertSee('CHM101')->assertSee('Signing in marks you present as a student')->assertSee('Student');
        $this->actingAs($student)->post("/door/{$token}", ['latitude' => self::LAB['latitude'], 'longitude' => self::LAB['longitude'], 'accuracy_m' => 12])->assertRedirect();
        $presence = RoomPresence::query()->sole();
        $this->assertSame($class->id, $presence->lab_class_id);
        $this->assertSame('Siti Aminah', $presence->name);
        $this->assertSame(12, $presence->accuracy_m);
        $this->actingAs($student)->get("/door/{$token}")->assertSee('Marked present for CHM101 as a student');

        // The door knows the lecturer is the lecturer, and their scan counts too.
        $this->actingAs($lecturer)->get("/door/{$token}")->assertSee('Lecturer')->assertSee('You teach this class');
        $this->actingAs($lecturer)->post("/door/{$token}", [])->assertRedirect();
        $this->assertEqualsCanonicalizing([$student->id, $lecturer->id], app(RoomSignInService::class)->attendance($class)->all());
        $this->actingAs($lecturer)->get("/door/{$token}")->assertSee('Signed in as the lecturer for CHM101');

        // Handing the phone to someone else signs the lecturer out of the room and logs them out.
        $this->actingAs($lecturer)->post("/door/{$token}/switch")->assertRedirect(route('admin.login'));
        $this->assertGuest();
        $this->assertSame(1, RoomPresence::query()->whereNull('signed_out_at')->count());
    }

    public function test_the_end_of_class_signs_people_out_but_never_while_a_fire_alarm_runs(): void
    {
        [$building, $room, $node] = $this->building();
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $class = $this->classNow($room, $lecturer, [$student]);
        $signIns = app(RoomSignInService::class);
        $signIns->signIn($room, 'phone-1', 'Siti Aminah', $student, self::LAB);

        // A fire starts, and the class's end time passes while it runs: she stays on the list.
        $this->alert($node);
        $this->travel(3)->hours();
        $this->assertSame(0, $signIns->endFinishedClasses());
        $this->assertCount(1, $signIns->insideBuilding($building->id));
        $board = app(RollCallService::class)->board(RollCall::query()->sole());
        $this->assertCount(1, $board['atStart']);
        $this->assertCount(0, $board['atStartOut']);

        // Once the roll call is over, the ended class signs her out.
        app(RollCallService::class)->end(RollCall::query()->sole(), $lecturer);
        AlertEvent::query()->update(['alert_status' => 'Resolved', 'resolved_at' => now()]);
        $this->assertSame(1, $signIns->endFinishedClasses());
        $this->assertSame('class_ended', RoomPresence::query()->sole()->signed_out_by);
        $this->assertCount(0, $signIns->insideBuilding($building->id));
        $this->assertSame($class->id, RoomPresence::query()->sole()->lab_class_id);
    }

    public function test_a_fire_alarm_bar_follows_people_to_any_page_until_they_are_out(): void
    {
        [, , $node] = $this->building();
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $this->actingAs($student)->get(route('admin.profile'))->assertOk()->assertDontSee('Open My safety');

        $this->alert($node);
        $this->actingAs($student)->get(route('admin.profile'))->assertSee('Fire alarm in Science Block')->assertSee('Open My safety');
        // My safety shows the full alarm itself, so the bar stays away there.
        $this->actingAs($student)->get(route('admin.my-safety'))->assertDontSee('Open My safety');

        app(EmergencyResponseService::class)->markSafe($student, null, self::CAR_PARK + ['accuracy_m' => 15]);
        $this->actingAs($student)->get(route('admin.profile'))->assertDontSee('Open My safety');
    }

    public function test_i_am_safe_is_refused_next_to_the_lab_and_accepted_far_away(): void
    {
        [, $room, $node] = $this->building();
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        app(RoomSignInService::class)->signIn($room, 'phone-1', 'Siti Aminah', $student, self::LAB + ['accuracy_m' => 10]);
        $this->alert($node);
        Sanctum::actingAs($student);

        // Pressed by mistake while still in the lab: refused, and the alarm keeps ringing.
        $this->postJson('/api/emergency/safe', ['latitude' => 1.56005, 'longitude' => 103.64, 'accuracy_m' => 10])
            ->assertUnprocessable()->assertJsonValidationErrors(['safe' => 'Chemistry Lab']);
        $this->getJson('/api/emergency/alarm')->assertJson(['ringing' => true, 'my_status' => 'waiting']);
        // Still hearing the lab's beacon is refused too.
        $this->postJson('/api/emergency/safe', ['heard_area_id' => $room->id])->assertUnprocessable()->assertJsonValidationErrors(['safe' => 'beacon']);

        // From the car park it is accepted and backed by the phone.
        $this->postJson('/api/emergency/safe', self::CAR_PARK + ['accuracy_m' => 15])->assertOk()->assertJson(['ringing' => false, 'my_status' => 'safe']);
        $this->assertSame('moved', RollCall::query()->sole()->checkIns()->sole()->verified_by);
        $this->travel(5)->minutes();
        $this->getJson('/api/emergency/alarm')->assertJson(['ringing' => false, 'my_status' => 'safe']);
        $board = app(RollCallService::class)->board(RollCall::query()->sole());
        $this->assertCount(1, $board['atStartOut']);
    }

    public function test_at_the_assembly_point_counts_and_i_am_safe_without_location_rings_again_until_a_lecturer_ticks(): void
    {
        [$building, $room, $node] = $this->building();
        MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A', 'latitude' => self::CAR_PARK['latitude'], 'longitude' => self::CAR_PARK['longitude'], 'radius_m' => 40]);
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $other = $this->person('Student', ['admin.access', 'safety.respond'], 'Ravi Kumar');
        $this->alert($node);
        $emergency = app(EmergencyResponseService::class);

        Sanctum::actingAs($other);
        $this->postJson('/api/emergency/safe', self::CAR_PARK + ['accuracy_m' => 8])->assertOk();
        $this->assertSame('assembly', RollCall::query()->sole()->checkIns()->where('user_id', $other->id)->sole()->verified_by);

        // No location: taken on trust for now, then the alarm comes back and says why.
        Sanctum::actingAs($student);
        $this->postJson('/api/emergency/safe')->assertOk()->assertJson(['ringing' => false, 'my_status' => 'safe', 'recheck' => null]);
        $this->travel(EmergencyResponseService::RECHECK_SECONDS + 1)->seconds();
        $this->getJson('/api/emergency/alarm')->assertJson(['ringing' => true, 'my_status' => 'recheck'])
            ->assertJsonPath('recheck', fn ($text) => str_contains($text, 'could not confirm you are out'));
        // Her lecturer sees her: the alarm stops for good.
        $emergency->confirm(RollCall::query()->sole(), $student, $lecturer);
        $this->travel(10)->minutes();
        $this->getJson('/api/emergency/alarm')->assertJson(['ringing' => false, 'my_status' => 'confirmed']);
        $this->getJson('/api/emergency/alarm')->assertJsonPath('demo_assembly', false);
    }

    public function test_presentation_mode_shows_a_demo_assembly_button_and_the_web_page_checks_location(): void
    {
        [, $room, $node] = $this->building();
        $manager = $this->person('Lab Manager', ['admin.access', 'sensor.manage', 'safety.respond'], 'Ms Lee');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        app(RoomSignInService::class)->signIn($room, 'phone-1', 'Siti Aminah', $student, self::LAB + ['accuracy_m' => 10]);
        $this->alert($node);

        // The demo button is refused while presentation mode is off.
        $this->actingAs($student);
        Livewire::test(MySafety::class)->assertDontSee('I am at the assembly point (demo)')
            ->call('safe', 1.56001, 103.64, 10, true)->assertHasErrors('safe')
            // The page polls every 5 seconds: the reason must still be on screen after the next poll.
            ->call('$refresh')->assertSeeHtml('my-safety__recheck');

        $this->actingAs($manager);
        Livewire::test(DemoMode::class)->set('presentation', true)->assertSee('Presentation mode on');
        $this->assertTrue(EmergencyResponseService::presentationMode());

        $this->actingAs($student);
        Livewire::test(MySafety::class)->assertSee('I am at the assembly point (demo)')->assertSee('Only the safety team sees it')
            ->call('safe', null, null, null, true)->assertHasNoErrors()->assertSee('You are marked safe');
        $this->assertSame('demo', RollCall::query()->sole()->checkIns()->sole()->verified_by);
    }

    /** @return array{0: Building, 1: Area, 2: SensorNode} */
    private function building(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'floor' => '1']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$building, $room, $node];
    }

    /** @param list<User> $students */
    private function classNow(Area $room, User $lecturer, array $students): LabClass
    {
        $local = now()->timezone(config('app.operational_timezone'));
        $class = LabClass::query()->create([
            'name' => 'CHM101', 'area_id' => $room->id, 'lecturer_id' => $lecturer->id, 'weekday' => $local->isoWeekday(),
            'starts_at' => $local->copy()->subMinutes(30)->format('H:i:s'), 'ends_at' => $local->copy()->addMinutes(60)->format('H:i:s'), 'is_active' => true,
        ]);
        $class->students()->attach(collect($students)->pluck('id'));

        return $class;
    }

    private function alert(SensorNode $node): AlertEvent
    {
        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
    }

    /** @param list<string> $permissions */
    private function person(string $role, array $permissions, string $name): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => $role]);
        $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => $name]);
    }
}
