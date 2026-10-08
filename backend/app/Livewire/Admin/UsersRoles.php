<?php

namespace App\Livewire\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\UserInvitation;
use App\Services\ActivityLogger;
use App\Services\InvitationEmailService;
use App\Services\WhatsAppAccountNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Component;

class UsersRoles extends Component
{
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

        $user = User::query()->findOrFail($this->editingUserId);
        $user->update([
            'role_id' => $data['roleId'],
            'user_status' => $data['userStatus'],
            'staff_id' => $data['staffId'] ?: null,
            'department' => $data['department'] ?: null,
            'job_title' => $data['jobTitle'] ?: null,
            'phone_number' => $data['phoneNumber'] ?: null,
        ]);
        if ($data['userStatus'] === 'Inactive') {
            $user->tokens()->delete();
        }
        $activityLogger->record('user.access_updated', $user, ['role_id' => $data['roleId'], 'user_status' => $data['userStatus']]);

        $this->reset('editingUserId', 'roleId', 'staffId', 'department', 'jobTitle', 'phoneNumber');
        $this->userStatus = 'Active';
    }

    public function render(): View
    {
        return view('livewire.admin.users-roles', [
            'users' => User::query()->with('role')
                ->when($this->status !== 'All', fn ($query) => $query->where('user_status', $this->status))
                ->when($this->search !== '', fn ($query) => $query->where(fn ($users) => $users->where('full_name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%")))
                ->orderBy('full_name')->get(),
            'roles' => Role::query()->orderBy('role_name')->get(),
            'permissions' => Permission::query()->orderBy('name')->get(),
        ]);
    }
}
