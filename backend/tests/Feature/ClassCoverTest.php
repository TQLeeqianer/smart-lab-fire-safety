<?php

namespace Tests\Feature;

use App\Livewire\Admin\LabClasses;
use App\Livewire\Admin\MyClasses;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\ClassDay;
use App\Models\DoorCode;
use App\Models\DutyRoster;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\NotificationRecipient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\ClassCoverService;
use App\Services\RollCallService;
use App\Services\RoomSignInService;
use App\Services\TimetableImport;
use App\Support\SpreadsheetRows;
use App\Support\XlsxWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The school timetable becomes classes; a lecturer away on a day names who covers, or a colleague takes over at the
 * door; one who has not scanned in is asked, and the lab managers are told when nobody answers.
 */
class ClassCoverTest extends TestCase
{
    use RefreshDatabase;

    private Area $room;

    private User $manager;

    private User $lecturer;

    private User $colleague;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->timezone(config('app.operational_timezone'))->next('Wednesday')->setTime(10, 0));
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $this->room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'room_code' => 'C-101', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'floor' => '1']);
        MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        $this->manager = $this->person('Lab Manager', ['admin.access', 'class.manage', 'alert.view', 'safety.respond'], 'Puan Aida', 'mgr@school.test');
        $this->lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'safety.respond'], 'Dr Tan', 'tan@school.test');
        $this->colleague = $this->person('Lecturer', ['admin.access', 'alert.view', 'safety.respond'], 'Dr Lim', 'lim@school.test');
        $this->student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah', 'siti@school.test', 'B2201');
    }

    public function test_the_school_timetable_uploads_as_classes_and_a_new_version_updates_them(): void
    {
        $csv = "Class,Lab,Day,Start,End,Lecturer,Students\n"
            ."CHM101,Chemistry Lab,Wednesday,9:30,11:00,tan@school.test,B2201; nobody@school.test\n"
            ."CHM102,C-101,thu,2:00 PM,1600,ghost@school.test,\n"
            ."BAD,Moon Lab,Monday,09:00,10:00,,\n";
        // Livewire's test uploads carry no file contents, so the reading and the import are checked directly.
        $csvPath = tempnam(sys_get_temp_dir(), 'tt');
        file_put_contents($csvPath, $csv);
        $result = app(TimetableImport::class)->import(SpreadsheetRows::read($csvPath, 'csv'), $this->manager);
        $this->assertSame([2, 0], [$result['created'], $result['updated']]);
        $problems = implode(' | ', $result['problems']);
        $this->assertStringContainsString('no account for "nobody@school.test"', $problems);
        $this->assertStringContainsString('no account for lecturer "ghost@school.test"', $problems);
        $this->assertStringContainsString('no lab called "Moon Lab"', $problems);
        $chm101 = LabClass::query()->where('name', 'CHM101')->sole();
        $this->assertSame([3, '09:30:00', '11:00:00', $this->lecturer->id], [$chm101->weekday, (string) $chm101->starts_at, (string) $chm101->ends_at, $chm101->lecturer_id]);
        $this->assertSame([$this->student->id], $chm101->students()->pluck('users.id')->all());
        $this->assertSame(['14:00:00', '16:00:00', null], [(string) LabClass::query()->where('name', 'CHM102')->value('starts_at'), (string) LabClass::query()->where('name', 'CHM102')->value('ends_at'), LabClass::query()->where('name', 'CHM102')->value('lecturer_id')]);

        // The same class again from Excel, now with the other lecturer: updated, not doubled.
        $path = tempnam(sys_get_temp_dir(), 'tt').'.xlsx';
        file_put_contents($path, XlsxWriter::make('Timetable', ['Class', 'Room', 'Day', 'Start', 'End', 'Lecturer', 'Students'], [['CHM101', 'Chemistry Lab', 'Wednesday', '09:30', '11:00', 'lim@school.test', 'siti@school.test']]));
        $result = app(TimetableImport::class)->import(SpreadsheetRows::read($path, 'xlsx'), $this->manager);
        $this->assertSame([0, 1], [$result['created'], $result['updated']]);
        $this->assertSame(2, LabClass::query()->count());
        $this->assertSame($this->colleague->id, $chm101->fresh()->lecturer_id);

        // The page: a wrong file type is refused; today's column shows each class.
        Livewire::actingAs($this->manager)->test(LabClasses::class)
            ->set('timetable', UploadedFile::fake()->create('timetable.pdf', 4))->call('importTimetable')
            ->assertHasErrors('timetable')->assertSee('Upload the timetable as an Excel')
            ->assertSee('As timetabled')->assertSee('Not today');
    }

    public function test_uploading_the_timetable_fills_the_duty_roster_at_once_and_only_once(): void
    {
        $file = fn () => UploadedFile::fake()->createWithContent('timetable.csv', "Class,Lab,Day,Start,End,Lecturer,Students\nCHM101,Chemistry Lab,".now()->local()->addDay()->format('l').",09:30,11:00,{$this->lecturer->email},\n");
        $page = Livewire::actingAs($this->manager)->test(LabClasses::class)
            ->set('timetable', $file())->call('importTimetable')->assertHasNoErrors()
            ->assertSee('1 new class, 0 updated. Duty roster: 1 new shift in the next 7 days.');
        $shift = DutyRoster::query()->where('user_id', $this->lecturer->id)->sole();
        $this->assertSame([now()->local()->addDay()->toDateString(), '09:30', '11:00'], [$shift->shift_date->toDateString(), substr((string) $shift->start_time, 0, 5), substr((string) $shift->end_time, 0, 5)]);

        $page->set('timetable', $file())->call('importTimetable')->assertSee('Duty roster: 0 new shifts');
        $this->assertSame(1, DutyRoster::query()->count());

        // The same upload works on the Duty roster page itself, and closes when every row was read.
        $roster = Livewire::actingAs($this->manager)->test('admin.duty-roster')->assertSee('Upload timetable')->assertDontSee('Upload the school timetable');
        $roster->set('showUpload', true)->assertSee('Upload the school timetable')
            ->set('timetable', UploadedFile::fake()->create('timetable.pdf', 4))->call('importTimetable')->assertHasErrors('timetable');
        $roster->set('timetable', $file())->call('importTimetable')->assertHasNoErrors()->assertSee('Timetable uploaded:');
    }

    public function test_a_lecturer_away_names_who_covers_and_the_class_list_moves_to_them_for_that_day(): void
    {
        Http::fake();
        $this->telegram($this->colleague, '222');
        $class = $this->classNow();

        Livewire::actingAs($this->lecturer)->test(MyClasses::class)
            ->assertSee('CHM101')->assertSee('Not coming today')
            ->call('startLeave', $class->id, now()->toDateString())
            ->set('substituteId', $this->colleague->id)
            ->call('saveLeave')
            ->assertSee('Dr Lim covers CHM101')
            ->assertSee('Dr Lim covers for you');
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '222' && str_contains($request['text'], 'You are covering CHM101'));
        $this->assertSame($this->colleague->id, app(ClassCoverService::class)->teacherFor($class)?->id);

        // The colleague sees it among their classes, and the door says they are covering.
        Livewire::actingAs($this->colleague)->test(MyClasses::class)->assertSee('you cover for Dr Tan');
        $token = DoorCode::query()->create(['area_id' => $this->room->id])->token;
        $this->actingAs($this->colleague)->get("/door/{$token}")->assertSee('You are covering this class today for Dr Tan');
        $this->actingAs($this->colleague)->post("/door/{$token}", [])->assertRedirect();
        $this->actingAs($this->colleague)->get("/door/{$token}")->assertSee("Signed in as today's cover lecturer for CHM101");

        // In a fire, the board shows the colleague holding the list.
        $call = $this->fire();
        $board = app(RollCallService::class)->board($call);
        $this->assertSame('Dr Lim', $board['classes'][0]['class']->teacher->full_name);
        $this->assertTrue($board['classes'][0]['lecturerIn']);

        // Changed their mind: back to the timetable.
        Livewire::actingAs($this->lecturer)->test(MyClasses::class)->call('cancelLeave', $class->id, now()->toDateString())->assertSee('Back to normal');
        $this->assertSame($this->lecturer->id, app(ClassCoverService::class)->teacherFor($class)?->id);
    }

    public function test_away_with_no_cover_gives_the_list_to_the_lab_manager(): void
    {
        Http::fake();
        $this->telegram($this->manager, '111');
        $class = $this->classNow();
        app(ClassCoverService::class)->takeLeave($class, now(), $this->lecturer);
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '111' && str_contains($request['text'], 'on leave'));
        $this->assertNull(app(ClassCoverService::class)->teacherFor($class));
        $this->fire();
        Livewire::actingAs($this->manager)->test('admin.roll-call-board')->assertSee('is on leave, no cover: the lab manager ticks this list');
        // Nobody to ask: no question goes out.
        $this->travel(30)->minutes();
        $this->assertSame(0, app(ClassCoverService::class)->checkTeachers());
    }

    public function test_a_lecturer_not_scanned_in_is_asked_then_the_lab_managers_are_told(): void
    {
        Http::fake();
        $this->telegram($this->lecturer, '333');
        $this->telegram($this->manager, '111');
        $class = $this->classNow(startedMinutesAgo: 10);
        $cover = app(ClassCoverService::class);

        $this->assertSame(0, $cover->checkTeachers());
        $this->travel(5)->minutes();
        $this->assertSame(1, $cover->checkTeachers());
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '333' && str_contains($request['text'], 'Are you there today?'));
        $this->assertSame(0, $cover->checkTeachers()); // asked once only
        Livewire::actingAs($this->lecturer)->test(MyClasses::class)->assertSee('Are you there today?')->assertSee('I am here, I forgot to scan');

        $this->travel(10)->minutes();
        $this->assertSame(1, $cover->checkTeachers());
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '111' && str_contains($request['text'], 'did not answer'));
        Livewire::actingAs($this->manager)->test(LabClasses::class)->assertSee('Lecturer not in, no answer');

        // The lecturer answers late: the question goes away.
        Livewire::actingAs($this->lecturer)->test(MyClasses::class)->call('here', $class->id)->assertSee('marked as taught by you')->assertDontSee('Are you there today?');
        Livewire::actingAs($this->manager)->test(LabClasses::class)->assertSee('Lecturer is here')->assertDontSee('Lecturer not in, no answer');
    }

    public function test_scanning_the_door_after_being_asked_also_answers_the_question(): void
    {
        Http::fake();
        $this->classNow(startedMinutesAgo: 20);
        $cover = app(ClassCoverService::class);
        $cover->checkTeachers();
        $this->travel(10)->minutes();
        $cover->checkTeachers();
        Livewire::actingAs($this->manager)->test(LabClasses::class)->assertSee('Lecturer not in, no answer');

        app(RoomSignInService::class)->signIn($this->room, 'phone-tan', 'Dr Tan', $this->lecturer);
        Livewire::actingAs($this->lecturer)->test(MyClasses::class)->assertDontSee('Are you there today?')->assertSee('you scanned in');
        Livewire::actingAs($this->manager)->test(LabClasses::class)->assertSee('Lecturer is here')->assertDontSee('Lecturer not in, no answer');
    }

    public function test_a_lecturer_who_scanned_in_is_never_asked(): void
    {
        Http::fake();
        $class = $this->classNow(startedMinutesAgo: 5);
        app(RoomSignInService::class)->signIn($this->room, 'phone-tan', 'Dr Tan', $this->lecturer);
        $this->travel(30)->minutes();
        $this->assertSame(0, app(ClassCoverService::class)->checkTeachers());
        $this->assertNull(ClassDay::query()->first());
        Http::assertNothingSent();
    }

    public function test_a_colleague_takes_over_at_the_door_only_while_the_lecturer_is_not_in(): void
    {
        Http::fake();
        $this->telegram($this->lecturer, '333');
        $class = $this->classNow();
        $token = DoorCode::query()->create(['area_id' => $this->room->id])->token;

        // A student never gets the choice.
        $this->actingAs($this->student)->get("/door/{$token}")->assertDontSee('I am covering');
        $this->actingAs($this->colleague)->get("/door/{$token}")->assertSee('Dr Tan has not signed in')->assertSee('I am covering CHM101 today');
        $this->actingAs($this->colleague)->post("/door/{$token}", ['cover' => $class->id])->assertRedirect();
        $this->assertSame($this->colleague->id, app(ClassCoverService::class)->teacherFor($class)?->id);
        $this->assertSame([$this->colleague->id], app(RoomSignInService::class)->attendance($class)->all());
        Http::assertSent(fn (Request $request) => $request['chat_id'] === '333' && str_contains($request['text'], 'Dr Lim is covering CHM101'));

        // Once someone teaches it, nobody else can take it at the door.
        $third = $this->person('Lecturer', ['admin.access'], 'Dr Wong', 'wong@school.test');
        $this->actingAs($third)->get("/door/{$token}")->assertDontSee('I am covering');
        $this->actingAs($third)->post("/door/{$token}", ['cover' => $class->id])->assertStatus(422);
    }

    private function classNow(int $startedMinutesAgo = 30): LabClass
    {
        $local = now()->timezone(config('app.operational_timezone'));
        $class = LabClass::query()->create([
            'name' => 'CHM101', 'area_id' => $this->room->id, 'lecturer_id' => $this->lecturer->id, 'weekday' => $local->isoWeekday(),
            'starts_at' => $local->copy()->subMinutes($startedMinutesAgo)->format('H:i:s'), 'ends_at' => $local->copy()->addMinutes(90)->format('H:i:s'), 'is_active' => true,
        ]);
        $class->students()->attach($this->student->id);

        return $class;
    }

    private function fire(): RollCall
    {
        $node = SensorNode::query()->create(['area_id' => $this->room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);

        return RollCall::query()->latest('id')->firstOrFail();
    }

    private function telegram(User $user, string $chatId): void
    {
        TelegramBotSetting::query()->firstOrCreate(['name' => 'Test bot'], ['bot_token' => 'test-token', 'default_chat_id' => '999', 'is_active' => true]);
        NotificationRecipient::query()->create(['user_id' => $user->id, 'display_name' => $user->full_name, 'telegram_chat_id' => $chatId, 'is_active' => true]);
    }

    /** @param list<string> $permissions */
    private function person(string $role, array $permissions, string $name, string $email, ?string $staffId = null): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => $role]);
        foreach ($permissions as $permission) {
            $role->permissions()->syncWithoutDetaching([Permission::query()->firstOrCreate(['name' => $permission])->id]);
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => $name, 'email' => $email, 'staff_id' => $staffId]);
    }
}
