<?php

namespace Tests\Feature\Web;

use App\Models\Permission;
use App\Models\Role;
use App\Models\SafetyDrill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ResponsePagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_drills_page_lists_drills_with_their_results(): void
    {
        $admin = $this->user(['dashboard.view', 'settings.manage', 'alert.view', 'drill.view']);
        $completed = SafetyDrill::factory()->create(['status' => 'Completed', 'scenario' => SafetyDrill::SCENARIO_FLAME_DETECTED, 'scorecard_snapshot' => ['total' => 86, 'label' => 'Strong response', 'dimensions' => []], 'started_at' => now()->subDay()]);
        $running = SafetyDrill::factory()->create(['status' => 'Running', 'started_at' => now()]);

        $this->actingAs($admin)->get(route('admin.drills'))
            ->assertOk()
            ->assertSee('Flame Detected')
            ->assertSee($completed->reference)
            ->assertSee('86 / 100')
            ->assertSee(route('admin.safety-drills.scorecard', $completed), false)
            ->assertSee(route('admin.areas.twin', $running->area_id).'?drill='.$running->id, false)
            ->assertSee('aria-label="Response sections"', false)
            ->assertDontSee('Duty roster');

        Livewire::actingAs($admin)->test('admin.drills')
            ->set('status', 'Running')
            ->assertSee($running->reference)
            ->assertDontSee($completed->reference);

        $this->actingAs($admin)->get(route('admin.safety-drills.scorecard', $completed))
            ->assertOk()->assertSee('href="'.route('admin.drills').'">Drills</a>', false);
    }

    public function test_drills_need_drill_access(): void
    {
        $this->actingAs($this->user(['dashboard.view', 'alert.view']))->get(route('admin.drills'))->assertForbidden();
    }

    public function test_repairs_has_its_own_page_inside_response(): void
    {
        $admin = $this->user(['dashboard.view', 'settings.manage', 'alert.view', 'roster.manage', 'drill.view']);

        $this->actingAs($admin)->get(route('admin.repairs'))
            ->assertOk()
            ->assertSee('<h1>Repairs</h1>', false)
            ->assertSee('aria-current="page" ><i data-lucide="wrench"></i><span>Repairs</span>', false)
            ->assertSee('No maintenance tickets.');

        $this->actingAs($admin)->get(route('admin.alerts'))
            ->assertOk()
            ->assertSee('aria-label="Response sections"', false)
            ->assertSee(route('admin.repairs'), false);

        $this->actingAs($this->user(['dashboard.view', 'alert.view']))->get(route('admin.repairs'))->assertForbidden();
    }

    private function user(array $permissions): User
    {
        $role = Role::query()->create(['role_name' => 'Response Tester '.uniqid()]);
        foreach (['admin.access', ...$permissions] as $name) {
            $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => $name]));
        }

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }
}
