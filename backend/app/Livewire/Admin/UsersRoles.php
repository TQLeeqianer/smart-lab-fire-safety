<?php

namespace App\Livewire\Admin;

use App\Models\AccessRequest;
use App\Models\DutyRoster;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\ActivityLogger;
use App\Services\InvitationEmailService;
use App\Services\PasswordResetService;
use App\Services\WhatsAppAccountNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

class UsersRoles extends Component
{
    #[Url(except: '')]
    public string $search = '';

    public string $status = 'All';

    public ?int $editingUserId = null;

    public ?int $roleId = null;

    public string $userStatus = 'Active';

    public string $staffId = '';

    public string $department = '';

    public string $jobTitle = '';

    public string $phoneNumber = '';

    public bool $showInvitationForm = false;

    public string $invitationName = '';

    public string $invitationEmail = '';

    public string $invitationPhone = '';

    public ?int $invitationRoleId = null;

    public ?string $invitationUrl = null;

    public ?string $successMessage = null;

    /** Shown in the Edit User drawer after sending a password link; the link itself only when no real email went out. */
    public ?string $resetMessage = null;

    public ?string $resetUrl = null;

    public ?int $editingRoleId = null;

    /** @var array<int, int> */
    public array $selectedPermissions = [];

    public function openInvitationForm(): void
    {
        $this->reset('invitationName', 'invitationEmail', 'invitationPhone', 'invitationRoleId', 'invitationUrl');
        $this->showInvitationForm = true;
        $this->successMessage = null;
    }

    public function invite(
        ActivityLogger $activityLogger,
        InvitationEmailService $invitationEmail,
        WhatsAppAccountNotificationService $whatsApp,
    ): void {
        $data = $this->validate([
            'invitationName' => ['required', 'string', 'max:255'],
            'invitationEmail' => ['required', 'email', 'max:255', 'unique:users,email'],
            'invitationPhone' => ['nullable', 'string', 'max:30'],
            'invitationRoleId' => ['required', 'exists:roles,id'],
        ]);
        if (Role::query()->whereKey($data['invitationRoleId'])->value('is_super_admin') && ! auth()->user()?->isSuperAdmin()) {
            throw ValidationException::withMessages(['invitationRoleId' => 'Only a Super Admin can invite another Super Admin.']);
        }
        $existing = UserInvitation::query()->where('email', $data['invitationEmail'])->first();
        if ($existing && $existing->accepted_at === null && $existing->expires_at->isFuture()) {
            throw ValidationException::withMessages(['invitationEmail' => 'A valid invitation already exists for this email address.']);
        }

        $token = bin2hex(random_bytes(32));
        $invitation = DB::transaction(function () use ($data, $existing, $token): UserInvitation {
            $existing?->delete();

            return UserInvitation::query()->create([
                'full_name' => $data['invitationName'],
                'email' => $data['invitationEmail'],
                'phone_number' => $data['invitationPhone'] ?: null,
                'role_id' => $data['invitationRoleId'],
                'invited_by' => auth()->id(),
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);
        });
        $activityLogger->record($existing ? 'user.reinvited' : 'user.invited', $invitation, ['email' => $invitation->email]);
        $this->invitationUrl = route('invitation.create', $token);
        $deliveryStatus = $invitationEmail->send($invitation, $this->invitationUrl);
        $whatsAppStatus = $whatsApp->sendInvitation($invitation, $this->invitationUrl);
        $this->showInvitationForm = false;
        $this->successMessage = match ($deliveryStatus) {
            InvitationEmailService::SENT => $existing
                ? 'Invitation reissued and email sent successfully.'
                : 'Invitation created and email sent successfully.',
            InvitationEmailService::PREVIEW => $existing
                ? 'Invitation reissued. Email recorded in the development mail log; copy the link for delivery.'
                : 'Invitation created. Email recorded in the development mail log; copy the link for delivery.',
            default => $existing
                ? 'Invitation reissued, but email delivery failed. Copy the activation link manually.'
                : 'Invitation created, but email delivery failed. Copy the activation link manually.',
        };
        $this->successMessage .= match ($whatsAppStatus) {
            WhatsAppAccountNotificationService::SENT => ' WhatsApp invitation sent.',
            WhatsAppAccountNotificationService::FAILED => ' WhatsApp delivery failed; use the copied activation link.',
            default => '',
        };
    }

    public function edit(int $id): void
    {
        $user = User::query()->findOrFail($id);
        $this->editingUserId = $user->id;
        $this->roleId = $user->role_id;
        $this->userStatus = $user->user_status;
        $this->staffId = $user->staff_id ?? '';
        $this->department = $user->department ?? '';
        $this->jobTitle = $user->job_title ?? '';
        $this->phoneNumber = $user->phone_number ?? '';
        $this->reset('resetMessage', 'resetUrl');
    }

    /**
     * For someone who forgot their password: emails them a one-time link to choose a new one. The administrator never
     * sees or sets the password. The link is shown here only when the email could not really be sent.
     */
    public function sendPasswordReset(ActivityLogger $activityLogger, PasswordResetService $passwordReset): void
    {
        $user = User::query()->with('role')->findOrFail($this->editingUserId);
        if ($user->user_status !== 'Active') {
            throw ValidationException::withMessages(['passwordReset' => 'This account is inactive. Set it to Active and save first.']);
        }
        if ($user->isSuperAdmin() && ! auth()->user()?->isSuperAdmin()) {
            throw ValidationException::withMessages(['passwordReset' => 'Only a Super Admin can send a password link to a Super Admin.']);
        }

        $url = $passwordReset->link($user);
        $delivery = $passwordReset->send($user, $url);
        $activityLogger->record('user.password_reset_link', $user, ['delivery' => $delivery]);

        $minutes = PasswordResetService::minutes();
        $name = $user->full_name ?: $user->name;
        $this->resetUrl = $delivery === PasswordResetService::SENT ? null : $url;
        $this->resetMessage = match ($delivery) {
            PasswordResetService::SENT => "Email sent to {$user->email}. The link works once, for {$minutes} minutes.",
            PasswordResetService::PREVIEW => "No real email is sent on this server (it goes to the mail log). Copy this link and give it only to {$name}. It works once, for {$minutes} minutes.",
            default => "The email could not be sent. Copy this link and give it only to {$name}. It works once, for {$minutes} minutes.",
        };
    }

    public function editRoleProfile(int $id): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $role = Role::query()->with('permissions')->findOrFail($id);
        abort_if($role->is_super_admin, 422, 'Super Admin permissions cannot be restricted.');

        $this->editingRoleId = $role->id;
        $this->selectedPermissions = $role->permissions->modelKeys();
        $this->successMessage = null;
    }

    public function saveRoleProfile(ActivityLogger $activityLogger): void
    {
        abort_unless(auth()->user()?->isSuperAdmin(), 403);

        $data = $this->validate([
            'editingRoleId' => ['required', 'exists:roles,id'],
            'selectedPermissions' => ['array'],
            'selectedPermissions.*' => ['integer', 'exists:permissions,id'],
        ]);
        $role = Role::query()->findOrFail($data['editingRoleId']);
        abort_if($role->is_super_admin, 422, 'Super Admin permissions cannot be restricted.');

        $role->permissions()->sync($data['selectedPermissions']);
        $activityLogger->record('role.permissions_updated', $role, [
            'permissions' => Permission::query()
                ->whereKey($data['selectedPermissions'])
                ->orderBy('name')
                ->pluck('name')
                ->all(),
        ]);

        $this->reset('editingRoleId', 'selectedPermissions');
        $this->successMessage = 'Role permissions updated successfully.';
    }

    public function save(ActivityLogger $activityLogger): void
    {
        $data = $this->validate([
            'roleId' => ['required', 'exists:roles,id'],
            'userStatus' => ['required', 'in:Active,Inactive'],
            'staffId' => ['nullable', 'string', 'max:50', Rule::unique('users', 'staff_id')->ignore($this->editingUserId)],
            'department' => ['nullable', 'string', 'max:120'],
            'jobTitle' => ['nullable', 'string', 'max:120'],
            'phoneNumber' => ['nullable', 'string', 'max:30'],
        ]);

        $user = User::query()->with('role')->findOrFail($this->editingUserId);
        $this->guardAccessChange($user, Role::query()->findOrFail($data['roleId']), $data['userStatus']);
        $user->update([
            'role_id' => $data['roleId'],
            'user_status' => $data['userStatus'],
            'staff_id' => $data['staffId'] ?: null,
            'department' => $data['department'] ?: null,
            'job_title' => $data['jobTitle'] ?: null,
            'phone_number' => $data['phoneNumber'] ?: null,
        ]);
        $cancelledShifts = 0;
        if ($data['userStatus'] === 'Inactive') {
            $user->tokens()->delete();
            $cancelledShifts = $this->releaseUpcomingShifts($user);
        }
        $activityLogger->record('user.access_updated', $user, ['role_id' => $data['roleId'], 'user_status' => $data['userStatus'], 'cancelled_shifts' => $cancelledShifts]);

        $this->reset('editingUserId', 'roleId', 'staffId', 'department', 'jobTitle', 'phoneNumber');
        $this->userStatus = 'Active';
        $this->successMessage = $cancelledShifts > 0
            ? "User deactivated. {$cancelledShifts} upcoming shift(s) were cancelled; reassign them in Duty Roster."
            : null;
    }

    /** Deactivated staff cannot cover shifts that have not started yet. */
    private function releaseUpcomingShifts(User $user): int
    {
        $now = now(config('app.operational_timezone'));
        $upcoming = fn () => DutyRoster::query()
            ->where('roster_status', 'Scheduled')
            ->where(fn ($query) => $query->whereDate('shift_date', '>', $now->toDateString())
                ->orWhere(fn ($query) => $query->whereDate('shift_date', $now->toDateString())->whereTime('start_time', '>', $now->format('H:i:s'))));

        $upcoming()->where('substitute_user_id', $user->id)->update(['substitute_user_id' => null]);

        return $upcoming()->where('user_id', $user->id)->update(['roster_status' => 'Inactive']);
    }

    private function guardAccessChange(User $user, Role $newRole, string $newStatus): void
    {
        $actor = auth()->user();
        $roleChanged = (int) $user->role_id !== (int) $newRole->id;

        if (($newRole->is_super_admin || $user->isSuperAdmin()) && ($roleChanged || $newStatus !== $user->user_status) && ! $actor?->isSuperAdmin()) {
            throw ValidationException::withMessages(['roleId' => 'Only a Super Admin can change Super Admin access.']);
        }

        if ($user->is($actor) && ($roleChanged || $newStatus !== 'Active')) {
            throw ValidationException::withMessages(['roleId' => 'You cannot change your own role or deactivate your own account.']);
        }

        $losesSuperAdmin = $user->isSuperAdmin() && $user->user_status === 'Active' && (! $newRole->is_super_admin || $newStatus !== 'Active');
        $otherActiveSuperAdmins = User::query()->whereKeyNot($user->id)->where('user_status', 'Active')
            ->whereHas('role', fn ($roles) => $roles->where('is_super_admin', true))->exists();
        if ($losesSuperAdmin && ! $otherActiveSuperAdmins) {
            throw ValidationException::withMessages(['roleId' => 'At least one active Super Admin must remain.']);
        }
    }

    public function render(): View
    {
        return view('livewire.admin.users-roles', [
            'pendingRequests' => AccessRequest::query()->where('status', 'Pending')->count(),
            'users' => User::query()->with('role')
                ->when($this->status !== 'All', fn ($query) => $query->where('user_status', $this->status))
                ->when($this->search !== '', fn ($query) => $query->where(fn ($users) => $users->where('full_name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%")))
                ->orderBy('full_name')->get(),
            'roles' => Role::query()->orderBy('role_name')->get(),
            'assignableRoles' => Role::query()
                ->when(! auth()->user()?->isSuperAdmin(), fn ($roles) => $roles->where(fn ($query) => $query
                    ->where('is_super_admin', false)
                    ->orWhere('id', User::query()->whereKey($this->editingUserId)->value('role_id'))))
                ->orderBy('role_name')->get(),
            'permissions' => Permission::query()->orderBy('name')->get(),
            'editingUserStatus' => $this->editingUserId ? User::query()->whereKey($this->editingUserId)->value('user_status') : null,
        ]);
    }
}
