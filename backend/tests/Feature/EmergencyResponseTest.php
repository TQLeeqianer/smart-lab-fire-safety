<?php

namespace Tests\Feature;

use App\Livewire\Admin\BuildingDigitalTwin;
use App\Livewire\Admin\FireAlarmBar;
use App\Livewire\Admin\MySafety;
use App\Livewire\Admin\MySettings;
use App\Livewire\Admin\RollCallBoard;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RollCall;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\AlertLifecycleService;
use App\Services\EmergencyResponseService;
use App\Services\FirefightingAdvice;
use App\Services\RollCallService;
use App\Services\VoiceCall\CallToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class EmergencyResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_alarm_rings_for_everyone_until_they_answer_and_i_am_safe_stops_it(): void
    {
        [, , $node] = $this->building();
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        Sanctum::actingAs($student);

        $this->getJson('/api/emergency/alarm')->assertOk()->assertJson(['active' => false, 'ringing' => false]);

        $this->alert($node);
        // A building with no assembly point gets one, so there is somewhere to say "I am safe".
        $this->assertSame('Fire assembly point', MusterPoint::query()->sole()->name);

        $alarm = $this->getJson('/api/emergency/alarm')->assertOk()
            ->assertJson(['active' => true, 'ringing' => true, 'my_status' => 'waiting', 'responder' => false])
            ->assertJsonPath('situation.room', 'Chemistry Lab')
            ->assertJsonPath('situation.muster_point', 'Fire assembly point');
        $this->assertSame([['code' => 'NODE-CHEM', 'area_id' => $node->area_id, 'room' => 'Chemistry Lab']], $alarm->json('beacons'));

        $this->postJson('/api/emergency/safe', ['latitude' => 1.5, 'longitude' => 103.6, 'accuracy_m' => 12])->assertOk()
            ->assertJson(['ringing' => false, 'my_status' => 'safe']);
        $checkIn = RollCall::query()->sole()->checkIns()->sole();
        $this->assertSame($student->id, $checkIn->user_id);
        $this->assertFalse($checkIn->needs_help);
        $this->assertSame(1.5, $checkIn->latitude);
    }

    public function test_a_roll_call_left_open_after_its_fire_was_closed_does_not_silence_the_next_fire(): void
    {
        [, , $node] = $this->building();
        Sanctum::actingAs($this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah'));

        $this->alert($node);
        $this->postJson('/api/emergency/safe', ['latitude' => 1.5, 'longitude' => 103.6, 'accuracy_m' => 12])->assertOk();
        // A second alert while the first is still open joins the headcount that is running.
        $this->alert($node);
        $first = RollCall::query()->sole();
        $this->getJson('/api/emergency/alarm')->assertJson(['ringing' => false, 'my_status' => 'safe']);

        // The fire is closed, but nobody pressed End roll call.
        AlertEvent::query()->update(['alert_status' => 'Resolved', 'resolved_at' => now()]);
        $this->assertNull($first->fresh()->ended_at);
        $this->alert($node);

        $this->assertNotNull($first->fresh()->ended_at);
        $this->assertSame(1, $first->checkIns()->count());
        $this->assertSame(1, RollCall::query()->whereNull('ended_at')->count());
        $this->getJson('/api/emergency/alarm')->assertJson(['active' => true, 'ringing' => true, 'my_status' => 'waiting']);
    }

    public function test_closing_the_last_fire_alert_ends_its_roll_call_unless_someone_still_needs_help(): void
    {
        [, , $node] = $this->building();
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $manager = $this->person('Lab Manager', ['admin.access', 'alert.acknowledge', 'alert.resolve'], 'Puan Rosnah');
        $lifecycle = app(AlertLifecycleService::class);
        $close = function (AlertEvent $alert) use ($lifecycle, $manager): void {
            $lifecycle->resolve($lifecycle->acknowledge($alert, $manager, null), $manager, 'Resolved', 'Fire is out.');
        };

        // Two alerts for one fire: the headcount runs until the last one is closed.
        [$first, $second] = [$this->alert($node), $this->alert($node)];
        $close($first);
        $this->assertNull(RollCall::query()->sole()->ended_at);
        $close($second);
        $this->assertNotNull(RollCall::query()->sole()->ended_at);
        $this->assertSame($manager->id, RollCall::query()->sole()->ended_by);

        // Someone asked for help and nobody has found them yet, so the board stays.
        $third = $this->alert($node);
        app(EmergencyResponseService::class)->askForHelp($student, null, $node->area_id);
        $close($third);
        $this->assertNull(RollCall::query()->latest('id')->first()->ended_at);
        // The next fire still rings for everyone.
        $this->alert($node);
        $this->assertSame(1, RollCall::query()->whereNull('ended_at')->count());
        Sanctum::actingAs($student);
        $this->getJson('/api/emergency/alarm')->assertJson(['ringing' => true]);

        // A headcount started by hand is ended by hand.
        RollCall::query()->update(['ended_at' => now(), 'alert_event_id' => null]);
        $manual = app(RollCallService::class)->start(MusterPoint::query()->sole(), $manager);
        $close($this->alert($node));
        $this->assertNull($manual->fresh()->ended_at);
    }

    public function test_a_closed_assembly_point_sends_everyone_to_the_backup_and_back(): void
    {
        [$building, , $node] = $this->building();
        $manager = $this->person('Lab Manager', ['admin.access', 'settings.manage', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Pn Rosmah');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');

        // Set up on the building page, with the main point and a backup.
        Livewire::actingAs($manager)->test(BuildingDigitalTwin::class, ['building' => $building])
            ->set('assemblyPointName', 'Car park A')->set('assemblyPointLocation', '1.533161, 103.679852')
            ->set('backupPointName', 'Car park A')->call('saveAssemblyPoint')
            ->assertHasErrors(['backupPointName' => 'different'])
            ->set('backupPointName', '')->set('backupPointLocation', '1.5342, 103.681')->call('saveAssemblyPoint')
            ->assertHasErrors('backupPointName')
            ->set('backupPointName', 'Field behind Block C')->call('saveAssemblyPoint')
            ->assertHasNoErrors()->assertSee('Backup: Field behind Block C');
        $point = MusterPoint::query()->sole();
        $this->assertSame(1.5342, $point->backup_latitude);

        $this->alert($node);
        $call = RollCall::query()->sole();
        Sanctum::actingAs($student);
        $this->getJson('/api/emergency/alarm')->assertJsonPath('situation.muster_point', 'Car park A')->assertJsonPath('situation.muster_changed', null);

        // Car park A is blocked: one button on Roll call sends everyone to the backup.
        Livewire::actingAs($manager)->test(RollCallBoard::class)
            ->assertSee('Send everyone to Field behind Block C')
            ->call('moveToBackup', $call->id)
            ->assertSee('Everyone was sent to Field behind Block C.');
        $this->getJson('/api/emergency/alarm')->assertJsonPath('situation.muster_point', 'Field behind Block C')
            ->assertJsonPath('situation.muster_notice.title', 'ASSEMBLY POINT CHANGED')
            ->assertJsonPath('situation.muster_notice.button', 'OK, I will go to Field behind Block C')
            ->assertJsonPath('situation.muster_changed', 'Assembly point changed: Car park A cannot be used. Go to Field behind Block C instead.');
        Livewire::actingAs($student)->test(MySafety::class)->assertSee('Car park A cannot be used. Go to Field behind Block C instead.');
        // "I am safe" is now backed up at the backup point, not the closed one.
        $call->refresh();
        $this->assertTrue($call->atAssembly(1.5342, 103.681, 10));
        $this->assertFalse($call->atAssembly(1.533161, 103.679852, 10));
        // Someone who scans the QR at the closed point is told where to go.
        $this->get('/muster/'.$point->token)->assertSee('This assembly point cannot be used now. Go to Field behind Block C.', false);

        // Car park A is clear again.
        Livewire::actingAs($manager)->test(RollCallBoard::class)->call('moveToBackup', $call->id, true);
        $this->getJson('/api/emergency/alarm')->assertJsonPath('situation.muster_point', 'Car park A')->assertJsonPath('situation.muster_changed', null);
    }

    public function test_the_alarm_speaks_the_students_language_with_a_picture_for_each_step(): void
    {
        [$building, , $node] = $this->building();
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Wei Ling');
        Sanctum::actingAs($student);

        // No choice yet: the phone's language decides.
        $this->getJson('/api/emergency/alarm', ['Accept-Language' => 'zh-CN,zh;q=0.9'])
            ->assertJsonPath('language', 'zh')->assertJsonPath('labels.no_alarm', '现在没有火警');
        $this->getJson('/api/emergency/alarm', ['Accept-Language' => 'ms-MY'])->assertJsonPath('language', 'ms');
        $this->getJson('/api/emergency/alarm')->assertJsonPath('language', 'en');

        $this->alert($node);
        $this->postJson('/api/emergency/help')->assertCreated();
        $this->postJson('/api/emergency/help/answers', ['answers' => ['breathing' => true]]);
        // Picked on the alarm screen and remembered, whatever the phone says.
        $alarm = $this->postJson('/api/emergency/language', ['language' => 'ms'], ['Accept-Language' => 'zh-CN'])->assertOk()
            ->assertJsonPath('language', 'ms')
            ->assertJsonPath('labels.i_am_safe', 'Saya selamat')
            ->assertJsonPath('questions.trapped', 'Adakah anda terperangkap?')
            ->assertJsonPath('situation.type_label', 'Api dikesan');
        $this->assertSame('ms', $student->refresh()->language);
        $this->assertSame('crawl', $alarm->json('steps.0.icon'));
        $this->assertStringEndsWith('/images/safety/crawl.svg', $alarm->json('steps.0.image'));
        $this->assertStringStartsWith('Merangkak', $alarm->json('steps.0.text'));
        $this->assertFileExists(public_path('images/safety/crawl.svg'));
        foreach (array_column($alarm->json('steps'), 'icon') as $icon) {
            $this->assertFileExists(public_path('images/safety/'.$icon.'.svg'));
            $this->assertFileExists(base_path('../mobile/assets/safety/'.$icon.'.png'));
        }
        $this->postJson('/api/emergency/language', ['language' => 'fr'])->assertUnprocessable();

        // The web page switches too.
        Livewire::actingAs($student)->test(MySettings::class)->call('setLanguage', 'zh')->assertSee('我的资料');
        Livewire::actingAs($student->refresh())->test(MySafety::class)
            ->assertSee('现在要做什么')->assertSee('趴下，用手和膝盖爬行');
    }

    public function test_every_language_has_every_word(): void
    {
        $english = require lang_path('en/safety.php');
        foreach (['ms', 'zh'] as $code) {
            $other = require lang_path($code.'/safety.php');
            foreach ($english as $group => $words) {
                $this->assertSame(array_keys($words), array_keys($other[$group]), "$code is missing words in $group");
            }
        }
    }

    public function test_the_steps_for_someone_waiting_for_help_follow_their_answers_and_the_room(): void
    {
        $plain = EmergencyResponseService::guidance([], 'Flame Detected');
        $this->assertStringStartsWith('Before opening a door', $plain[0]);
        $this->assertSame('If your clothes catch fire: stop, drop to the floor and roll.', end($plain));

        // Hard to breathe comes first of all: get low, cover the face.
        $smoke = EmergencyResponseService::guidance(['breathing' => true, 'trapped' => true, 'injured' => true], 'Flame Detected', chemicals: true);
        $this->assertStringStartsWith('Get down on your hands and knees', $smoke[0]);
        $this->assertStringStartsWith('Cover your nose and mouth', $smoke[1]);
        $this->assertStringStartsWith('Shut the door', $smoke[2]);
        $this->assertContains('If you are bleeding, press a clean cloth hard on the wound.', $smoke);
        $this->assertContains('Keep away from chemical shelves and gas cylinders. Do not throw water on burning chemicals.', $smoke);

        // A smoke alarm means smoke, even before they answer.
        $this->assertStringStartsWith('Get down on your hands and knees', EmergencyResponseService::guidance([], 'High Smoke Level')[0]);
    }

    public function test_a_call_for_help_reaches_everyone_can_be_taken_back_and_is_raised_again_when_unanswered(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        [$building, $room, $node] = $this->building();
        $lab = Area::query()->create(['building_id' => $building->id, 'code' => 'PHY', 'name' => 'Physics Lab', 'area_type' => 'Laboratory', 'floor' => '2']);
        TelegramBotSetting::query()->create(['name' => 'SafeLab', 'bot_token' => '123:abc', 'default_chat_id' => '-100group', 'is_active' => true]);
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $student->update(['phone_number' => '012-555 0101']);
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $other = $this->person('Student', ['admin.access', 'safety.respond'], 'Ravi Kumar');
        RoomPresence::query()->create(['area_id' => $lab->id, 'user_id' => $student->id, 'device' => 'phone-1', 'name' => 'Siti Aminah', 'signed_in_at' => now()]);
        $this->alert($node);

        Sanctum::actingAs($student);
        $this->postJson('/api/emergency/help', ['latitude' => 1.55, 'longitude' => 103.64, 'accuracy_m' => 25])->assertCreated()
            ->assertJson(['my_status' => 'help', 'ringing' => false])
            // The room comes from the lab door the student signed in at.
            ->assertJsonPath('my_help.room', 'Physics Lab')
            ->assertJsonPath('my_help.floor', '2');
        Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage') && $request['chat_id'] === '-100group'
            && str_contains($request['text'], 'SOMEONE NEEDS HELP') && str_contains($request['text'], 'Physics Lab, floor 2')
            && str_contains($request['text'], 'maps.google.com/?q=1.55,103.64'));

        // A lecturer sees who and where; another student is only told to stay out.
        Sanctum::actingAs($lecturer);
        $this->getJson('/api/emergency/alarm')->assertJsonPath('help_requests.0.name', 'Siti Aminah')
            ->assertJsonPath('help_requests.0.phone', '012-555 0101')->assertJsonPath('responder', true);
        Sanctum::actingAs($other);
        $this->getJson('/api/emergency/alarm')->assertJsonPath('help_requests.0.room', 'Physics Lab')
            ->assertJsonMissingPath('help_requests.0.name')->assertJsonPath('stay_out', 'Someone needs help inside. Do not go back in. Tell the staff at the assembly point where they are.');

        // The bot's questions, answered with one tap each.
        Sanctum::actingAs($student);
        $this->postJson('/api/emergency/help/answers', ['answers' => ['trapped' => true, 'injured' => false]])->assertOk()
            ->assertJsonPath('my_help.answers.trapped', true);
        Http::assertSent(fn ($request) => str_contains((string) $request['text'], 'Are you trapped? YES'));

        // Pressed by mistake: everyone sees it taken back, and the alarm rings again until a real answer.
        $this->postJson('/api/emergency/help/cancel')->assertOk()->assertJson(['my_status' => 'waiting', 'ringing' => true]);
        Http::assertSent(fn ($request) => str_contains((string) $request['text'], 'Taken back'));
        $this->assertSame([], app(EmergencyResponseService::class)->alarmFor($lecturer)['help_requests']);

        // A new call nobody follows up is raised again after a minute.
        $this->postJson('/api/emergency/help')->assertCreated();
        $this->assertSame(0, app(EmergencyResponseService::class)->escalateDue());
        $this->travel(61)->seconds();
        $this->assertSame(1, app(EmergencyResponseService::class)->escalateDue());
        Http::assertSent(fn ($request) => str_contains((string) $request['text'], 'NO REPLY'));
        $this->assertSame(0, app(EmergencyResponseService::class)->escalateDue(), 'not again straight away');
    }

    public function test_the_lecturer_ticks_off_the_class_and_sees_whose_answer_does_not_fit(): void
    {
        $this->travelTo(now(config('app.operational_timezone'))->startOfWeek()->setTime(10, 0));
        [$building, $room, $node] = $this->building();
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $said = $this->person('Student', ['admin.access', 'safety.respond'], 'Aisyah');
        $quiet = $this->person('Student', ['admin.access', 'safety.respond'], 'Ben');
        $liar = $this->person('Student', ['admin.access', 'safety.respond'], 'Chong');
        $class = LabClass::query()->create(['name' => 'CHM101 Organic Lab', 'area_id' => $room->id, 'lecturer_id' => $lecturer->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '11:00']);
        $class->students()->attach([$said->id, $quiet->id, $liar->id]);
        LabClass::query()->create(['name' => 'Evening class', 'area_id' => $room->id, 'lecturer_id' => $lecturer->id, 'weekday' => 1, 'starts_at' => '18:00', 'ends_at' => '20:00']);
        MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A', 'latitude' => 1.5, 'longitude' => 103.6, 'radius_m' => 60]);
        $this->alert($node);
        $call = RollCall::query()->sole();

        Sanctum::actingAs($said);
        $this->postJson('/api/emergency/safe')->assertOk();
        Sanctum::actingAs($liar);
        $this->postJson('/api/emergency/safe')->assertOk();
        // ... but the phone still hears the lab's beacon afterwards.
        $this->travel(5)->seconds();
        $this->getJson('/api/emergency/alarm?heard_area_id='.$room->id)->assertOk();
        // Ben never pressed, but his phone is at the assembly point.
        Sanctum::actingAs($quiet);
        $this->getJson('/api/emergency/alarm?latitude=1.50005&longitude=103.60005&accuracy_m=10')->assertJson(['ringing' => true]);

        Sanctum::actingAs($lecturer);
        $board = $this->getJson('/api/roll-calls')->assertOk()->json('buildings.0.running');
        $this->assertCount(1, $board['classes'], 'only the class in session now');
        $states = collect($board['classes'][0]['students'])->pluck('state', 'name')->all();
        $this->assertSame(['Aisyah' => 'said_safe', 'Ben' => 'maybe_here', 'Chong' => 'mismatch'], $states);
        $this->assertTrue($board['classes'][0]['mine']);

        // Ticks count more than a student's own word; "whole class here" ticks the rest.
        $this->postJson("/api/roll-calls/{$call->id}/people/{$said->id}/confirm")->assertOk();
        $this->postJson("/api/roll-calls/{$call->id}/classes/{$class->id}/confirm")->assertOk();
        $states = collect($this->getJson('/api/roll-calls')->json('buildings.0.running.classes.0.students'))->pluck('state', 'name')->all();
        $this->assertSame(['Aisyah' => 'confirmed', 'Ben' => 'confirmed', 'Chong' => 'confirmed'], $states);
        // A tick by mistake can be undone; a tick that was Ben's only answer goes with it.
        $this->deleteJson("/api/roll-calls/{$call->id}/people/{$quiet->id}/confirm")->assertOk();
        $this->assertSame('maybe_here', collect($this->getJson('/api/roll-calls')->json('buildings.0.running.classes.0.students'))->firstWhere('name', 'Ben')['state']);

        // Students cannot tick anyone off.
        Sanctum::actingAs($said);
        $this->postJson("/api/roll-calls/{$call->id}/people/{$quiet->id}/confirm")->assertForbidden();
    }

    public function test_the_fire_brigade_hears_where_the_person_needing_help_is_and_what_the_room_holds(): void
    {
        [$building, $room, $node] = $this->building();
        $type = AssetType::query()->create(['type_code' => 'CAB', 'name' => 'Storage cabinet', 'category' => 'Furniture']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'Cabinet A', 'asset_type' => 'Storage cabinet', 'location' => 'Chemistry Lab', 'estimated_value' => 500, 'asset_status' => 'Active', 'contents' => 'Sodium metal 500 g, Ethanol 4 L']);
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $alert = $this->alert($node);

        Sanctum::actingAs($student);
        $this->postJson('/api/emergency/help', ['area_id' => $room->id])->assertCreated();
        $this->postJson('/api/emergency/help/answers', ['answers' => ['trapped' => true]])->assertOk();

        $reply = $this->post('/api/call/turn', ['t' => CallToken::brigade($alert->id)->sign(), 'start' => '1'], ['Accept' => 'application/json'])->assertOk()->json('reply');
        $this->assertStringContainsString('Siti Aminah needs help in Chemistry Lab, floor 1. They are trapped.', $reply);
        // What the cabinet holds decides the fire: sodium is a burning-metal fire, so no water.
        $this->assertStringContainsString('Do not use water.', $reply);
        $this->assertStringContainsString('Cabinet A: Sodium metal 500 g, Ethanol 4 L', implode(' ', app(FirefightingAdvice::class)->for(FirefightingAdvice::itemsFrom(Asset::query()->with('assetType')->get()))['hazards'][0]['items']));

        $this->get(URL::signedRoute('fire-brigade.show', $building, absolute: false))->assertOk()
            ->assertSee('Needs rescue')->assertSee('Siti Aminah')->assertSee('TRAPPED');
    }

    public function test_the_web_roll_call_board_lists_the_class_and_ticks_it_off(): void
    {
        $this->travelTo(now(config('app.operational_timezone'))->startOfWeek()->setTime(10, 0));
        [, $room, $node] = $this->building();
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $students = collect(['Aisyah', 'Ben'])->map(fn ($name) => $this->person('Student', ['admin.access', 'safety.respond'], $name));
        $class = LabClass::query()->create(['name' => 'CHM101 Organic Lab', 'area_id' => $room->id, 'lecturer_id' => $lecturer->id, 'weekday' => 1, 'starts_at' => '09:00', 'ends_at' => '11:00']);
        $class->students()->attach($students->pluck('id'));
        $this->alert($node);
        $call = RollCall::query()->sole();

        $page = Livewire::actingAs($lecturer)->test('admin.roll-call-board')
            ->assertSee('CHM101 Organic Lab')->assertSee('0/2 seen')->assertSee('No answer')
            ->call('tick', $call->id, $students[0]->id)->assertSee('1/2 seen')
            ->call('tick', $call->id, $students[0]->id)->assertSee('0/2 seen')
            ->call('tickClass', $call->id, $class->id)->assertSee('CHM101 Organic Lab: 2 ticked.')->assertSee('2/2 seen');
        $this->assertSame(2, $call->checkIns()->whereNotNull('confirmed_at')->count());
    }

    public function test_a_lecturers_page_opens_the_full_alarm_once_and_leads_on_to_the_roll_call(): void
    {
        [, , $node] = $this->building();
        $permissions = ['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge', 'safety.respond'];
        $lecturer = $this->person('Lecturer', $permissions, 'Dr Lim');
        $manager = $this->person('Lab Manager', $permissions, 'Puan Rosnah');
        $this->actingAs($lecturer);
        Livewire::test(FireAlarmBar::class)->call('check')->assertNoRedirect();

        $this->alert($node);
        Livewire::test(FireAlarmBar::class)->call('check')->assertRedirect(route('admin.my-safety'));
        // Only once for this alarm: the bar stays on the other pages.
        Livewire::test(FireAlarmBar::class)->call('check')->assertNoRedirect()->assertSee('fire-alarm-bar');
        Livewire::test(MySafety::class)->assertSee('Fire alarm. Are you safe?')->assertDontSee(route('admin.roll-call'))
            ->call('safe', demo: true)->assertRedirect(route('admin.roll-call'));
        Livewire::test(MySafety::class)->assertSee('You are safe')->assertSee(route('admin.roll-call'));

        // The lab manager keeps Home in front of them.
        session()->forget('alarm_opened_for');
        $this->actingAs($manager);
        Livewire::test(FireAlarmBar::class)->call('check')->assertNoRedirect()->assertSee('fire-alarm-bar');
    }

    public function test_a_student_answers_the_alarm_on_the_web_page(): void
    {
        Http::fake();
        [, $room, $node] = $this->building();
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $page = Livewire::actingAs($student)->test('admin.my-safety')->assertSee('No fire alarm now');
        $this->alert($node);

        $page->call('$refresh')->assertSee('Fire alarm. Are you safe?')->assertSee('I need help')
            ->call('askHelp')->set('helpRoomId', $room->id)->call('help')->assertSee('Help is coming')->assertSee('Are you trapped?')
            ->call('answer', 'trapped', true)
            ->call('cancelHelp')->assertSee('Fire alarm. Are you safe?')
            ->call('safe')->assertSee('You are safe');
        $checkIn = RollCall::query()->sole()->checkIns()->sole();
        $this->assertFalse($checkIn->needs_help);
    }

    public function test_a_student_sees_no_equipment_values_or_alerts(): void
    {
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        Sanctum::actingAs($student);

        $this->getJson('/api/assets')->assertForbidden();
        $this->getJson('/api/alerts')->assertForbidden();
        $this->getJson('/api/roll-calls')->assertForbidden();
    }

    private function building(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'floor' => '1']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$building, $room, $node];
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
