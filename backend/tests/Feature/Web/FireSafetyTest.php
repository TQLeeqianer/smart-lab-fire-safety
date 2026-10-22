<?php

namespace Tests\Feature\Web;

use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\FireEquipmentCheck;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\FireSafetyCompliance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class FireSafetyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_score_lists_what_stands_between_the_lab_and_an_inspection(): void
    {
        [$chemistry, $store] = $this->rooms();
        $extinguisher = $this->equipment($chemistry, 'CO2 Extinguisher');
        $blanket = $this->equipment($chemistry, 'Fire Blanket');

        $summary = app(FireSafetyCompliance::class)->summary();
        $rules = collect($summary['rules'])->keyBy('key');
        $this->assertSame([1, 2], [$rules['rooms']['passed'], $rules['rooms']['total']]);
        $this->assertSame(0, $rules['monthly']['passed']);
        $this->assertSame([0, 1], [$rules['service']['passed'], $rules['service']['total']]);
        $this->assertSame(0, $rules['drill']['passed']);
        $this->assertContains('Chemical Store has no extinguisher or other fire safety equipment recorded', array_column($summary['todo'], 'text'));
        $this->assertContains('CO2 Extinguisher (Chemistry Lab): never checked', array_column($summary['todo'], 'text'));
        $this->assertContains('CO2 Extinguisher (Chemistry Lab): no service date recorded', array_column($summary['todo'], 'text'));
        $this->assertSame('Needs work', $summary['label']);

        // Both checked this month, the extinguisher serviced until next year: those two rules pass.
        FireEquipmentCheck::query()->create(['asset_id' => $extinguisher->id, 'checked_at' => now()->subDays(3), 'passed' => true, 'service_due_on' => now()->addYear()->toDateString()]);
        FireEquipmentCheck::query()->create(['asset_id' => $blanket->id, 'checked_at' => now()->subDays(40), 'passed' => true]);
        $rules = collect(app(FireSafetyCompliance::class)->summary()['rules'])->keyBy('key');
        $this->assertSame([1, 2], [$rules['monthly']['passed'], $rules['monthly']['total']]);
        $this->assertSame([1, 1], [$rules['service']['passed'], $rules['service']['total']]);
        $this->assertContains('Fire Blanket (Chemistry Lab): monthly check overdue since '.now()->subDays(10)->local()->format('d M Y'), array_column(app(FireSafetyCompliance::class)->summary()['todo'], 'text'));
    }

    public function test_recording_a_monthly_check_from_the_page(): void
    {
        [$chemistry] = $this->rooms();
        $extinguisher = $this->equipment($chemistry, 'CO2 Extinguisher');
        $admin = $this->administrator();

        $page = Livewire::actingAs($admin)->test('admin.fire-safety')
            ->assertSee('Fire safety checks')
            ->assertSee('Never checked')
            ->call('startCheck', $extinguisher->id)
            ->assertSee('Pressure gauge needle is in the green')
            ->assertSet('answers.pressure', true)
            ->call('saveCheck')
            ->assertHasErrors(['serviceDueOn' => 'required']);

        $page->set('answers.pressure', false)->set('serviceDueOn', now()->addMonths(8)->toDateString())->set('checkNotes', 'Needle in the red, sent for refill')
            ->call('saveCheck')
            ->assertHasNoErrors()
            ->assertSee('CO2 Extinguisher checked: 1 problem recorded')
            ->assertSee('Problem found')
            ->assertSee('Needle in the red, sent for refill');

        $check = FireEquipmentCheck::query()->sole();
        $this->assertFalse($check->passed);
        $this->assertSame(['pressure'], $check->failed_items);
        $this->assertSame($admin->id, $check->checked_by);
        $this->assertDatabaseHas('activity_logs', ['action' => 'fire_equipment.checked', 'subject_id' => $extinguisher->id]);

        // Equipment that is not an extinguisher has a shorter list and needs no service date.
        $blanket = $this->equipment($chemistry, 'Fire Blanket');
        Livewire::actingAs($admin)->test('admin.fire-safety')->call('startCheck', $blanket->id)
            ->assertDontSee('Next service date on the tag')
            ->call('saveCheck')->assertHasNoErrors()->assertSee('Fire Blanket checked: everything is fine.');
    }

    public function test_the_checklist_pdf_and_menu_are_for_people_who_manage_equipment(): void
    {
        [$chemistry] = $this->rooms();
        $this->equipment($chemistry, 'CO2 Extinguisher');
        $admin = $this->administrator();

        $this->actingAs($admin)->get(route('admin.fire-safety'))->assertOk()->assertSee('BOMBA checklist (PDF)');
        $pdf = $this->actingAs($admin)->get(route('admin.fire-safety.pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertSee(route('admin.fire-safety'), false);

        $staff = Role::query()->create(['role_name' => 'Duty Staff']);
        $staff->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'alert.view'])->id);
        $user = User::factory()->create(['role_id' => $staff->id, 'user_status' => 'Active']);
        $this->actingAs($user)->get(route('admin.fire-safety'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.fire-safety.pdf'))->assertForbidden();
    }

    /** @return array{0: Area, 1: Area} */
    private function rooms(): array
    {
        $chemistry = Area::query()->create(['code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory']);
        $store = Area::query()->create(['code' => 'STORE', 'name' => 'Chemical Store', 'area_type' => 'Laboratory']);
        foreach ([$chemistry, $store] as $room) {
            SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-'.$room->code, 'location' => $room->name, 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active', 'health_status' => 'Online']);
        }

        return [$chemistry, $store];
    }

    private function equipment(Area $room, string $name): Asset
    {
        $type = AssetType::query()->firstOrCreate(['name' => 'Fire Safety Equipment'], ['category' => 'Safety Equipment', 'default_risk_level' => 'Low']);

        return Asset::query()->create(['node_id' => $room->sensorNodes()->value('id'), 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => $name, 'asset_type' => $type->name, 'location' => 'Door', 'asset_status' => 'Active']);
    }

    private function administrator(): User
    {
        return User::factory()->create(['role_id' => Role::query()->create(['role_name' => 'System Administrator'])->id, 'user_status' => 'Active', 'full_name' => 'Aina Responder']);
    }
}
