<div class="apple-profile-page">
    <header class="apple-profile-hero">
        <span class="apple-profile-avatar">{{ strtoupper(mb_substr($user->full_name ?: $user->name, 0, 1)) }}</span>
        <div>
            <h1>{{ $user->full_name ?: $user->name }}</h1>
            <p><span>{{ $user->role?->role_name ?? 'Administrator' }}</span><i></i>Online Now</p>
        </div>
    </header>

    <div class="apple-profile-grid">
    <section class="apple-profile-card">
        <header><h2>Personal Information</h2>@if (! $editingPersonalInformation)<button type="button" wire:click="editPersonalInformation"><i data-lucide="pencil"></i>Edit Details</button>@endif</header>
        @if ($editingPersonalInformation)
            <form class="apple-profile-form" wire:submit="savePersonalInformation">
                <label>Full Name<input wire:model="fullName" type="text">@error('fullName')<small>{{ $message }}</small>@enderror</label>
                <label>Staff ID<input wire:model="staffId" type="text">@error('staffId')<small>{{ $message }}</small>@enderror</label>
                <label>Email Address<input wire:model="email" type="email">@error('email')<small>{{ $message }}</small>@enderror</label>
                <label>Phone Number<input wire:model="phoneNumber" type="tel">@error('phoneNumber')<small>{{ $message }}</small>@enderror</label>
                <label>Department<input wire:model="department" type="text">@error('department')<small>{{ $message }}</small>@enderror</label>
                <label>Job Title<input wire:model="jobTitle" type="text">@error('jobTitle')<small>{{ $message }}</small>@enderror</label>
                <label>Emergency Contact Name<input wire:model="emergencyContactName" type="text">@error('emergencyContactName')<small>{{ $message }}</small>@enderror</label>
                <label>Emergency Contact Phone<input wire:model="emergencyContactPhone" type="tel">@error('emergencyContactPhone')<small>{{ $message }}</small>@enderror</label>
                <div><button type="button" wire:click="cancelPersonalInformationEdit">Cancel</button><button type="submit">Save Changes</button></div>
            </form>
        @else
            <dl>
                <div><dt>Full Name</dt><dd>{{ $user->full_name ?: $user->name }}</dd></div>
                <div><dt>Staff ID</dt><dd>{{ $user->staff_id ?: 'SL-ADM-'.str_pad((string) $user->id, 5, '0', STR_PAD_LEFT) }}</dd></div>
                <div><dt>Email Address</dt><dd>{{ $user->email }}</dd></div>
                <div><dt>Phone Number</dt><dd>{{ $user->phone_number ?: '--' }}</dd></div>
                <div><dt>Department</dt><dd>{{ $user->department ?: '--' }}</dd></div>
                <div><dt>Job Title</dt><dd>{{ $user->job_title ?: '--' }}</dd></div>
                <div><dt>Emergency Contact</dt><dd>{{ $user->emergency_contact_name ?: '--' }}</dd></div>
                <div><dt>Emergency Phone</dt><dd>{{ $user->emergency_contact_phone ?: '--' }}</dd></div>
            </dl>
        @endif
    </section>
    <aside class="apple-profile-card apple-profile-security">
        <header><h2>Security</h2></header>
        @if ($changingPassword)
            <form class="apple-profile-form" wire:submit="changePassword">
                <label>Current Password<input wire:model="currentPassword" type="password" autocomplete="current-password">@error('currentPassword')<small>{{ $message }}</small>@enderror</label>
                <label>New Password<input wire:model="newPassword" type="password" autocomplete="new-password">@error('newPassword')<small>{{ $message }}</small>@enderror</label>
                <label>Confirm New Password<input wire:model="newPasswordConfirmation" type="password" autocomplete="new-password">@error('newPasswordConfirmation')<small>{{ $message }}</small>@enderror</label>
                <div><button type="button" wire:click="cancelPasswordChange">Cancel</button><button type="submit">Update Password</button></div>
            </form>
        @else
            <button class="apple-security-action" type="button" wire:click="openPasswordForm"><i data-lucide="password"></i><span><b>Change Password</b><small>Keep your account protected.</small></span><i data-lucide="chevron-right"></i></button>
            <div class="apple-security-status"><i data-lucide="shield-check"></i><span><b>Password authentication</b><small>Two-factor authentication and passkeys are planned enhancements.</small></span></div>
        @endif
    </aside>
    </div>
    <section class="apple-profile-card apple-profile-permissions">
        <header><div><h2>Role</h2><p>Current access level: <b>{{ $user->role?->role_name ?? 'Administrator' }}</b></p></div></header>
        <p class="apple-empty-state">Role assignments are managed by a system administrator from Users &amp; Roles.</p>
    </section>
    <section class="apple-profile-card apple-profile-sessions">
        <header><div><h2>Session Management</h2><p>Track and manage your active logins across all devices.</p></div><button type="button" wire:click="signOutOtherSessions">Sign out of all other sessions</button></header>
        @error('sessionManagement')<small class="apple-profile-error">{{ $message }}</small>@enderror
        <article>
            <span><i data-lucide="monitor"></i></span>
            <div><b>Current browser session</b><small>{{ request()->userAgent() ?: 'Browser session' }} · {{ request()->ip() }}</small></div>
            <em>Online Now</em>
        </article>
    </section>
</div>
