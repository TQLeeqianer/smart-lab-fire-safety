<?php

namespace Tests\Feature\Web;

use App\Models\Building;
use App\Models\FloorPlan;
use App\Models\MaintenanceTicket;
use App\Models\NotificationRecipient;
use App\Models\Role;
use App\Models\ScheduledReport;
use App\Models\SensorNode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class AdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_operations_page_exposes_all_four_management_areas(): void
    {
        // The page itself now redirects to Places; the shared component still renders every section.
        $this->actingAs($this->administrator());
        Livewire::test('admin.operations-management')
            ->assertSee('Buildings & Rooms')
            ->assertSee('Maintenance')
            ->assertSee('Recipients')
            ->assertSee('Scheduled Reports')
            ->assertSee('Camera-generated layouts are planned for a future phase.');
    }

    public function test_operations_forms_use_dedicated_responsive_layouts(): void
    {
        $this->actingAs($this->administrator());

        Livewire::test('admin.operations-management')
            ->assertSeeHtml('apple-operations-form--floor-plans')
            ->set('tab', 'maintenance')
            ->assertSeeHtml('apple-operations-form--maintenance')
            ->set('tab', 'recipients')
            ->assertSeeHtml('apple-operations-form--recipients')
            ->assertSeeHtml('apple-operations-toggle')
            ->set('tab', 'scheduled-reports')
            ->assertSeeHtml('apple-operations-form--scheduled-reports')
            ->assertSeeHtml('apple-operations-toggle');
    }

    public function test_floor_plans_have_create_update_and_delete_actions(): void
    {
        $this->actingAs($this->administrator());
        Livewire::test('admin.operations-management')
            ->set('floorPlanName', 'Level One')
            ->set('floorPlanLocation', 'Main Laboratory')
            ->call('saveFloorPlan')
            ->assertHasNoErrors();

        $plan = FloorPlan::query()->firstOrFail();
        Livewire::test('admin.operations-management')
            ->call('editFloorPlan', $plan->id)
            ->set('floorPlanName', 'Ground Floor')
            ->call('saveFloorPlan')
            ->call('deleteFloorPlan', $plan->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('floor_plans', ['id' => $plan->id]);
    }

    public function test_plan_replacement_requires_confirmation_and_published_plan_requires_zone(): void
    {
        Storage::fake('public');
        $admin = $this->administrator();
        $this->actingAs($admin);
        $building = Building::query()->create(['code' => 'BLD-SCI', 'name' => 'Science Block']);
        Storage::disk('public')->put('floor-plans/old.png', 'old');
        $plan = $building->floorPlans()->create(['name' => 'Science Block Ground Floor Plan', 'floor_label' => 'Ground', 'location' => $building->name, 'image_path' => 'floor-plans/old.png', 'scan_source' => 'manual', 'status' => 'Published', 'created_by' => $admin->id]);

        Livewire::test('admin.operations-management')
            ->set('planBuildingId', $building->id)
            ->set('planFloorLabel', 'Ground')
            ->set('planImage', UploadedFile::fake()->create('new.png', 20, 'image/png'))
            ->call('uploadAreaPlan')
            ->assertHasErrors('planReplacementConfirmed');

        Livewire::test('admin.operations-management')
            ->set('planBuildingId', $building->id)
            ->set('planFloorLabel', 'Ground')
            ->set('planReplacementConfirmed', true)
            ->set('planImage', UploadedFile::fake()->create('new.png', 20, 'image/png'))
            ->call('uploadAreaPlan')
            ->assertHasNoErrors();

        Storage::disk('public')->assertMissing('floor-plans/old.png');
        $this->assertSame('Draft', $plan->fresh()->status);

        Livewire::test('admin.operations-management')
            ->call('setFloorPlanStatus', $plan->id, 'Published')
            ->assertHasErrors('floorPlanStatus');

        $plan->zones()->create(['name' => 'Workbench', 'polygon' => [[.1, .1], [.8, .1], [.5, .8]]]);
        Livewire::test('admin.operations-management')
            ->call('setFloorPlanStatus', $plan->id, 'Published')
            ->assertHasNoErrors();

        $this->assertSame('Published', $plan->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'floor_plan.status_changed']);
    }

    public function test_maintenance_tickets_have_create_update_and_delete_actions(): void
    {
        $admin = $this->administrator();
        $this->actingAs($admin);
        $node = SensorNode::query()->create($this->nodeAttributes('NODE-MAINT'));

        Livewire::test('admin.operations-management')
            ->set('ticketNodeId', $node->id)
            ->set('ticketTitle', 'Inspect smoke sensor')
            ->set('ticketPriority', 'High')
            ->call('saveTicket')
            ->assertHasNoErrors();

        $ticket = MaintenanceTicket::query()->firstOrFail();
        Livewire::test('admin.operations-management')
            ->call('editTicket', $ticket->id)
            ->set('ticketStatus', 'Resolved')
            ->call('saveTicket')
            ->call('deleteTicket', $ticket->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('maintenance_tickets', ['id' => $ticket->id]);
    }

    public function test_notification_recipients_have_create_update_and_delete_actions(): void
    {
        $this->actingAs($this->administrator());
        Livewire::test('admin.operations-management')
            ->set('recipientName', 'Safety Group')
            ->set('recipientChatId', '-100123456')
            ->set('recipientMinimumSeverity', 'High')
            ->call('saveRecipient')
            ->assertHasNoErrors();

        $recipient = NotificationRecipient::query()->firstOrFail();
        Livewire::test('admin.operations-management')
            ->call('editRecipient', $recipient->id)
            ->set('recipientName', 'Emergency Group')
            ->call('saveRecipient')
            ->call('deleteRecipient', $recipient->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('notification_recipients', ['id' => $recipient->id]);
    }

    public function test_scheduled_reports_have_crud_and_a_real_execution_record(): void
    {
        Storage::fake('local');
        $admin = $this->administrator();
        $this->actingAs($admin);

        Livewire::test('admin.operations-management')
            ->set('reportName', 'Weekly Safety Summary')
            ->set('reportFrequency', 'weekly')
            ->set('reportFormat', 'pdf')
            ->set('reportEmail', 'safety@example.test')
            ->call('saveScheduledReport')
            ->assertHasNoErrors();

        $report = ScheduledReport::query()->firstOrFail();
        Artisan::call('reports:run-scheduled');
        $this->assertDatabaseHas('scheduled_report_runs', [
            'scheduled_report_id' => $report->id,
            'status' => 'generated',
        ]);
        $path = $report->runs()->firstOrFail()->artifact_path;
        Storage::disk('local')->assertExists($path);
        $this->assertStringEndsWith('.pdf', $path);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($path));

        Livewire::test('admin.operations-management')
            ->call('editScheduledReport', $report->id)
            ->set('reportFrequency', 'monthly')
            ->call('saveScheduledReport')
            ->call('deleteScheduledReport', $report->id)
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('scheduled_reports', ['id' => $report->id]);
    }

    private function administrator(): User
    {
        return User::factory()->create([
            'role_id' => Role::query()->firstOrCreate(['role_name' => 'System Administrator'])->id,
            'user_status' => 'Active',
        ]);
    }

    /** @return array<string, mixed> */
    private function nodeAttributes(string $code): array
    {
        return ['node_code' => $code, 'location' => 'Main Laboratory', 'smoke_threshold' => 400, 'temperature_threshold' => 40, 'flame_threshold' => true, 'node_status' => 'Active'];
    }
}
