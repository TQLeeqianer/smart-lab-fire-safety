<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Building;
use App\Models\Role;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class AlertWhoIsInsideTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_alert_shows_who_signed_in_to_the_room_and_who_has_left(): void
    {
        $alert = $this->alertWithPeople();
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        Livewire::actingAs($admin)->test('admin.alerts')->call('selectAlert', $alert->id)
            ->assertSee('Who is in the room')
            ->assertSee('2 still signed in')
            ->assertSeeInOrder(['Siti Aminah', 'In since', 'Still signed in'])
            ->assertSeeInOrder(['Ravi Kumar', 'Left at'])
            ->assertSeeInOrder(['Daniel Lee', 'Came in at'])
            // Signed out before the alert: not in the room.
            ->assertDontSee('Mei Ling');

        $alert->update(['alert_status' => 'Resolved', 'resolution_type' => 'Resolved', 'resolved_at' => now()]);
        Livewire::actingAs($admin)->test('admin.alerts')->set('status', 'All')->call('selectAlert', $alert->id)
            ->assertSee('Who was in the room')
            ->assertSee('Did not sign out');
    }

    public function test_the_telegram_alert_says_who_is_still_signed_in(): void
    {
        config(['services.telegram.chat_id' => 'test-chat', 'services.telegram.bot_token' => 'test-token']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $alert = $this->alertWithPeople();

        app(TelegramNotificationService::class)->send($alert);

        Http::assertSent(fn ($request) => str_contains($request['text'], 'Signed In To The Room: 2 (Siti Aminah, Daniel Lee)'));
    }

    public function test_an_empty_room_says_nobody_signed_in(): void
    {
        config(['services.telegram.chat_id' => 'test-chat', 'services.telegram.bot_token' => 'test-token']);
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true])]);
        $alert = $this->alertWithPeople(people: false);

        app(TelegramNotificationService::class)->send($alert);

        Http::assertSent(fn ($request) => str_contains($request['text'], 'Signed In To The Room: nobody (check anyway: not everyone signs in)'));
    }

    private function alertWithPeople(bool $people = true): AlertEvent
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Chemistry Lab', 'smoke_threshold' => 450, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $at = now()->subMinutes(10);
        if ($people) {
            RoomPresence::query()->create(['area_id' => $room->id, 'device' => 'phone-1', 'name' => 'Siti Aminah', 'signed_in_at' => $at->copy()->subHour()]);
            RoomPresence::query()->create(['area_id' => $room->id, 'device' => 'phone-2', 'name' => 'Ravi Kumar', 'signed_in_at' => $at->copy()->subMinutes(30), 'signed_out_at' => $at->copy()->addMinutes(2)]);
            RoomPresence::query()->create(['area_id' => $room->id, 'device' => 'phone-3', 'name' => 'Mei Ling', 'signed_in_at' => $at->copy()->subHours(2), 'signed_out_at' => $at->copy()->subHour()]);
            RoomPresence::query()->create(['area_id' => $room->id, 'device' => 'phone-4', 'name' => 'Daniel Lee', 'signed_in_at' => $at->copy()->addMinutes(3)]);
        }

        return AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'High Temperature', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => $at]);
    }
}
