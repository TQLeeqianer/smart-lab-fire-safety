<?php

namespace App\Livewire\Admin;

use App\Services\ActivityLogger;
use App\Support\SafetyLanguage;
use Illuminate\View\View;
use Livewire\Component;

/**
 * A student's or lecturer's own settings on their phone: who they are, whom to call if they are hurt, and the
 * language the alarm and their classes use. Name, ID and email are shown but changed on the full profile page.
 */
class MySettings extends Component
{
    public string $phoneNumber = '';

    public string $emergencyContactName = '';

    public string $emergencyContactPhone = '';

    public bool $editing = false;

    public bool $saved = false;

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);
        $this->phoneNumber = $user->phone_number ?? '';
        $this->emergencyContactName = $user->emergency_contact_name ?? '';
        $this->emergencyContactPhone = $user->emergency_contact_phone ?? '';
    }

    /** Remembered on the account, so the Android app uses it too. */
    public function setLanguage(string $language): void
    {
        abort_unless(isset(SafetyLanguage::SUPPORTED[$language]), 422);
        auth()->user()->update(['language' => $language]);
        $this->saved = false;
    }

    public function edit(): void
    {
        $this->editing = true;
        $this->saved = false;
    }

    public function cancel(): void
    {
        $this->mount();
        $this->resetValidation();
        $this->editing = false;
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'phoneNumber' => ['nullable', 'string', 'max:30'],
            'emergencyContactName' => ['nullable', 'string', 'max:255'],
            'emergencyContactPhone' => ['nullable', 'string', 'max:30'],
        ]);
        $user = auth()->user();
        $user->update([
            'phone_number' => trim($data['phoneNumber']) ?: null,
            'emergency_contact_name' => trim($data['emergencyContactName']) ?: null,
            'emergency_contact_phone' => trim($data['emergencyContactPhone']) ?: null,
        ]);
        $activityLogger->record('profile.updated', $user, ['fields' => ['phone_number', 'emergency_contact_name', 'emergency_contact_phone']], $user);
        $this->editing = false;
        $this->saved = true;
    }

    public function render(): View
    {
        $user = auth()->user()->load('role');
        $language = SafetyLanguage::for($user, request()->header('Accept-Language'));
        $t = __('safety.settings', [], $language);
        $role = $user->role?->role_name;

        return view('livewire.admin.my-settings', [
            'user' => $user,
            'language' => $language,
            'languages' => SafetyLanguage::SUPPORTED,
            't' => $t,
            'role' => $role ? ($t['role_'.strtolower($role)] ?? $role) : null,
            'details' => [
                'staff_id' => $user->staff_id,
                'email' => $user->email,
                'department' => $user->department,
                'phone' => $user->phone_number,
                'contact_name' => $user->emergency_contact_name,
                'contact_phone' => $user->emergency_contact_phone,
            ],
        ]);
    }
}
