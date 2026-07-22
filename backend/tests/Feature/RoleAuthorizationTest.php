<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_duty_personnel_cannot_create_assets(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        Sanctum::actingAs(User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']));

        $this->postJson('/api/assets', [])->assertForbidden();
    }
}
