<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_user_can_log_in_and_retrieve_their_profile(): void
    {
        $role = Role::query()->create(['role_name' => 'Duty Personnel']);
        $role->permissions()->attach(Permission::query()->firstOrCreate(['name' => 'alert.view']));
        $user = User::factory()->create([
            'email' => 'admin@smartlab.test',
            'password' => 'password',
            'user_status' => 'Active',
            'role_id' => $role->id,
        ]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'admin@smartlab.test',
            'password' => 'password',
        ]);

        $token = $loginResponse
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@smartlab.test')
            ->assertJsonPath('user.permissions.0', 'alert.view')
            ->json('token');

        $this->assertNotEmpty($token);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'auth.mobile_login',
        ]);

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', $user->email)
            ->assertJsonPath('permissions.0', 'alert.view');
    }

    public function test_login_attempts_are_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'unknown@example.test',
                'password' => 'incorrect-password',
            ])->assertUnauthorized();
        }

        $this->postJson('/api/login', [
            'email' => 'unknown@example.test',
            'password' => 'incorrect-password',
        ])->assertTooManyRequests();
    }

    public function test_a_whole_class_on_one_wifi_can_sign_in_at_the_same_time(): void
    {
        // Everyone on the campus network reaches the server from the same address.
        foreach (range(1, 12) as $number) {
            User::factory()->create(['email' => "student{$number}@example.test"]);
            $status = $this->postJson('/api/login', ['email' => "student{$number}@example.test", 'password' => 'password', 'device_name' => 'phone'])->status();
            $this->assertNotSame(429, $status, "Person {$number} was turned away.");
            auth()->forgetGuards();
        }

        // One person trying many accounts is still stopped.
        foreach (range(13, 60) as $number) {
            $this->postJson('/api/login', ['email' => "guess{$number}@example.test", 'password' => 'wrong']);
        }
        $this->postJson('/api/login', ['email' => 'guess61@example.test', 'password' => 'wrong'])->assertTooManyRequests();
    }

    public function test_an_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create(['user_status' => 'Active']);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'auth.mobile_logout',
        ]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }

    public function test_an_authenticated_user_can_update_their_own_profile(): void
    {
        $user = User::factory()->create([
            'full_name' => 'Original Name',
            'phone_number' => '+60111111111',
        ]);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/user', [
                'full_name' => 'Updated Name',
                'phone_number' => '+60123456789',
                'staff_id' => 'SL-DUTY-0012',
                'department' => 'Laboratory Safety',
                'job_title' => 'Duty Safety Officer',
                'emergency_contact_name' => 'Emergency Desk',
                'emergency_contact_phone' => '+6071234567',
            ])
            ->assertOk()
            ->assertJsonPath('full_name', 'Updated Name')
            ->assertJsonPath('phone_number', '+60123456789')
            ->assertJsonPath('department', 'Laboratory Safety')
            ->assertJsonPath('job_title', 'Duty Safety Officer');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'Updated Name',
            'full_name' => 'Updated Name',
            'phone_number' => '+60123456789',
            'staff_id' => 'SL-DUTY-0012',
            'department' => 'Laboratory Safety',
            'job_title' => 'Duty Safety Officer',
            'emergency_contact_name' => 'Emergency Desk',
            'emergency_contact_phone' => '+6071234567',
        ]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'profile.updated',
        ]);
    }

    public function test_an_authenticated_user_can_change_their_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
            'user_status' => 'Active',
        ]);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/user/password', [
                'current_password' => 'old-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertNoContent();

        $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'password.changed',
        ]);
    }

    public function test_changing_the_password_signs_out_other_phones(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
            'user_status' => 'Active',
        ]);
        $thisPhone = $user->createToken('mobile')->plainTextToken;
        $lostPhone = $user->createToken('mobile')->plainTextToken;

        $this->withToken($thisPhone)
            ->putJson('/api/user/password', [
                'current_password' => 'old-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertNoContent();

        $this->assertSame(1, $user->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($lostPhone)->getJson('/api/user')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($thisPhone)->getJson('/api/user')->assertOk();
    }

    public function test_password_change_rejects_an_incorrect_current_password(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('old-password'),
            'user_status' => 'Active',
        ]);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/user/password', [
                'current_password' => 'incorrect-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('current_password');
    }

    public function test_an_inactive_user_cannot_use_an_existing_api_token(): void
    {
        $user = User::factory()->create(['user_status' => 'Active']);
        $token = $user->createToken('mobile')->plainTextToken;
        $user->update(['user_status' => 'Inactive']);

        $this->withToken($token)->getJson('/api/user')->assertForbidden();
    }
}
