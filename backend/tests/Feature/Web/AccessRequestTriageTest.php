<?php

namespace Tests\Feature\Web;

use App\Models\AccessRequest;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccessRequestTriageTest extends TestCase
{
    use RefreshDatabase;

    public function test_access_requests_can_be_filtered_by_status_identity_and_date(): void
    {
        $this->actingAs($this->administrator());
        $pending = AccessRequest::query()->create($this->requestData('Pending Applicant', 'pending@example.test', 'STAFF-P', 'Pending'));
        $approved = AccessRequest::query()->create($this->requestData('Approved Applicant', 'approved@example.test', 'STAFF-A', 'Approved'));
        $pending->forceFill(['created_at' => now()->subDay()])->save();
        $approved->forceFill(['created_at' => now()->subMonth()])->save();

        Livewire::test('admin.access-requests')
            ->assertSeeInOrder(['Pending Applicant', 'Approved Applicant'])
            ->set('status', 'Pending')
            ->assertSee('Pending Applicant')
            ->assertDontSee('Approved Applicant')
            ->set('status', 'All')
            ->set('search', 'STAFF-A')
            ->assertSee('Approved Applicant')
            ->assertDontSee('Pending Applicant')
            ->set('search', '')
            ->set('startDate', now()->subDays(2)->toDateString())
            ->set('endDate', now()->toDateString())
            ->assertSee('Pending Applicant')
            ->assertDontSee('Approved Applicant');
    }

    public function test_access_requests_are_paginated_for_large_queues(): void
    {
        $this->actingAs($this->administrator());
        foreach (range(1, 21) as $number) {
            AccessRequest::query()->create($this->requestData("Applicant {$number}", "applicant{$number}@example.test", "STAFF-{$number}", 'Pending'));
        }

        Livewire::test('admin.access-requests')
            ->assertViewHas('requests', fn ($requests): bool => $requests->total() === 21 && $requests->count() === 15)
            ->assertSee('admin-toolbar', false);
    }

    private function administrator(): User
    {
        $role = Role::query()->create(['role_name' => 'Super Admin', 'is_super_admin' => true, 'is_system_role' => true]);

        return User::factory()->create(['role_id' => $role->id, 'user_status' => 'Active']);
    }

    /** @return array<string, string> */
    private function requestData(string $name, string $email, string $staffId, string $status): array
    {
        return [
            'full_name' => $name,
            'email' => $email,
            'email_normalized' => strtolower($email),
            'phone_number' => '+60123456789',
            'phone_normalized' => '60123456789',
            'staff_id' => $staffId,
            'staff_id_normalized' => strtolower($staffId),
            'department' => 'Laboratory Safety',
            'status' => $status,
            'request_ip_hash' => hash('sha256', $email),
        ];
    }
}
