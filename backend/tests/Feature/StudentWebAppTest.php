<?php

namespace Tests\Feature;

use App\Livewire\Admin\MyClasses;
use App\Livewire\Admin\MySafety;
use App\Models\Area;
use App\Models\Building;
use App\Models\ClassDay;
use App\Models\DutyRoster;
use App\Models\LabClass;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\User;
use App\Services\RollCallService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * iPhone users have no SafeLab app, so the web page is the app: it goes on the home screen, shows the student's week,
 * and the duty roster keeps filling itself from the class timetable so every day has people on duty to test with.
 */
class StudentWebAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Tuesday 2:00 PM in the lab's own time zone.
        $this->travelTo(now()->timezone(config('app.operational_timezone'))->next('Tuesday')->setTime(14, 0));
    }

    public function test_the_student_page_lists_their_week_and_marks_the_class_running_now(): void
    {
        $room = $this->room();
        $lecturer = $this->person('Lecturer', ['admin.access', 'safety.respond'], 'Dr Tan');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Lee Tong Qing');
        $this->lesson('BTIS3204 Final Year Project II', $room, $lecturer, 2, '13:00', '15:00')->students()->attach($student);
        $this->lesson('BTSE2153 Software Evolution', $room, $lecturer, 3, '09:00', '12:00')->students()->attach($student);
        $this->lesson('Someone else\'s class', $room, $lecturer, 2, '13:00', '15:00');

        Livewire::actingAs($student)->test(MySafety::class)
            ->assertSee('My classes, next 7 days')
            ->assertSeeInOrder(['Tue', 'BTIS3204 Final Year Project II', '13:00–15:00', 'Chemistry Lab', 'Science Block', 'Now', 'Wed', 'BTSE2153 Software Evolution'])
            ->assertDontSee('Someone else')
            ->assertSeeHtml('my-safety__class is-today is-now');

        $newcomer = $this->person('Student', ['admin.access', 'safety.respond'], 'New Student');
        Livewire::actingAs($newcomer)->test(MySafety::class)->assertSee('You are not in any class yet');
    }

    public function test_the_page_can_go_on_a_home_screen_and_opens_straight_to_the_signed_in_page(): void
    {
        $this->get(route('admin.login'))->assertOk()
            ->assertSee('manifest.webmanifest', false)->assertSee('apple-touch-icon', false)->assertSee('apple-mobile-web-app-capable', false);
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('/admin/login', $manifest['start_url']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }

        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Lee Tong Qing');
        $this->actingAs($student)->get(route('admin.login'))->assertRedirect(route($student->adminHomeRoute()));
        $this->actingAs($student)->get(route('admin.my-safety'))->assertOk()->assertSee('manifest.webmanifest', false);
    }

    public function test_the_roster_fills_the_coming_week_from_the_timetable_once_and_respects_changes(): void
    {
        $room = $this->room();
        $lecturer = $this->person('Lecturer', ['admin.access'], 'Dr Tan');
        $cover = $this->person('Lecturer', ['admin.access'], 'Dr Lim');
        $this->lesson('Morning', $room, $lecturer, 2, '08:00', '11:00');      // today, already over
        $this->lesson('Afternoon', $room, $lecturer, 2, '13:00', '15:00');    // today, running
        $wednesday = $this->lesson('Wednesday', $room, $lecturer, 3, '09:00', '12:00');
        $thursday = $this->lesson('Thursday', $room, $lecturer, 4, '13:00', '16:00');
        $this->lesson('Off', $room, $lecturer, 5, '09:00', '10:00')->update(['is_active' => false]);
        $tomorrow = now(config('app.operational_timezone'))->addDay()->toDateString();
        $dayAfter = now(config('app.operational_timezone'))->addDays(2)->toDateString();
        ClassDay::query()->create(['lab_class_id' => $wednesday->id, 'date' => $tomorrow, 'status' => 'leave']);
        ClassDay::query()->create(['lab_class_id' => $thursday->id, 'date' => $dayAfter, 'status' => 'covered', 'substitute_id' => $cover->id]);

        $this->artisan('roster:fill-from-classes')->expectsOutputToContain('Added 2 duty shift(s)')->assertSuccessful();

        $shifts = DutyRoster::query()->orderBy('shift_date')->get();
        $this->assertSame([[$lecturer->id, '13:00'], [$cover->id, '13:00']], $shifts->map(fn (DutyRoster $shift) => [$shift->user_id, substr((string) $shift->start_time, 0, 5)])->all());
        $this->assertSame($room->building_id, $shifts->first()->building_id);
        $this->assertSame('Scheduled', $shifts->first()->roster_status);
        // The running class puts its lecturer on duty now, so a fire's roll call expects them.
        $this->assertSame([$lecturer->id], DutyRoster::query()->onDutyAt()->pluck('user_id')->all());

        // Running again adds nothing, and a shift someone cancelled is not brought back.
        $shifts->first()->update(['roster_status' => 'Inactive']);
        $this->artisan('roster:fill-from-classes')->expectsOutputToContain('Added 0 duty shift(s)')->assertSuccessful();

        // A week on: Tuesday afternoon, Wednesday (the lecturer is back from leave) and Thursday.
        $this->travel(7)->days();
        $this->artisan('roster:fill-from-classes', ['--days' => 3])->expectsOutputToContain('Added 3 duty shift(s)')->assertSuccessful();
    }

    public function test_a_lecturer_moves_one_week_of_a_class_and_the_fire_list_roster_and_student_page_follow(): void
    {
        $room = $this->room();
        $lecturer = $this->person('Lecturer', ['admin.access', 'safety.respond'], 'Dr Tan');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Lee Tong Qing');
        $class = $this->lesson('BTIS3204 Final Year Project II', $room, $lecturer, 2, '13:00', '15:00');
        $class->students()->attach($student);
        $today = now(config('app.operational_timezone'))->toDateString();
        $thursday = now(config('app.operational_timezone'))->addDays(2)->toDateString();
        $this->assertSame([$class->id], LabClass::query()->inSession()->pluck('id')->all());

        // Wrong moves are refused with a reason.
        Livewire::actingAs($lecturer)->test(MyClasses::class)
            ->call('startMove', $class->id, $today)->assertSet('moveStart', '13:00')
            ->set('moveTo', now(config('app.operational_timezone'))->addDays(7)->toDateString())->call('saveMove')
            ->assertSee('already runs on')
            ->set('moveTo', $thursday)->set('moveStart', '12:00')->set('moveEnd', '10:00')->call('saveMove')
            ->assertSee('The class must end after it starts');

        // Today's class goes to Thursday 10:00 to 12:00.
        Livewire::actingAs($lecturer)->test(MyClasses::class)
            ->call('startMove', $class->id, $today)->set('moveTo', $thursday)->set('moveStart', '10:00')->set('moveEnd', '12:00')->call('saveMove')
            ->assertHasNoErrors()->assertSee('Moved. BTIS3204 Final Year Project II is on')
            ->assertSee('moved to')->assertSee('moved here from')->assertSee('Undo move');
        $this->assertSame([], LabClass::query()->inSession()->pluck('id')->all());
        Livewire::actingAs($student)->test(MySafety::class)
            ->assertSee('Moved to '.now(config('app.operational_timezone'))->addDays(2)->format('j/n'))
            ->assertSeeInOrder(['Thu', 'BTIS3204 Final Year Project II', '10:00–12:00', 'Moved here from'])
            ->assertDontSeeHtml('is-now');
        $this->artisan('roster:fill-from-classes')->expectsOutputToContain('Added 1 duty shift(s)');
        $this->assertSame([$thursday, '10:00'], [DutyRoster::query()->first()->shift_date->toDateString(), substr((string) DutyRoster::query()->first()->start_time, 0, 5)]);

        // On Thursday at 11:00 the class is in session, so a fire's roll call lists its students.
        $this->travelTo(now(config('app.operational_timezone'))->addDays(2)->setTime(11, 0));
        $this->assertSame([$class->id], LabClass::query()->inSession()->pluck('id')->all());
        $point = app(RollCallService::class)->setUp($room->building()->first(), 'Car Park A');
        $call = app(RollCallService::class)->start($point, $lecturer);
        $this->assertSame(['Lee Tong Qing'], collect(app(RollCallService::class)->board($call)['classes'][0]['students'])->pluck('user.full_name')->all());
        app(RollCallService::class)->end($call, $lecturer);

        // Undo puts it back on Tuesday.
        $this->travel(-2)->days();
        Livewire::actingAs($lecturer)->test(MyClasses::class)->call('undoMove', $class->id, $today)->assertSee('Back to normal');
        $this->assertSame(0, ClassDay::query()->count());
    }

    private function room(): Area
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);

        return Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'floor' => '1']);
    }

    private function lesson(string $name, Area $room, User $lecturer, int $weekday, string $start, string $end): LabClass
    {
        return LabClass::query()->create(['name' => $name, 'area_id' => $room->id, 'lecturer_id' => $lecturer->id, 'weekday' => $weekday, 'starts_at' => $start.':00', 'ends_at' => $end.':00', 'is_active' => true]);
    }

    /** @param list<string> $permissions */
    private function person(string $role, array $permissions, string $name): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => $role]);
        $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => $name]);
    }
}
