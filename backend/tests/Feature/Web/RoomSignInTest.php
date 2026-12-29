<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\MusterPoint;
use App\Models\Role;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\RollCallService;
use App\Services\RoomSignInService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoomSignInTest extends TestCase
{
    use RefreshDatabase;

    public function test_people_sign_in_and_out_at_a_lab_door(): void
    {
        [$building, $chemistry, $physics] = $this->building();
        $signIns = app(RoomSignInService::class);
        $chemistryDoor = $signIns->codeFor($chemistry);
        $physicsDoor = $signIns->codeFor($physics);

        $this->get(route('door.show', $chemistryDoor->token))->assertOk()->assertSee('Chemistry Lab')->assertSee('Sign in to Chemistry Lab');
        $this->post(route('door.sign-in', $chemistryDoor->token), ['name' => ''])->assertSessionHasErrors('name');
        $this->post(route('door.sign-in', $chemistryDoor->token), ['name' => 'Siti Aminah'])->assertRedirect(route('door.show', $chemistryDoor->token))->assertCookie('muster_device');
        $device = RoomPresence::query()->sole()->device;
        $this->withCookie('muster_device', $device)->get(route('door.show', $chemistryDoor->token))->assertSee('Siti Aminah, you are signed in.');

        // Signing in at another door moves her there.
        $this->withCookie('muster_device', $device)->post(route('door.sign-in', $physicsDoor->token), ['name' => 'Siti Aminah']);
        $this->assertSame([$physics->id], RoomPresence::query()->inside()->pluck('area_id')->all());

        $this->withCookie('muster_device', $device)->post(route('door.sign-out', $physicsDoor->token))->assertRedirect();
        $this->assertSame(0, RoomPresence::query()->inside()->count());

        // A sign-in nobody closed stops counting after a working day.
        RoomPresence::query()->create(['area_id' => $chemistry->id, 'name' => 'Forgetful', 'signed_in_at' => now()->subHours(13)]);
        $this->assertSame(0, RoomPresence::query()->inside()->count());
        $this->get(route('door.show', 'nope'))->assertNotFound();
    }

    public function test_a_roll_call_lists_who_is_still_signed_in_to_a_lab(): void
    {
        [$building, $chemistry, $physics, $node] = $this->building();
        $point = MusterPoint::query()->create(['building_id' => $building->id, 'name' => 'Car park A']);
        $signIns = app(RoomSignInService::class);
        $signIns->signIn($chemistry, 'phone-siti', 'Siti Aminah', null);
        $signIns->signIn($physics, 'phone-ravi', 'Ravi Kumar', null);
        $admin = $this->administrator();

        Livewire::actingAs($admin)->test('admin.roll-call-board')->assertSeeInOrder(['Who is in each lab now', '2 people', 'Chemistry Lab', 'Siti Aminah', 'Physics Lab', 'Ravi Kumar'])->assertSee('Door QR codes');

        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        $door = $signIns->codeFor($chemistry);
        $this->withCookie('muster_device', 'phone-siti')->get(route('door.show', $door->token))
            ->assertSee('Fire alarm. Leave the building now.')->assertSee($point->checkInUrl(), false);
        // The assembly point page already knows which lab she was in.
        $this->withCookie('muster_device', 'phone-siti')->get(route('muster.show', $point->token))->assertSee('<option selected>Chemistry Lab</option>', false);

        $board = Livewire::actingAs($admin)->test('admin.roll-call-board')->assertSeeInOrder(['Who was in each lab', '2 people: 2 not out yet', 'Physics Lab', 'Ravi Kumar', 'Not out yet']);

        $this->withCookie('muster_device', 'phone-siti')->post(route('muster.store', $point->token), ['name' => 'Siti Aminah', 'room' => 'Chemistry Lab', 'status' => 'safe']);
        $board->call('refresh')->assertSeeInOrder(['2 people: 1 not out yet, 0 need help, 1 safe', 'Physics Lab', 'Ravi Kumar', 'Not out yet', 'Chemistry Lab', 'Siti Aminah', 'Safe']);
        $this->actingAs($admin)->getJson('/api/roll-calls')->assertOk()
            ->assertJsonPath('buildings.0.labs.0.in', 0)->assertJsonPath('buildings.0.labs.0.people.0.state', 'safe')
            ->assertJsonPath('buildings.0.labs.1.in', 1)->assertJsonPath('buildings.0.labs.1.people.0.name', 'Ravi Kumar');
        $inside = app(RollCallService::class)->board($point->activeRollCall)['inside'];
        $this->assertSame(['Ravi Kumar'], $inside->pluck('name')->all(), 'answering safe at the assembly point takes her off the still-inside list');

        // The lab number is on the sign too, so people can find LAB01 without knowing the room's full name.
        $chemistry->update(['room_code' => 'LAB01']);
        $this->actingAs($admin)->get(route('admin.roll-call.door-codes', $building))->assertOk()->assertSeeInOrder(['LAB01', 'Chemistry Lab'])->assertSee('Chemistry Lab')->assertSee('Physics Lab')->assertSee('<svg', false)
            ->assertSee('Print the sign for Chemistry Lab only')->assertSee('Print the sign for Physics Lab only');
    }

    /** @return array{0: Building, 1: Area, 2: Area, 3: SensorNode} */
    private function building(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $chemistry = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $physics = Area::query()->create(['building_id' => $building->id, 'code' => 'PHY', 'name' => 'Physics Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $chemistry->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$building, $chemistry, $physics, $node];
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);
    }
}
