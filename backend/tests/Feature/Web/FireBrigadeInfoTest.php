<?php

namespace Tests\Feature\Web;

use App\Http\Controllers\Web\FireBrigadeController;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\Role;
use App\Models\RoomPresence;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class FireBrigadeInfoTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_page_needs_its_signed_link_and_lists_rooms_where_water_must_not_be_used(): void
    {
        [$building] = $this->building();
        $url = FireBrigadeController::link($building);

        $this->get(route('fire-brigade.show', $building))->assertForbidden();
        $this->get($url)->assertOk()
            ->assertSee('No fire alarm in this building now.')
            ->assertSeeInOrder(['Do not use water in these rooms', 'Chemistry Lab (R01)', 'Use CO2 or dry powder (ABC)', 'flammable chemicals'])
            ->assertSee('Extinguishers here: CO2 Extinguisher')
            // Without a fire, nobody's name or number is shown on a page that needs no login.
            ->assertDontSee('Siti Aminah')
            ->assertDontSee('+60123456789');
    }

    public function test_during_a_fire_it_shows_who_is_inside_and_who_to_call(): void
    {
        [$building, $node] = $this->building();
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);

        $this->get(FireBrigadeController::link($building))->assertOk()
            ->assertSee('Flame Detected in Chemistry Lab')
            ->assertSeeInOrder(['Still signed in to a lab', 'Siti Aminah', 'Chemistry Lab'])
            ->assertSeeInOrder(['Call', 'Duty Officer', 'On duty now', 'tel:+60123456789']);
        $this->get(FireBrigadeController::link($building), ['X-Brigade-Refresh' => '1'])->assertOk()->assertDontSee('<html', false);
    }

    public function test_staff_get_the_poster_and_a_printed_copy(): void
    {
        [$building] = $this->building();
        $admin = User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active']);

        $this->get(route('admin.fire-brigade.poster', $building))->assertRedirect();
        $this->actingAs($admin)->get(route('admin.fire-brigade.poster', $building))->assertOk()->assertSee('FOR THE FIRE BRIGADE')->assertSee('/bomba/'.$building->id.'?signature=', false);
        $pdf = $this->actingAs($admin)->get(route('admin.fire-brigade.pdf', $building));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    /** @return array{0: Building, 1: SensorNode} */
    private function building(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'room_code' => 'R01', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        Area::query()->create(['building_id' => $building->id, 'code' => 'OFF', 'room_code' => 'R02', 'name' => 'Office', 'area_type' => 'Office']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);
        $chemical = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $safety = AssetType::query()->create(['name' => 'Fire Safety Equipment', 'category' => 'Safety Equipment', 'default_risk_level' => 'Low']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $chemical->id, 'asset_name' => 'Acetone Stock', 'asset_type' => 'Flammable Chemical', 'location' => 'Bench', 'asset_status' => 'Active']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $safety->id, 'asset_name' => 'CO2 Extinguisher', 'asset_type' => 'Fire Safety Equipment', 'location' => 'Door', 'asset_status' => 'Active']);
        RoomPresence::query()->create(['area_id' => $room->id, 'device' => 'phone-1', 'name' => 'Siti Aminah', 'signed_in_at' => now()->subMinutes(20)]);
        $officer = User::factory()->create(['full_name' => 'Duty Officer', 'phone_number' => '+60123456789', 'user_status' => 'Active']);
        $now = now()->timezone(config('app.operational_timezone'));
        DutyRoster::query()->create(['user_id' => $officer->id, 'shift_date' => Carbon::parse($now->toDateString()), 'start_time' => '00:00', 'end_time' => '23:59:59', 'roster_status' => 'Scheduled']);

        return [$building, $node];
    }
}
