<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\BuildingFloorPlanImporter;
use App\Livewire\Admin\Reports;
use App\Livewire\Admin\UsersRoles;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\FloorPlan;
use App\Models\FloorPlanFeature;
use App\Models\FloorPlanZone;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorNode;
use App\Models\User;
use App\Services\AlertEscalationService;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ConsistencyFixesTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_new_asset_types_with_similar_names_get_distinct_codes(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'asset.manage']));
        $building = Building::query()->create(['code' => 'BLD-AST', 'name' => 'Asset Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-AST', 'name' => 'Solvent Room', 'area_type' => 'Laboratory', 'room_code' => 'A01']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-AST', 'location' => 'Solvent Room', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
        $chemical = AssetType::query()->create(['name' => 'Flammable Chemical', 'category' => 'Chemical', 'default_risk_level' => 'High']);
        $liquid = AssetType::query()->create(['name' => 'Flammable Liquid', 'category' => 'Chemical', 'default_risk_level' => 'High']);

        foreach ([[$chemical, 'Acetone'], [$liquid, 'Ethanol'], [$chemical, 'Toluene']] as [$type, $name]) {
            Livewire::test('admin.assets')
                ->set('buildingId', $building->id)
                ->set('areaId', $room->id)
                ->set('nodeId', $node->id)
                ->set('assetCategory', 'Chemical')
                ->set('assetTypeId', $type->id)
                ->set('assetName', $name)
                ->set('estimatedValue', 50)
                ->call('save')
                ->assertHasNoErrors();
        }

        $this->assertSame('CHEM-FLAM', $chemical->fresh()->type_code);
        $this->assertSame('CHEM-FLAM2', $liquid->fresh()->type_code);
        $this->assertDatabaseHas('assets', ['asset_name' => 'Acetone', 'asset_code' => 'CHEM-FLAM-001']);
        $this->assertDatabaseHas('assets', ['asset_name' => 'Ethanol', 'asset_code' => 'CHEM-FLAM2-001']);
        $this->assertDatabaseHas('assets', ['asset_name' => 'Toluene', 'asset_code' => 'CHEM-FLAM-002']);
    }

    public function test_roster_dates_and_times_are_stored_in_one_format_for_week_view_and_overlap_checks(): void
    {
        $user = User::factory()->create(['user_status' => 'Active']);
        $roster = DutyRoster::query()->create(['user_id' => $user->id, 'shift_date' => Carbon::parse('2026-10-20 00:00:00'), 'start_time' => '09:00', 'end_time' => '12:00', 'roster_status' => 'Scheduled']);

        $raw = DB::table('duty_rosters')->where('id', $roster->id)->first();
        $this->assertSame('2026-10-20', $raw->shift_date);
        $this->assertSame('09:00:00', $raw->start_time);
        $this->assertSame('12:00:00', $raw->end_time);

        $this->assertSame(1, DutyRoster::query()->betweenDates('2026-10-19', '2026-10-25')->count());
        $this->assertSame(1, DutyRoster::query()->overlapping('11:00', '14:00')->count());
        $this->assertSame(0, DutyRoster::query()->overlapping('12:00', '14:00')->count());
    }

    public function test_reports_page_counts_alerts_by_malaysia_day_like_the_pdf(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'report.export']));
        $node = $this->node('NODE-RPT');
        // 23:30 UTC on 11 Aug is 07:30 on 12 Aug in Malaysia; 16:30 UTC on 12 Aug is already 13 Aug there.
        foreach (['2026-08-11 23:30:00', '2026-08-12 10:00:00', '2026-08-12 16:30:00'] as $time) {
            AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Smoke', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => Carbon::parse($time, 'UTC')]);
        }

        Livewire::test(Reports::class)
            ->set('startDate', '2026-08-12')
            ->set('endDate', '2026-08-12')
            ->call('applyFilters')
            ->assertViewHas('totalAlerts', 2);

        $csv = $this->get(route('admin.reports.export.alerts', ['start_date' => '2026-08-12', 'end_date' => '2026-08-12']))
            ->assertOk()
            ->streamedContent();
        $this->assertStringStartsWith('"Alert ID","Node Code"', $csv);
        $this->assertSame(3, substr_count(trim($csv), "\n") + 1);
        $this->assertStringContainsString('NODE-RPT', $csv);
    }

    public function test_login_sends_roles_without_dashboard_access_to_a_page_they_can_open(): void
    {
        $user = $this->userWithPermissions(['admin.access', 'alert.view']);
        $user->update(['password' => 'secret-pass']);

        $this->post(route('admin.login.store'), ['email' => $user->email, 'password' => 'secret-pass'])
            ->assertRedirect(route('admin.alerts'));
        $this->get(route('admin.alerts'))->assertOk()->assertDontSee('href="'.route('admin.dashboard').'"', false);
    }

    public function test_alerts_from_a_deactivated_sensor_are_not_escalated(): void
    {
        $node = $this->node('NODE-OFF');
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Smoke', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()->subMinutes(10)]);
        $node->update(['node_status' => 'Inactive']);
        $this->mock(TelegramNotificationService::class)->shouldReceive('send')->never();

        $this->assertSame(0, app(AlertEscalationService::class)->escalateOutstandingAlerts());
        $this->assertSame('New', $alert->fresh()->alert_status);
        $this->assertNull($alert->fresh()->escalated_at);
    }

    public function test_deactivating_a_user_cancels_their_shifts_that_have_not_started(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-20 10:00:00', config('app.operational_timezone')));
        $admin = $this->userWithPermissions(['admin.access', 'user.manage']);
        $staff = User::factory()->create(['user_status' => 'Active', 'role_id' => Role::query()->create(['role_name' => 'Duty Officer'])->id]);
        $cover = User::factory()->create(['user_status' => 'Active']);
        $past = $this->shift($staff, '2026-10-19', '08:00', '16:00');
        $running = $this->shift($staff, '2026-10-20', '08:00', '16:00');
        $later = $this->shift($staff, '2026-10-20', '18:00', '22:00');
        $tomorrow = $this->shift($staff, '2026-10-21', '08:00', '16:00');
        $covering = $this->shift($cover, '2026-10-22', '08:00', '16:00', $staff->id);

        Livewire::actingAs($admin)->test(UsersRoles::class)
            ->call('edit', $staff->id)
            ->set('userStatus', 'Inactive')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('2 upcoming shift(s) were cancelled');

        $this->assertSame('Scheduled', $past->fresh()->roster_status);
        $this->assertSame('Scheduled', $running->fresh()->roster_status);
        $this->assertSame('Inactive', $later->fresh()->roster_status);
        $this->assertSame('Inactive', $tomorrow->fresh()->roster_status);
        $this->assertSame('Scheduled', $covering->fresh()->roster_status);
        $this->assertNull($covering->fresh()->substitute_user_id);
    }

    public function test_importer_removes_doors_and_replaces_or_adds_floor_images(): void
    {
        Storage::fake('public');
        $manager = $this->userWithPermissions(['admin.access', 'settings.manage']);
        $building = Building::query()->create(['code' => 'BLD-IMP', 'name' => 'Import Block']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'ROOM-IMP', 'room_code' => 'I1', 'name' => 'Prep Room', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Import Ground', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/old.png', 'scan_source' => 'contour-import', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'zone_type' => FloorPlanZone::TYPE_OPERATIONAL, 'baseline_risk_level' => 'Low', 'geometry_role' => FloorPlanZone::ROLE_ROOM_BOUNDARY, 'polygon' => [[0.1, 0.1], [0.9, 0.1], [0.9, 0.9], [0.1, 0.9]]]);
        $door = $plan->features()->create(['area_id' => $room->id, 'feature_type' => FloorPlanFeature::TYPE_DOOR, 'label' => 'Door', 'map_x' => 0.5, 'map_y' => 0.1, 'rotation_deg' => 0]);

        $component = Livewire::actingAs($manager)->test(BuildingFloorPlanImporter::class, ['building' => $building])
            ->call('deleteFeature', $door->id)
            ->assertHasNoErrors();
        $this->assertModelMissing($door);

        $component->call('startUpload')
            ->set('floorLabel', 'Ground')
            ->set('planImage', UploadedFile::fake()->createWithContent('ground-v2.png', base64_decode(self::PNG)))
            ->call('saveUpload')
            ->assertHasNoErrors()
            ->assertSet('stage', 'review')
            ->assertCount('proposals', 1);
        $plan->refresh();
        $this->assertSame(1, FloorPlan::query()->count());
        $this->assertNotSame('floor-plans/old.png', $plan->image_path);
        $this->assertSame('Draft', $plan->status);
        $this->assertSame(1, $plan->zones()->count());

        $component->call('startUpload')
            ->set('planName', 'Import Level 1')
            ->set('floorLabel', 'Level 1')
            ->set('planImage', UploadedFile::fake()->createWithContent('level-1.png', base64_decode(self::PNG)))
            ->call('saveUpload')
            ->assertHasNoErrors()
            ->assertCount('proposals', 0);
        $levelOne = FloorPlan::query()->where('floor_label', 'Level 1')->sole();
        $component->assertSet('planId', $levelOne->id)
            ->call('switchPlan', $plan->id)
            ->assertSet('planId', $plan->id)
            ->assertCount('proposals', 1);
    }

    private function shift(User $user, string $date, string $start, string $end, ?int $substituteId = null): DutyRoster
    {
        return DutyRoster::query()->create(['user_id' => $user->id, 'substitute_user_id' => $substituteId, 'shift_date' => $date, 'start_time' => $start, 'end_time' => $end, 'roster_status' => 'Scheduled']);
    }

    private function node(string $code): SensorNode
    {
        return SensorNode::query()->create(['node_code' => $code, 'location' => 'Main Laboratory', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Fix '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
