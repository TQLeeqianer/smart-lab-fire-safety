<?php

namespace Tests\Feature\Web;

use App\Mail\ScheduledReportMail;
use App\Models\AlertEvent;
use App\Models\Area;
use App\Models\DutyRoster;
use App\Models\FloorPlan;
use App\Models\MaintenanceTicket;
use App\Models\NotificationLog;
use App\Models\NotificationRecipient;
use App\Models\Permission;
use App\Models\Role;
use App\Models\ScheduledReport;
use App\Models\SensorNode;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AlertEscalationService;
use App\Services\DutyAttendanceService;
use App\Services\MaintenanceTicketService;
use App\Services\TelegramNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class DesignDecisionsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_floor_plans_are_draft_or_published_and_publishing_needs_mapped_rooms(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'settings.manage']));
        $plan = FloorPlan::query()->create(['name' => 'Ground', 'location' => 'Block A', 'image_path' => 'floor-plans/a.png', 'scan_source' => 'manual', 'status' => 'Ready']);
        $this->assertSame(FloorPlan::STATUS_DRAFT, $plan->fresh()->status);

        Livewire::test('admin.operations-management')
            ->call('setFloorPlanStatus', $plan->id, FloorPlan::STATUS_PUBLISHED)
            ->assertHasErrors('floorPlanStatus');
        $this->assertSame(FloorPlan::STATUS_DRAFT, $plan->fresh()->status);
    }

    public function test_a_recovered_sensor_closes_its_automatic_offline_ticket(): void
    {
        $node = $this->node('NODE-REC');
        $ticket = MaintenanceTicket::query()->create(['sensor_node_id' => $node->id, 'title' => 'Sensor node offline', 'description' => 'No heartbeat.', 'priority' => 'High', 'status' => 'Open']);

        app(MaintenanceTicketService::class)->resolveForRecoveredNode($node);

        $this->assertSame('Resolved', $ticket->fresh()->status);
        $this->assertNotNull($ticket->fresh()->resolved_at);
    }

    public function test_alerts_go_to_fixed_recipients_and_whoever_is_on_duty(): void
    {
        Carbon::setTestNow(Carbon::parse('2099-03-02 10:00', config('app.operational_timezone')));
        $onDuty = $this->userWithPermissions(['alert.acknowledge']);
        $offDuty = $this->userWithPermissions(['alert.acknowledge']);
        DutyRoster::query()->create(['user_id' => $onDuty->id, 'shift_date' => '2099-03-02', 'start_time' => '08:00', 'end_time' => '16:00', 'roster_status' => 'Scheduled']);
        NotificationRecipient::query()->create(['display_name' => 'Safety group', 'telegram_chat_id' => 'fixed', 'minimum_severity' => 'Low', 'is_active' => true]);
        NotificationRecipient::query()->create(['display_name' => 'Escalation desk', 'telegram_chat_id' => 'escalation', 'minimum_severity' => 'Low', 'receive_escalations_only' => true, 'is_active' => true]);
        NotificationRecipient::query()->create(['user_id' => $onDuty->id, 'display_name' => 'On duty', 'telegram_chat_id' => 'on-duty', 'minimum_severity' => 'Low', 'is_active' => true]);
        NotificationRecipient::query()->create(['user_id' => $offDuty->id, 'display_name' => 'Off duty', 'telegram_chat_id' => 'off-duty', 'minimum_severity' => 'Low', 'is_active' => true]);
        $alert = $this->alert($this->node('NODE-TG'));

        app(TelegramNotificationService::class)->send($alert);
        $this->assertEqualsCanonicalizing(['fixed', 'on-duty'], NotificationLog::query()->pluck('telegram_chat_id')->all());

        NotificationLog::query()->delete();
        app(TelegramNotificationService::class)->send($alert, true);
        $this->assertEqualsCanonicalizing(['escalation', 'on-duty'], NotificationLog::query()->pluck('telegram_chat_id')->all());
    }

    public function test_rostering_follows_the_acknowledge_permission_instead_of_a_role_name(): void
    {
        $responder = $this->userWithPermissions(['alert.acknowledge']);
        $viewer = $this->userWithPermissions(['alert.view']);

        $this->assertTrue($responder->isDutyEligible());
        $this->assertFalse($viewer->isDutyEligible());
    }

    public function test_the_sensor_form_shows_override_fields_and_the_api_threshold_save_is_an_override(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'sensor.manage']));
        SystemSetting::putValue('sensor_thresholds', ['temperature_threshold' => 52, 'smoke_threshold' => 500, 'flame_threshold' => true]);

        Livewire::test('admin.sensor-nodes')
            ->call('create')
            ->assertSee('52 &deg;C', false)
            ->set('useGlobalThresholds', false)
            ->assertSet('temperatureThreshold', 52.0)
            ->assertSee('Override for this node only');

        $node = $this->node('NODE-API');
        $node->update(['use_global_thresholds' => true, 'area_id' => Area::query()->create(['code' => 'LAB-API', 'name' => 'API Lab', 'area_type' => 'Laboratory'])->id]);
        Sanctum::actingAs($this->userWithPermissions(['admin.access', 'sensor.manage']));
        $this->putJson("/api/sensor-nodes/{$node->id}/thresholds", ['area_id' => $node->area_id, 'node_code' => $node->node_code, 'smoke_threshold' => 300, 'temperature_threshold' => 38, 'flame_threshold' => true, 'node_status' => 'Active'])
            ->assertOk()
            ->assertJsonPath('use_global_thresholds', false);
    }

    public function test_scheduled_reports_email_only_the_period_and_skip_demo_alerts(): void
    {
        Mail::fake();
        Storage::fake('local');
        Carbon::setTestNow(Carbon::parse('2099-03-15 08:00', config('app.operational_timezone')));
        $node = $this->node('NODE-RPT');
        $inPeriod = $this->alert($node, ['triggered_at' => Carbon::parse('2099-03-10 09:00', config('app.operational_timezone'))->utc()]);
        $this->alert($node, ['triggered_at' => Carbon::parse('2099-03-01 09:00', config('app.operational_timezone'))->utc()]);
        $this->alert($node, ['triggered_at' => Carbon::parse('2099-03-11 09:00', config('app.operational_timezone'))->utc(), 'source' => 'simulation']);
        $report = ScheduledReport::query()->create(['created_by' => $this->userWithPermissions(['report.export'])->id, 'name' => 'Weekly Safety', 'frequency' => 'weekly', 'format' => 'excel', 'recipient_email' => 'safety@example.test', 'is_active' => true]);

        Artisan::call('reports:run-scheduled');

        Mail::assertSent(ScheduledReportMail::class, fn (ScheduledReportMail $mail): bool => $mail->hasTo('safety@example.test') && $mail->totalAlerts === 1 && str_ends_with($mail->fileName, '.csv'));
        $csv = Storage::disk('local')->get($report->runs()->sole()->artifact_path);
        $this->assertSame(2, count(array_filter(explode("\n", $csv))));
        $this->assertStringContainsString((string) $inPeriod->id, $csv);
        $this->assertStringContainsString('2099-03-10 09:00:00', $csv);
    }

    public function test_demo_alerts_do_not_count_on_the_dashboard_or_escalate(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'dashboard.view']));
        $demo = $this->alert($this->node('NODE-DEMO'), ['source' => 'simulation', 'triggered_at' => now()->subMinutes(10)]);

        Livewire::test('admin.dashboard')->assertViewHas('openAlertCount', 0);
        $this->assertSame(0, app(AlertEscalationService::class)->escalateOutstandingAlerts());
        $this->assertNull($demo->fresh()->escalated_at);
    }

    public function test_telegram_first_setup_does_not_need_a_gemini_key(): void
    {
        Http::fake(['https://api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['username' => 'safelab_bot']])]);
        $this->actingAs($this->userWithPermissions(['admin.access', 'settings.manage']));

        Livewire::test('admin.system-settings')
            ->set('telegramName', 'SafeLab Bot')
            ->set('telegramDefaultChatId', '-100123')
            ->set('telegramBotToken', '123456:telegram-token')
            ->call('saveTelegramSettings')
            ->assertHasNoErrors();
    }

    public function test_past_shifts_are_rejected_and_cancelled_shifts_cannot_be_clocked_into(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'roster.manage']));
        $person = $this->userWithPermissions(['alert.acknowledge']);

        Livewire::test('admin.duty-roster')
            ->call('openForm')
            ->set('userId', $person->id)
            ->set('shiftDate', today(config('app.operational_timezone'))->subDay()->toDateString())
            ->set('startTime', '08:00')
            ->set('endTime', '16:00')
            ->call('save')
            ->assertHasErrors('shiftDate')
            ->set('shiftDate', today(config('app.operational_timezone'))->addDay()->toDateString())
            ->set('startTime', '22:00')
            ->set('endTime', '22:00')
            ->call('save')
            ->assertHasErrors('endTime')
            // An end time before the start time is a night shift that ends the next morning.
            ->set('endTime', '06:00')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue(DutyRoster::query()->where('start_time', '22:00:00')->sole()->isOvernight());

        $cancelled = DutyRoster::query()->create(['user_id' => $person->id, 'shift_date' => today(config('app.operational_timezone'))->toDateString(), 'start_time' => '00:00', 'end_time' => '23:59', 'roster_status' => 'Inactive']);
        $this->expectException(ValidationException::class);
        app(DutyAttendanceService::class)->clockIn($cancelled, $person);
    }

    public function test_changing_email_needs_the_current_password_and_a_new_password_signs_out_other_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->userWithPermissions(['admin.access']);
        $this->actingAs($user);
        DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

        Livewire::test('admin.profile')
            ->assertSet('staffId', '')
            ->set('email', 'new-address@example.test')
            ->call('savePersonalInformation')
            ->assertHasErrors('emailPassword')
            ->set('emailPassword', 'password')
            ->call('savePersonalInformation')
            ->assertHasNoErrors();
        $this->assertSame('new-address@example.test', $user->fresh()->email);

        Livewire::test('admin.profile')
            ->set('currentPassword', 'password')
            ->set('newPassword', 'new-password-123')
            ->set('newPasswordConfirmation', 'new-password-123')
            ->call('changePassword')
            ->assertHasNoErrors();
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device']);
    }

    public function test_resending_a_delivered_notification_is_explained_not_audited(): void
    {
        $this->actingAs($this->userWithPermissions(['admin.access', 'audit.view']));
        $log = $this->alert($this->node('NODE-LOG'))->notifications()->create(['telegram_chat_id' => '1', 'message_status' => 'sent', 'sent_at' => now()]);

        Livewire::test('admin.notification-logs')
            ->call('retry', $log->id)
            ->assertHasErrors('retry');
        $this->assertDatabaseMissing('activity_logs', ['action' => 'notification.retried']);
    }

    /** @param array<string, mixed> $attributes */
    private function alert(SensorNode $node, array $attributes = []): AlertEvent
    {
        return AlertEvent::query()->create([
            'node_id' => $node->id,
            'alert_type' => 'High Temperature',
            'severity_level' => 'High',
            'alert_status' => 'New',
            'triggered_at' => now(),
            ...$attributes,
        ]);
    }

    private function node(string $code): SensorNode
    {
        return SensorNode::query()->create(['node_code' => $code, 'location' => 'Main Laboratory', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active']);
    }

    /** @param list<string> $permissions */
    private function userWithPermissions(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Decision '.uniqid()]);
        foreach ($permissions as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
