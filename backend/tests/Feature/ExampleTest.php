<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_root_opens_the_admin_entry_point(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/admin/login');
    }
}
