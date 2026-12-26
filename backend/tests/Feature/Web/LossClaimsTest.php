<?php

namespace Tests\Feature\Web;

use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\InsurancePolicy;
use App\Models\LabClass;
use App\Models\LossClaim;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SensorReading;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;
use ZipArchive;

class LossClaimsTest extends TestCase
{
    use RefreshDatabase;

    public function test_after_a_fire_each_item_is_checked_and_the_insurance_claim_is_worked_out(): void
    {
        Storage::fake('local');
        [$room, $node] = $this->lab();
        $type = AssetType::query()->create(['type_code' => 'EQ', 'name' => 'Lab equipment', 'category' => 'Laboratory Equipment']);
        $make = fn (string $name, float $value, array $extra = []) => Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => $name, 'asset_type' => 'Lab equipment', 'location' => 'Chemistry Lab', 'estimated_value' => $value, 'asset_status' => 'Active', ...$extra]);
        $fumeHood = $make('Fume hood', 28000, ['purchase_date' => '2023-03-01']);
        $microscope = $make('Microscope', 6000);
        $solvents = $make('Solvent cabinet', 4000, ['contents' => 'Ethanol 4 L, Acetone 2 L']);
        $make('Fire blanket', 150);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'Resolved', 'triggered_at' => now()->subDay()]);
        $manager = $this->manager();

        $page = Livewire::actingAs($manager)->test('admin.loss-claims')
            ->set('insurer', 'Etiqa')->set('policyNumber', 'FIRE-2026-001')->set('sumInsured', '30000')->set('excess', '1000')
            ->call('savePolicy')->assertHasNoErrors()->assertSee('Policy saved.')
            ->set('alertId', $alert->id)->call('start')->assertSee('Claim started.');
        $claim = LossClaim::query()->sole();
        $this->assertSame(4, $claim->items()->count());
        $this->assertSame('Ethanol 4 L, Acetone 2 L', $claim->items()->where('name', 'Solvent cabinet')->value('contents'));
        // Starting again for the same fire opens the same claim.
        $page->set('alertId', $alert->id)->call('start');
        $this->assertSame(1, LossClaim::query()->count());

        $item = fn (Asset $asset) => $claim->items()->where('asset_id', $asset->id)->value('id');
        $page->call('mark', $item($fumeHood), 'destroyed')
            ->call('mark', $item($solvents), 'used_up')
            ->set('repairCosts.'.$item($microscope), '1200')->call('mark', $item($microscope), 'repairable')
            ->set('photos.'.$item($fumeHood), UploadedFile::fake()->image('hood.jpg'))->call('saveDetails', $item($fumeHood))->assertHasNoErrors();
        // Cannot send while an item is not checked.
        $page->call('send')->assertHasErrors('send');
        $page->call('markRest', 'fine')->assertSee('1 item marked fine.');

        // Lost 28,000 + 4,000 + 1,200 = 33,200; capped at the 30,000 sum insured, less 1,000 excess.
        $totals = $claim->fresh()->totals();
        $this->assertSame([33200.0, 32000.0, 1200.0, 29000.0, true], [$totals['lost'], $totals['rebuy'], $totals['repair'], $totals['claim'], $totals['capped']]);
        $page->assertSee('RM 29,000.00');

        // The purchase list is a real Excel file with only what must be bought again.
        $excel = $this->actingAs($manager)->get(route('admin.claims.purchase-list', $claim))->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $excel->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);
        $this->assertStringContainsString('Fume hood', $sheet);
        $this->assertStringContainsString('Ethanol 4 L, Acetone 2 L', $sheet);
        $this->assertStringContainsString('<v>32000</v>', $sheet);
        $this->assertStringNotContainsString('Microscope', $sheet);

        $pdf = $this->actingAs($manager)->get(route('admin.claims.pdf', $claim))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $html = view('pdf.loss-claim', app(\App\Services\LossClaimService::class)->claimDocument($claim))->render();
        $this->assertStringContainsString('FIRE-2026-001', $html);
        $this->assertStringContainsString('RM 29,000.00', $html);
        $this->assertStringContainsString('data:image/jpeg;base64,', $html);

        $page->call('send')->assertSee('Marked as sent')->set('paidAmount', '29000')->call('paid')->assertSee('Paid RM 29,000.00');
        $this->assertSame('Paid', $claim->fresh()->status);
    }

    public function test_a_fire_alert_leads_to_its_claim_and_unchecked_items_explain_the_zero(): void
    {
        [$room, $node] = $this->lab();
        $type = AssetType::query()->create(['type_code' => 'EQ', 'name' => 'Lab equipment', 'category' => 'Laboratory Equipment']);
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'Fume hood', 'asset_type' => 'Lab equipment', 'location' => 'Chemistry Lab', 'estimated_value' => 25000, 'asset_status' => 'Active']);
        // A fire played in the demo works the same as a real one.
        $fire = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'Resolved', 'source' => 'simulation', 'triggered_at' => now()]);
        $offline = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Sensor Offline', 'severity_level' => 'Warning', 'alert_status' => 'New', 'triggered_at' => now()]);
        $manager = $this->manager();
        $url = route('admin.claims', ['alert' => $fire->id]);

        Livewire::actingAs($manager)->test('admin.alerts')
            ->call('selectAlert', $fire->id)->assertSee($url)
            ->call('selectAlert', $offline->id)->assertDontSee('Loss & claim');

        Livewire::withQueryParams(['alert' => $fire->id])->test('admin.loss-claims')->assertSet('alertId', $fire->id)
            ->call('start')->assertSee('1 of 1 items not checked yet.')
            ->call('markRest', 'destroyed')->assertDontSee('not checked yet.')->assertSee('RM 25,000.00');

        // Opened again later, the alert shows the claim it already has.
        Livewire::withQueryParams(['alert' => $fire->id])->test('admin.loss-claims')->assertSet('alertId', null)
            ->assertSet('claimId', LossClaim::query()->sole()->id);
    }

    public function test_the_claim_pack_has_what_a_malaysian_fire_insurer_asks_for(): void
    {
        Storage::fake('local');
        [$room, $node] = $this->lab();
        $type = AssetType::query()->create(['type_code' => 'EQ', 'name' => 'Lab equipment', 'category' => 'Laboratory Equipment']);
        $make = fn (string $name, float $value) => Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => $name, 'asset_type' => 'Lab equipment', 'location' => 'Chemistry Lab', 'estimated_value' => $value, 'asset_status' => 'Active']);
        $hood = $make('Fume hood', 20000);
        $stirrer = $make('Hot plate stirrer', 2000);
        $fireAt = now()->subDays(2)->setTime(3, 10);
        $reading = SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 78.5, 'humidity' => 40, 'smoke_level' => 900, 'flame_detected' => true, 'recorded_at' => $fireAt, 'received_at' => $fireAt, 'source' => 'device']);
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'sensor_reading_id' => $reading->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'Resolved', 'triggered_at' => $fireAt]);
        $manager = $this->manager();

        // Under-insured: 50,000 insured of 100,000 total value, so the insurer pays half of each loss.
        $page = Livewire::actingAs($manager)->test('admin.loss-claims')
            ->set('insurer', 'Etiqa')->set('insuredName', 'Southern University College')->set('policyNumber', 'FIRE-9')
            ->set('sumInsured', '50000')->set('propertyValue', '100000')->set('excess', '500')
            ->set('startsOn', now()->subYear()->toDateString())->set('endsOn', now()->addMonth()->toDateString())
            ->call('savePolicy')->assertHasNoErrors()
            ->set('alertId', $alert->id)->call('start');
        $claim = LossClaim::query()->sole();
        $item = fn (Asset $asset) => $claim->items()->where('asset_id', $asset->id)->value('id');
        $page->assertSee('What the insurer needs')->assertSee('2 of 9 ready')
            ->assertSee('Insurer told in writing')->assertSee('The written claim is due by '.$fireAt->copy()->local()->startOfDay()->addDays(14)->format('j M Y'));

        $page->call('mark', $item($hood), 'destroyed')
            ->set('repairCosts.'.$item($stirrer), '600')->call('mark', $item($stirrer), 'repairable')
            ->set('photos.'.$item($hood), UploadedFile::fake()->image('hood.jpg'))->call('saveDetails', $item($hood))
            ->set('photos.'.$item($stirrer), UploadedFile::fake()->image('stirrer.jpg'))->call('saveDetails', $item($stirrer))
            ->set('details.cause', 'Electrical fault in hot plate')->set('details.what_happened', 'Hot plate left on overnight caught fire.')
            ->set('details.premises_occupied', '0')
            ->set('details.police_station', 'IPD Iskandar Puteri')->set('details.police_report_no', 'ISK/RPT/1234/26')
            ->set('details.bomba_station', 'BBP Skudai')->set('details.bomba_report_no', 'SLKK-778')
            ->set('details.insurer_notified_on', now()->addDay()->toDateString())->call('saveClaimDetails')->assertHasErrors('details.insurer_notified_on')
            ->set('details.insurer_notified_on', now()->toDateString())->call('saveClaimDetails')->assertHasNoErrors()->assertSee('Claim details saved.');
        foreach (['police_report' => 'police.pdf', 'bomba_report' => 'slkk.pdf', 'invoice' => 'invoice.pdf', 'quotation' => 'quote.pdf'] as $kind => $file) {
            $page->set('docKind', $kind)->set('docFile', UploadedFile::fake()->create($file, 50, 'application/pdf'))->call('uploadDocument')->assertHasNoErrors();
        }
        $page->set('docKind', 'other')->set('docFile', UploadedFile::fake()->create('virus.exe', 5))->call('uploadDocument')->assertHasErrors('docFile');
        $page->assertSee('9 of 9 ready')->assertSee('under-insured: 50% share');

        $claim->refresh();
        $this->assertSame('ISK/RPT/1234/26', $claim->police_report_no);
        $this->assertFalse($claim->premises_occupied);
        $this->assertSame(4, $claim->documents()->count());
        // Lost 20,000 + 600 = 20,600; half under the average clause = 10,300; less 500 excess = 9,800.
        $totals = $claim->totals();
        $this->assertSame([20600.0, 0.5, 10300.0, 9800.0, false], [$totals['lost'], $totals['average'], $totals['after_average'], $totals['claim'], $totals['capped']]);

        $html = view('pdf.loss-claim', app(\App\Services\LossClaimService::class)->claimDocument($claim))->render();
        foreach (['Southern University College', 'Electrical fault in hot plate', 'ISK/RPT/1234/26', 'SLKK-778', 'No, the room was empty', 'Average clause', 'RM 9,800.00', '78.50', 'Statement of claim'] as $text) {
            $this->assertStringContainsString($text, $html);
        }

        $pack = $this->actingAs($manager)->get(route('admin.claims.pack', $claim))->assertOk()->assertHeader('Content-Type', 'application/zip');
        $path = tempnam(sys_get_temp_dir(), 'pack');
        file_put_contents($path, $pack->getContent());
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $names = collect(range(0, $zip->numFiles - 1))->map(fn ($i) => $zip->getNameIndex($i))->all();
        $zip->close();
        @unlink($path);
        $this->assertContains('CL-0001 claim.pdf', $names);
        $this->assertContains('CL-0001 purchase list.xlsx', $names);
        $this->assertCount(4, array_filter($names, fn ($name) => str_starts_with($name, 'documents/')));
        $this->assertCount(2, array_filter($names, fn ($name) => str_starts_with($name, 'photos/')));

        $document = $claim->documents()->where('kind', 'quotation')->sole();
        $page->call('removeDocument', $document->id)->assertSee('Removed.')->assertSee('8 of 9 ready');
        Storage::disk('local')->assertMissing($document->path);
    }

    public function test_only_lab_managers_handle_claims_and_classes(): void
    {
        $role = Role::query()->create(['role_name' => 'Lecturer']);
        $role->permissions()->attach(Permission::query()->whereIn('name', ['admin.access', 'dashboard.view', 'alert.view', 'alert.acknowledge'])->get());
        $lecturer = User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
        $claim = LossClaim::query()->create(['status' => 'Checking']);

        $this->actingAs($lecturer)->get(route('admin.claims'))->assertForbidden();
        $this->actingAs($lecturer)->get(route('admin.claims.pdf', $claim))->assertForbidden();
        $this->actingAs($lecturer)->get(route('admin.claims.purchase-list', $claim))->assertForbidden();
        $this->actingAs($lecturer)->get(route('admin.claims.pack', $claim))->assertForbidden();
        $this->actingAs($lecturer)->get(route('admin.classes'))->assertForbidden();
    }

    public function test_a_class_is_set_up_with_its_lecturer_and_students(): void
    {
        [$room] = $this->lab();
        $lecturerRole = Role::query()->create(['role_name' => 'Lecturer']);
        $studentRole = Role::query()->create(['role_name' => 'Student']);
        $lecturer = User::factory()->create(['role_id' => $lecturerRole->id, 'user_status' => 'Active', 'full_name' => 'Dr Tan']);
        $students = collect(['Aisyah', 'Ben'])->map(fn ($name) => User::factory()->create(['role_id' => $studentRole->id, 'user_status' => 'Active', 'full_name' => $name]));

        Livewire::actingAs($this->manager())->test('admin.lab-classes')
            ->call('create')
            ->set('name', 'CHM101 Organic Lab')->set('roomId', $room->id)->set('lecturerId', $lecturer->id)
            ->set('weekday', 2)->set('startsAt', '14:00')->set('endsAt', '13:00')
            ->call('save')->assertHasErrors('endsAt')
            ->set('endsAt', '16:00')->set('studentIds', $students->pluck('id')->map(fn ($id) => (string) $id)->all())
            ->call('save')->assertHasNoErrors()->assertSee('Saved CHM101 Organic Lab.')->assertSee('Tuesday 14:00');

        $class = LabClass::query()->sole();
        $this->assertSame(['Aisyah', 'Ben'], $class->students()->orderBy('full_name')->pluck('full_name')->all());
        $this->assertSame($lecturer->id, $class->lecturer_id);
    }

    /** @return array{0: Area, 1: SensorNode} */
    private function lab(): array
    {
        $building = Building::query()->create(['code' => 'SCI', 'name' => 'Science Block', 'status' => 'Active']);
        $room = Area::query()->create(['building_id' => $building->id, 'code' => 'CHEM', 'name' => 'Chemistry Lab', 'area_type' => 'Laboratory', 'building' => 'Science Block']);
        $node = SensorNode::query()->create(['area_id' => $room->id, 'node_code' => 'NODE-CHEM', 'location' => 'Bench', 'smoke_threshold' => 400, 'temperature_threshold' => 45, 'flame_threshold' => true, 'node_status' => 'Active']);

        return [$room, $node];
    }

    private function manager(): User
    {
        $role = Role::query()->create(['role_name' => 'Lab Manager', 'is_super_admin' => true]);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active', 'full_name' => 'Lab Manager']);
    }
}
