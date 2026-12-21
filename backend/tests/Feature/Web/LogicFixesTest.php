<?php

namespace Tests\Feature\Web;

use App\Livewire\Admin\BuildingDigitalTwin;
use App\Livewire\Admin\SensorNodes;
use App\Livewire\Admin\ThresholdTuning;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\Asset;
use App\Models\AssetType;
use App\Models\Building;
use App\Models\DutyRoster;
use App\Models\FloorPlan;
use App\Models\MusterPoint;
use App\Models\NotificationLog;
use App\Models\NotificationRecipient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\SensorNode;
use App\Models\SensorReading;
use App\Models\SystemSetting;
use App\Models\TelegramBotSetting;
use App\Models\User;
use App\Services\AlertBriefing;
use App\Services\BuildingSetupProgress;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** The fixes from the December 2026 logic and usability review. */
class LogicFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_sensors_shows_each_sensors_real_alarm_levels_and_who_ignores_the_system_wide_ones(): void
    {
        SystemSetting::putValue('sensor_thresholds', ['temperature_threshold' => 45, 'smoke_threshold' => 450, 'flame_threshold' => true]);
        $room = $this->room();
        $own = $this->node($room, 'NODE-001', ['use_global_thresholds' => false, 'smoke_threshold' => 800]);
        $this->node($room, 'NODE-002');
        $admin = $this->user(['admin.access', 'sensor.manage', 'settings.manage']);

        Livewire::actingAs($admin)->test(SensorNodes::class)
            ->assertSee('System-wide:')
            ->assertSee('450')
            ->assertSee('These sensors use their own levels')
            ->assertSeeHtml('data-alarm-levels="'.$own->id.'"')
            ->assertSee('smoke 800')
            ->assertSee('its own levels')
            ->assertSee('system-wide levels')
            ->call('followGlobal', $own->id);

        $this->assertTrue($own->refresh()->use_global_thresholds);
    }

    public function test_system_wide_levels_are_saved_from_all_sensors_and_say_which_sensors_did_not_change(): void
    {
        $room = $this->room();
        $this->node($room, 'NODE-001', ['use_global_thresholds' => false, 'smoke_threshold' => 800]);
        $admin = $this->user(['admin.access', 'sensor.manage', 'settings.manage']);

        Livewire::actingAs($admin)->test(SensorNodes::class)
            ->set('editingGlobal', true)
            ->set('globalTemperature', 50)
            ->set('globalSmoke', 500)
            ->call('saveGlobalLevels')
            ->assertHasNoErrors()
            ->assertSet('levelsMessage', 'System-wide alarm levels saved. 1 sensor with its own levels did not change.');

        $this->assertSame(500, SystemSetting::settingValue('sensor_thresholds')['smoke_threshold']);
    }

    public function test_only_settings_managers_change_the_system_wide_levels(): void
    {
        $technician = $this->user(['admin.access', 'sensor.manage']);

        Livewire::actingAs($technician)->test(SensorNodes::class)
            ->assertDontSee('Save system-wide levels')
            ->set('globalSmoke', 10)
            ->call('saveGlobalLevels')
            ->assertForbidden();
    }

    public function test_a_sensor_can_go_back_to_the_system_wide_levels_from_the_trial_page(): void
    {
        $node = $this->node($this->room(), 'NODE-001', ['use_global_thresholds' => false, 'smoke_threshold' => 800]);

        Livewire::actingAs($this->user(['admin.access', 'sensor.manage']))
            ->test(ThresholdTuning::class, ['nodeId' => $node->id])
            ->call('useSystemWide')
            ->assertSet('applied', 'NODE-001 now uses the system-wide alarm levels.');

        $this->assertTrue($node->refresh()->use_global_thresholds);
    }

    public function test_a_deactivated_sensor_shows_no_old_readings_and_one_plain_status(): void
    {
        $node = $this->node($this->room(), 'NODE-002', ['node_status' => 'Inactive']);
        SensorReading::query()->create(['node_id' => $node->id, 'temperature' => 55, 'humidity' => 60, 'smoke_level' => 500, 'flame_detected' => false, 'recorded_at' => now()->subDay()]);

        Livewire::actingAs($this->user(['admin.access', 'sensor.manage']))->test(SensorNodes::class)
            ->assertSee('Deactivated')
            ->assertDontSee('Inactive · Inactive')
            ->assertDontSee('55.00 C');
    }

    public function test_an_alert_says_it_went_to_the_default_group_when_nobody_on_duty_gets_it(): void
    {
        TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token', 'default_chat_id' => '880373015', 'is_active' => true]);
        $node = $this->node($this->room(), 'NODE-001');
        $alert = AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);
        NotificationLog::query()->create(['alert_id' => $alert->id, 'telegram_chat_id' => '880373015', 'message_status' => 'sent', 'sent_at' => now()]);
        $admin = $this->user(['admin.access', 'alert.view']);

        $briefing = app(AlertBriefing::class)->for($alert->fresh(), $admin);

        $this->assertSame('Default chat notified', collect($briefing['steps'])->firstWhere('key', 'notified')['label']);
        $this->assertContains('Telegram alert sent to the default chat in Settings, because nobody on duty gets alerts', collect($briefing['timeline'])->pluck('text')->all());
    }

    public function test_home_says_where_alerts_go_while_nobody_is_on_duty(): void
    {
        $admin = $this->user(['admin.access', 'dashboard.view']);

        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('Nobody will get Telegram alerts');

        TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token', 'default_chat_id' => '880373015', 'is_active' => true]);
        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('Telegram alerts go to the default group in Settings until someone is on duty.');
    }

    public function test_home_and_all_sensors_count_only_sensors_in_use(): void
    {
        $room = $this->room();
        $this->node($room, 'NODE-001', ['last_seen_at' => now(), 'last_heartbeat_at' => now()]);
        $this->node($room, 'NODE-002');
        $this->node($room, 'NODE-003', ['node_status' => 'Inactive']);
        $admin = $this->user(['admin.access', 'dashboard.view', 'sensor.manage']);

        Livewire::actingAs($admin)->test('admin.dashboard')->assertSee('50% online')->assertSee('1 of 2 sensors in use is online now.');
        Livewire::actingAs($admin)->test(SensorNodes::class)->assertSeeInOrder(['Sensors in use', '2', 'Online now', '50%']);
    }

    public function test_the_roster_names_people_who_will_not_get_telegram_alerts(): void
    {
        $person = User::factory()->create(['full_name' => 'Aina Duty', 'user_status' => 'Active']);
        DutyRoster::query()->create(['user_id' => $person->id, 'shift_date' => today(config('app.operational_timezone')), 'start_time' => '08:00', 'end_time' => '16:00', 'roster_status' => 'Scheduled']);

        Livewire::actingAs($this->user(['admin.access', 'roster.manage', 'settings.manage']))->test('admin.duty-roster')
            ->assertSee('1 person on this roster will not get Telegram alerts')
            ->assertSee('Aina Duty');
    }

    public function test_a_recipient_gets_a_test_message_from_notifications(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        TelegramBotSetting::query()->create(['name' => 'Ason', 'bot_token' => 'token', 'default_chat_id' => '1', 'is_active' => true]);
        $recipient = NotificationRecipient::query()->create(['display_name' => 'Lab group', 'telegram_chat_id' => '-100123', 'minimum_severity' => 'Warning', 'is_active' => true]);

        Livewire::actingAs($this->user(['admin.access', 'settings.manage']))
            ->test('admin.operations-management', ['page' => 'recipients'])
            ->call('sendTestMessage', $recipient->id)
            ->assertHasNoErrors()
            ->assertSet('successMessage', 'Test message sent to Lab group. Ask them to check Telegram.');

        Http::assertSent(fn ($request) => $request['chat_id'] === '-100123');
    }

    public function test_the_assembly_point_is_a_building_setup_step_set_on_the_building_page(): void
    {
        $room = $this->room();
        $building = Building::query()->findOrFail($room->building_id);
        $manager = $this->user(['admin.access', 'settings.manage']);
        $this->assertFalse(app(BuildingSetupProgress::class)->for($building, $manager)['steps']['assembly']['done']);

        Livewire::actingAs($manager)->test(BuildingDigitalTwin::class, ['building' => $building])
            ->set('assemblyPointName', 'Car park A')
            ->call('saveAssemblyPoint')
            ->assertHasNoErrors();

        $this->assertSame('Car park A', MusterPoint::query()->where('building_id', $building->id)->value('name'));
        $this->assertTrue(app(BuildingSetupProgress::class)->for($building, $manager)['steps']['assembly']['done']);
    }

    public function test_equipment_keeps_its_own_state_apart_from_an_alert_on_its_sensor(): void
    {
        $room = $this->room();
        $node = $this->node($room, 'NODE-001');
        Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_name' => 'Fire Extinguisher', 'asset_type' => 'Extinguisher', 'location' => $room->name, 'estimated_value' => 350, 'asset_status' => 'Active']);
        AlertEvent::query()->create(['node_id' => $node->id, 'alert_type' => 'Flame Detected', 'severity_level' => 'Critical', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::actingAs($this->user(['admin.access', 'asset.manage']))->test('admin.assets')
            ->assertSee('In use')
            ->assertSee('Fire alert on its sensor');
    }

    public function test_equipment_is_added_and_placed_from_the_room_panel_and_watched_by_the_rooms_sensor(): void
    {
        $room = $this->room();
        $building = Building::query()->findOrFail($room->building_id);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/x.png', 'scan_source' => 'contour-import', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]);
        $node = $this->node($room, 'NODE-001');
        $type = AssetType::query()->create(['name' => 'Solvent cabinet', 'category' => 'Chemical', 'risk_level' => 'High']);

        $component = Livewire::actingAs($this->user(['admin.access', 'settings.manage', 'asset.manage']))
            ->test(BuildingDigitalTwin::class, ['building' => $building])
            ->call('selectRoom', $room->id)
            ->set('newAssetName', 'Acetone cabinet')
            ->set('newAssetTypeId', $type->id)
            ->set('newAssetValue', 800)
            ->call('addEquipment')
            ->assertHasNoErrors();

        $asset = Asset::query()->where('asset_name', 'Acetone cabinet')->sole();
        $this->assertSame($node->id, $asset->node_id);
        $component->assertSet('placingAssetId', $asset->id)->call('placeSensorAt', 0.3, 0.3)->assertHasNoErrors();
        $this->assertSame(0.3, (float) $asset->refresh()->map_x);
    }

    public function test_a_new_kind_of_equipment_is_named_on_the_building_page_and_an_animal_looks_like_a_cat(): void
    {
        $room = $this->room();
        $building = Building::query()->findOrFail($room->building_id);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/x.png', 'scan_source' => 'contour-import', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]);

        // No kinds exist yet: the form still shows, with "New kind".
        Livewire::actingAs($this->user(['admin.access', 'settings.manage', 'asset.manage']))
            ->test(BuildingDigitalTwin::class, ['building' => $building])
            ->assertSee('Add / edit')
            ->call('selectRoom', $room->id)
            ->assertSee('+ New kind')
            ->set('newAssetName', 'Lab cat')
            ->call('addEquipment')
            ->assertHasErrors(['newAssetName'])
            ->tap(fn () => $this->node($room, 'NODE-001'))
            ->set('newAssetTypeId', 'new')
            ->assertSee('New kind')
            ->call('addEquipment')
            ->assertHasErrors(['newKindName'])
            ->set('newKindName', 'Animal')
            ->set('newAssetValue', 0)
            ->call('addEquipment')
            ->assertHasNoErrors()
            ->assertSee('Lab cat added to '.$room->name);

        $type = AssetType::query()->where('name', 'Animal')->sole();
        $this->assertSame($type->id, Asset::query()->where('asset_name', 'Lab cat')->value('asset_type_id'));
        $this->assertSame('animal', app(\App\Services\AssetAppearanceService::class)->forType($type)['shape']);
        $this->assertSame('box', app(\App\Services\AssetAppearanceService::class)->forType(new AssetType(['name' => 'Catalyst oven', 'category' => 'General']))['shape']);
    }

    public function test_equipment_and_sensors_can_be_removed_from_the_room_panel_and_come_back(): void
    {
        $room = $this->room();
        $building = Building::query()->findOrFail($room->building_id);
        $node = $this->node($room, 'NODE-001');
        $busy = $this->node($room, 'NODE-002');
        $type = AssetType::query()->create(['name' => 'Solvent cabinet', 'category' => 'Chemical', 'risk_level' => 'High']);
        $asset = Asset::query()->create(['node_id' => $node->id, 'area_id' => $room->id, 'asset_type_id' => $type->id, 'asset_name' => 'Old cabinet', 'asset_type' => $type->name, 'location' => $room->name, 'estimated_value' => 10, 'asset_status' => 'Active']);
        AlertEvent::query()->create(['node_id' => $busy->id, 'alert_type' => 'High Smoke Level', 'severity_level' => 'High', 'alert_status' => 'New', 'triggered_at' => now()]);

        Livewire::actingAs($this->user(['admin.access', 'settings.manage', 'asset.manage']))
            ->test(BuildingDigitalTwin::class, ['building' => $building])
            ->call('selectRoom', $room->id)
            ->assertSee('Remove Old cabinet')
            ->assertSee('Remove NODE-001')
            ->call('removeAsset', $asset->id)
            ->assertSee('Old cabinet removed')
            ->call('removeSensor', $node->id)
            ->assertSee('NODE-001 removed from this room')
            ->call('removeSensor', $busy->id)
            ->assertHasErrors('removeSensor')
            ->assertSee('NODE-002 has an open alert');

        $this->assertSoftDeleted($asset);
        $this->assertSoftDeleted($node);
        $this->assertNotSoftDeleted($busy);

        Livewire::actingAs($this->user(['admin.access', 'sensor.manage']))
            ->test(SensorNodes::class)
            ->set('showDeleted', true)
            ->call('restore', $node->id);
        $this->assertNotSoftDeleted($node);
    }

    public function test_choosing_a_room_on_all_equipment_fills_in_its_sensor(): void
    {
        $room = $this->room();
        $node = $this->node($room, 'NODE-001');

        Livewire::actingAs($this->user(['admin.access', 'asset.manage']))->test('admin.assets')
            ->set('areaId', $room->id)
            ->assertSet('nodeId', $node->id);
    }

    public function test_every_room_view_carries_the_same_three_tabs(): void
    {
        $room = $this->room();
        $building = Building::query()->findOrFail($room->building_id);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/x.png', 'scan_source' => 'contour-import', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]);
        $manager = $this->user(['admin.access', 'dashboard.view', 'settings.manage']);

        foreach ([route('admin.buildings.rooms.twin-3d', [$building, $room]), route('admin.areas.twin', $room), route('admin.areas.twin.builder', $room)] as $url) {
            $this->actingAs($manager)->get($url)->assertOk()
                ->assertSee('data-room-views', false)
                ->assertSeeInOrder(['3D room', 'Floor map &amp; replays', 'Edit layout'], false);
        }
    }

    public function test_drills_are_planned_and_started_on_the_website_and_scored_against_targets_set_there(): void
    {
        $room = $this->room();
        $building = Building::query()->findOrFail($room->building_id);
        $plan = FloorPlan::query()->create(['building_id' => $building->id, 'name' => 'Ground', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/x.png', 'scan_source' => 'contour-import', 'status' => 'Published']);
        $plan->zones()->create(['area_id' => $room->id, 'name' => $room->name, 'zone_type' => 'Operational', 'geometry_role' => 'RoomBoundary', 'polygon' => [[0.1, 0.1], [0.5, 0.1], [0.5, 0.5], [0.1, 0.5]]]);
        $manager = $this->user(['admin.access', 'drill.view', 'drill.manage', 'settings.manage', 'dashboard.view']);

        $component = Livewire::actingAs($manager)->test('admin.drills')
            ->set('acknowledgementTarget', 45)
            ->call('saveTargets')
            ->assertHasNoErrors()
            ->set('planAreaId', $room->id)
            ->set('planScenario', SafetyDrill::SCENARIO_HIGH_TEMPERATURE)
            ->call('planDrill')
            ->assertHasNoErrors();

        $drill = SafetyDrill::query()->sole();
        $this->assertSame('Draft', $drill->status);
        $this->assertSame(45, SystemSetting::settingValue('safety_drill_training_profile')['acknowledgement_target_seconds']);
        // The room has no sensor yet, so the drill cannot be made ready, and the page says why.
        $component->call('markReady', $drill->id)->assertHasErrors(['readiness']);
        $this->assertSame('Draft', $drill->refresh()->status);
    }

    public function test_pages_no_longer_show_developer_commands_or_placeholders(): void
    {
        $admin = $this->user(['admin.access', 'alert.view', 'settings.manage', 'sensor.manage']);

        Livewire::actingAs($admin)->test('admin.shift-handovers')->assertDontSee('php artisan');
        Livewire::actingAs($admin)->test('admin.system-settings')->assertDontSee('PLANNED')->assertDontSee('before the ESP32 boards arrive');
    }

    private function room(): Area
    {
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);

        return Area::query()->create(['building_id' => $building->id, 'code' => 'BLD-SCI-R01', 'room_code' => 'R01', 'name' => 'Chemical Preparation Room', 'area_type' => 'Laboratory', 'floor' => 'Ground']);
    }

    /** @param array<string, mixed> $attributes */
    private function node(Area $room, string $code, array $attributes = []): SensorNode
    {
        return SensorNode::query()->create([
            'node_code' => $code, 'area_id' => $room->id, 'location' => $room->name,
            'temperature_threshold' => 45, 'smoke_threshold' => 450, 'flame_threshold' => true,
            'use_global_thresholds' => true, 'node_status' => 'Active', 'device_key_hash' => bcrypt('key'),
            ...$attributes,
        ]);
    }

    /** @param list<string> $permissions */
    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Review '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
