<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_active_user_can_log_in_and_retrieve_their_profile(): void
    {
        $user = User::factory()->create([
            'email' => 'admin@smartlab.test',
            'password' => 'password',
            'user_status' => 'Active',
        ]);

        $loginResponse = $this->postJson('/api/login', [
            'email' => 'admin@smartlab.test',
            'password' => 'password',
        ]);

        $token = $loginResponse
            ->assertOk()
            ->assertJsonPath('user.email', 'admin@smartlab.test')
            ->json('token');

        $this->assertNotEmpty($token);

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('email', $user->email);
    }

    public function test_an_authenticated_user_can_log_out(): void
    {
        $user = User::factory()->create(['user_status' => 'Active']);
        $token = $user->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/user')
            ->assertUnauthorized();
    }
}
