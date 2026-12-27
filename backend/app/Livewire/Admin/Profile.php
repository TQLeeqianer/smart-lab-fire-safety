<?php

namespace App\Livewire\Admin;

use App\Services\ActivityLogger;
use App\Services\SignInSecurity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Component;

class Profile extends Component
{
    public string $fullName = '';

    public string $email = '';

    public string $phoneNumber = '';

    public string $staffId = '';

    public string $department = '';

    public string $jobTitle = '';

    public string $emergencyContactName = '';

    public string $emergencyContactPhone = '';

    public string $currentPassword = '';

    public string $emailPassword = '';

    public string $newPassword = '';

    public string $newPasswordConfirmation = '';

    public bool $editingPersonalInformation = false;

    public bool $changingPassword = false;

    public function mount(): void
    {
        $user = auth()->user();

        $this->fullName = $user->full_name ?: $user->name;
        $this->email = $user->email;
        $this->phoneNumber = $user->phone_number ?? '';
        $this->staffId = $user->staff_id ?? '';
        $this->department = $user->department ?? '';
        $this->jobTitle = $user->job_title ?? '';
        $this->emergencyContactName = $user->emergency_contact_name ?? '';
        $this->emergencyContactPhone = $user->emergency_contact_phone ?? '';
    }

    public function editPersonalInformation(): void
    {
        $this->editingPersonalInformation = true;
    }

    public function cancelPersonalInformationEdit(): void
    {
        $this->mount();
        $this->emailPassword = '';
        $this->resetValidation();
        $this->editingPersonalInformation = false;
    }

    public function savePersonalInformation(ActivityLogger $activityLogger): void
    {
        $validated = $this->validate([
            'fullName' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore(auth()->id())],
            'phoneNumber' => ['nullable', 'string', 'max:30'],
            'staffId' => ['nullable', 'string', 'max:50', Rule::unique('users', 'staff_id')->ignore(auth()->id())],
            'department' => ['nullable', 'string', 'max:120'],
            'jobTitle' => ['nullable', 'string', 'max:120'],
            'emergencyContactName' => ['nullable', 'string', 'max:255'],
            'emergencyContactPhone' => ['nullable', 'string', 'max:30'],
        ]);

        $user = auth()->user();
        $emailChanged = strcasecmp($validated['email'], $user->email) !== 0;
        if ($emailChanged) {
            // The email is the sign-in name, so changing it needs the same proof as a password change.
            $this->validate(['emailPassword' => ['required', function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                if (! Hash::check($value, $user->password)) {
                    $fail('The current password is incorrect.');
                }
            }]], ['emailPassword.required' => 'Enter your current password to change your email address.']);
        }
        $user->update([
            'name' => $validated['fullName'],
            'full_name' => $validated['fullName'],
            'email' => $validated['email'],
            'phone_number' => $validated['phoneNumber'] ?: null,
            'staff_id' => $validated['staffId'] ?: null,
            'department' => $validated['department'] ?: null,
            'job_title' => $validated['jobTitle'] ?: null,
            'emergency_contact_name' => $validated['emergencyContactName'] ?: null,
            'emergency_contact_phone' => $validated['emergencyContactPhone'] ?: null,
        ]);
        $activityLogger->record('profile.updated', $user, [
            'fields' => ['full_name', 'email', 'phone_number', 'staff_id', 'department', 'job_title', 'emergency_contact_name', 'emergency_contact_phone'],
        ], $user);

        $this->emailPassword = '';
        $this->editingPersonalInformation = false;
        $this->dispatch('profile-saved');
    }

    public function openPasswordForm(): void
    {
        $this->changingPassword = true;
    }

    public function cancelPasswordChange(): void
    {
        $this->reset('currentPassword', 'newPassword', 'newPasswordConfirmation');
        $this->resetValidation();
        $this->changingPassword = false;
    }

    public function changePassword(ActivityLogger $activityLogger): void
    {
        $this->validate([
            'currentPassword' => ['required', function (string $attribute, mixed $value, \Closure $fail): void {
                if (! Hash::check($value, auth()->user()->password)) {
                    $fail('The current password is incorrect.');
                }
            }],
            'newPassword' => ['required', 'string', 'min:8', 'same:newPasswordConfirmation'],
            'newPasswordConfirmation' => ['required', 'string'],
        ]);

        $user = auth()->user();
        $user->update(['password' => $this->newPassword]);
        $user->tokens()->delete();
        // Anyone signed in elsewhere with the old password is signed out; this browser stays signed in.
        $this->deleteOtherWebSessions();
        $activityLogger->record('password.changed', $user, ['other_sessions_signed_out' => true], $user);

        $this->cancelPasswordChange();
        $this->dispatch('password-changed');
    }

    public function signOutOtherSessions(ActivityLogger $activityLogger): void
    {
        if (config('session.driver') !== 'database') {
            $this->addError('sessionManagement', 'Other session management requires the database session driver.');

            return;
        }

        $this->deleteOtherWebSessions();
        $user = auth()->user();
        $user->tokens()->delete();
        $activityLogger->record('sessions.revoked', $user, ['scope' => 'other_web_sessions_and_mobile_tokens'], $user);

        $this->dispatch('other-sessions-signed-out');
    }

    private function deleteOtherWebSessions(): void
    {
        // Other devices that chose "Keep me signed in" hold the old token; this one gets the new token.
        $user = auth()->user();
        $user->setRememberToken(Str::random(60));
        $user->save();
        if (request()->cookies->has(Auth::guard('web')->getRecallerName())) {
            Auth::guard('web')->login($user, true);
        }

        if (config('session.driver') !== 'database') {
            return;
        }

        DB::table(config('session.table'))
            ->where('user_id', auth()->id())
            ->where('id', '!=', session()->getId())
            ->delete();
    }

    public function render(): View
    {
        $signIns = app(SignInSecurity::class);
        $user = auth()->user()->load('role');

        return view('livewire.admin.profile', ['user' => $user, 'signIns' => $signIns->recentFor($user), 'failedSince' => $signIns->failuresSinceLastVisit($user)]);
    }
}
