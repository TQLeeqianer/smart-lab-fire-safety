<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\DoorCode;
use App\Models\LabClass;
use App\Models\MusterPoint;
use App\Models\Permission;
use App\Models\Role;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\User;
use App\Support\PublicAddress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class DoorCheckInTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_student_scans_in_is_asked_before_leaving_and_sees_only_their_own_records(): void
    {
        [, $room] = $this->building();
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $student = $this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah');
        $class = $this->classNow($room, $lecturer, [$student]);
        RoomPresence::query()->create(['area_id' => $room->id, 'user_id' => $lecturer->id, 'name' => 'Dr Tan', 'signed_in_at' => now()->subYear(), 'signed_out_at' => now()->subYear()]);
        $token = DoorCode::query()->create(['area_id' => $room->id])->token;

        $this->actingAs($student)->get(route('admin.my-safety'))->assertOk()->assertSee('Scan door QR code');

        // A sign printed with an address from before the last restart still works: only its token counts.
        $page = Livewire::test('admin.door-check-in')->assertSee('No records yet')
            ->call('scan', 'https://old-address.trycloudflare.com/door/'.$token, 1.56, 103.64, 12)
            ->assertSee('Signed in to Chemistry Lab. You are marked present for CHM101.')
            ->assertSee('You are signed in to Chemistry Lab')
            ->assertDontSee(now()->subYear()->local()->format('j/n/Y'));
        $presence = RoomPresence::query()->where('user_id', $student->id)->sole();
        $this->assertSame([$room->id, $class->id, 1.56, 12], [$presence->area_id, $presence->lab_class_id, $presence->latitude, $presence->accuracy_m]);

        // Scanning the same door again never signs out by itself.
        $page->call('scan', url('/door/'.$token))->assertSee('Are you leaving the lab?');
        $this->assertNull($presence->fresh()->signed_out_at);
        $page->call('leave')->assertSee('Signed out of Chemistry Lab.');
        $this->assertNotNull($presence->fresh()->signed_out_at);
        $this->assertSame(1, RoomPresence::query()->where('user_id', $student->id)->count());
    }

    public function test_door_signs_printed_on_the_server_computer_use_its_own_wifi_address_even_when_the_tunnel_answers(): void
    {
        [$building] = $this->building();
        config(['app.url' => 'https://old-address.trycloudflare.com']);
        Http::fake(['*' => Http::response('ok')]);
        $this->actingAs($this->person('Lecturer', ['admin.access', 'alert.view'], 'Dr Tan'));

        $page = $this->get('http://localhost/admin/roll-call/'.$building->id.'/door-codes')->assertOk();
        ($ip = PublicAddress::lanIp())
            ? $page->assertSee('http://'.$ip.'/door/')->assertDontSee('trycloudflare.com')
            : $page->assertSee('https://old-address.trycloudflare.com/door/');
    }

    public function test_other_codes_and_a_building_on_alarm_are_refused(): void
    {
        [$building, $room, $node] = $this->building();
        $this->actingAs($this->person('Student', ['admin.access', 'safety.respond'], 'Siti Aminah'));
        $token = DoorCode::query()->create(['area_id' => $room->id])->token;

        foreach (['hello', 'https://example.com/door/'.str_repeat('x', 24), 'https://example.com/?next=/door/'] as $text) {
            Livewire::test('admin.door-check-in')->call('scan', $text)->assertSee('This is not a SafeLab door QR code.');
        }

        MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        Livewire::test('admin.door-check-in')->call('scan', url('/door/'.$token))->assertSee('Do not go in.');
        $this->assertSame(0, RoomPresence::query()->count());
    }

    public function test_a_lecturer_scans_from_my_classes_and_covering_is_still_their_choice(): void
    {
        [, $room] = $this->building();
        $permissions = ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'];
        $teacher = $this->person('Lecturer', $permissions, 'Dr Tan');
        $colleague = $this->person('Lecturer', $permissions, 'Dr Lim');
        $class = $this->classNow($room, $teacher, []);
        $token = DoorCode::query()->create(['area_id' => $room->id])->token;

        $this->actingAs($colleague)->get(route('admin.my-classes'))->assertOk()->assertSee('Scan door QR code');
        Livewire::test('admin.door-check-in')->call('scan', url('/door/'.$token))->assertRedirect(route('door.show', $token));
        $this->assertSame(0, RoomPresence::query()->count());
        $this->get(route('door.show', $token))->assertSee('I am covering CHM101 today')->assertSee('Back to SafeLab');

        $this->actingAs($teacher);
        Livewire::test('admin.door-check-in')->call('scan', url('/door/'.$token))->assertSee('Signed in to Chemistry Lab');
        $this->assertSame($class->id, RoomPresence::query()->sole()->lab_class_id);
    }

    public function test_my_classes_shows_who_came_who_is_missing_and_who_left(): void
    {
        [, $room] = $this->building();
        $lecturer = $this->person('Lecturer', ['admin.access', 'alert.view', 'alert.acknowledge', 'safety.respond'], 'Dr Tan');
        $students = array_map(fn (string $name) => $this->person('Student', ['admin.access', 'safety.respond'], $name), ['Aina Zahra', 'Ben Lim', 'Chong Wei']);
        $class = $this->classNow($room, $lecturer, $students);
        $scan = fn (User $student, array $more = []) => RoomPresence::query()->create(['area_id' => $room->id, 'user_id' => $student->id, 'lab_class_id' => $class->id, 'name' => $student->full_name, 'signed_in_at' => now(), ...$more]);
        // Last week's scan does not count for today.
        $scan($students[2], ['signed_in_at' => now()->subWeek(), 'signed_out_at' => now()->subWeek()]);
        $scan($students[0]);
        $scan($students[1], ['signed_out_at' => now(), 'signed_out_by' => 'door']);

        $page = Livewire::actingAs($lecturer)->test('admin.my-classes')
            ->assertSee('2 of 3 students scanned in')->assertSee('Not here yet (1)')->assertSee('Chong Wei')
            ->assertSee('Left the lab: Ben Lim')->assertSee('wire:poll.10s', false);
        $scan($students[2]);
        $page->call('$refresh')->assertSee('3 of 3 students scanned in. Everyone came.')->assertDontSee('Not here yet');

        // Being signed out because the class ended is not leaving early, and the final count stays on the page.
        RoomPresence::query()->whereNull('signed_out_at')->update(['signed_out_at' => now(), 'signed_out_by' => 'class_ended']);
        $this->travelTo(now()->timezone(config('app.operational_timezone'))->setTime(11, 30));
        $page->call('$refresh')->assertSee('3 of 3')->assertSee('Left the lab: Ben Lim')->assertDontSee('wire:poll.10s', false);

        // Long before the class there is nothing to count.
        $this->travelTo(now()->timezone(config('app.operational_timezone'))->setTime(8, 0));
        $page->call('$refresh')->assertDontSee('students scanned in');
    }

    /** @return array{Building, Area, SensorNode} */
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
        $this->travelTo(now()->timezone(config('app.operational_timezone'))->setTime(10, 0));
        $class = LabClass::query()->create([
            'name' => 'CHM101', 'area_id' => $room->id, 'lecturer_id' => $lecturer->id, 'weekday' => now()->timezone(config('app.operational_timezone'))->isoWeekday(),
            'starts_at' => '09:30:00', 'ends_at' => '11:00:00', 'is_active' => true,
        ]);
        $class->students()->attach(collect($students)->pluck('id'));

        return $class;
    }

    /** @param list<string> $permissions */
    private function person(string $role, array $permissions, string $name): User
    {
        $role = Role::query()->firstOrCreate(['role_name' => $role]);
        $role->permissions()->syncWithoutDetaching(Permission::query()->whereIn('name', $permissions)->pluck('id'));

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => $name, 'language' => 'en']);
    }
}
