<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PersonnelApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_authenticated_user_can_view_active_personnel(): void
    {
        $administratorRole = Role::query()->create(['role_name' => 'System Administrator']);
        Sanctum::actingAs(User::factory()->create(['user_status' => 'Active', 'role_id' => $administratorRole->id]));
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        User::factory()->create([
            'role_id' => $role->id,
            'full_name' => 'Duty Personnel',
            'user_status' => 'Active',
        ]);

        $this->getJson('/api/personnel')
            ->assertOk()
            ->assertJsonPath('data.0.full_name', 'Duty Personnel')
            ->assertJsonPath('data.0.role.role_name', 'Duty Personnel');
    }
}
