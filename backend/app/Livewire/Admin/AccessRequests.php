<?php

namespace App\Livewire\Admin;

use App\Models\AccessRequest;
use App\Models\Role;
use App\Models\UserInvitation;
use App\Services\ActivityLogger;
use App\Services\InvitationEmailService;
use App\Services\WhatsAppAccountNotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Component;

class AccessRequests extends Component
{
    public ?int $selectedRoleId = null;

    public string $rejectionReason = '';

    public ?string $invitationUrl = null;

    public ?string $successMessage = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasPermission('user.manage'), 403);
    }

    public function approve(
        int $id,
        ActivityLogger $activityLogger,
        InvitationEmailService $invitationEmail,
        WhatsAppAccountNotificationService $whatsApp,
    ): void {
        $data = $this->validate(['selectedRoleId' => ['required', 'exists:roles,id']]);
        $role = Role::query()->findOrFail($data['selectedRoleId']);
        abort_if($role->is_super_admin, 422, 'Access requests cannot create a Super Admin.');
        $accessRequest = AccessRequest::query()->where('status', 'Pending')->findOrFail($id);
        $token = bin2hex(random_bytes(32));

        $invitation = DB::transaction(function () use ($accessRequest, $role, $token): UserInvitation {
            UserInvitation::query()->where('email', $accessRequest->email)->whereNull('accepted_at')->delete();
            $invitation = UserInvitation::query()->create([
                'role_id' => $role->id,
                'invited_by' => auth()->id(),
                'full_name' => $accessRequest->full_name,
                'email' => $accessRequest->email,
                'phone_number' => $accessRequest->phone_number,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(7),
            ]);
            $accessRequest->update([
                'status' => 'Approved',
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'cooldown_until' => null,
            ]);

            return $invitation;
        });

        $activityLogger->record('access_request.approved', $accessRequest, ['role_id' => $role->id]);
        $this->invitationUrl = route('invitation.create', $token);
        $deliveryStatus = $invitationEmail->send($invitation, $this->invitationUrl);
        $whatsAppStatus = $whatsApp->sendInvitation($invitation, $this->invitationUrl);
        $this->successMessage = match ($deliveryStatus) {
            InvitationEmailService::SENT => 'Access request approved and invitation email sent.',
            InvitationEmailService::PREVIEW => 'Access request approved. Email recorded in the development mail log; copy the activation link for delivery.',
            default => 'Access request approved, but email delivery failed. Copy the activation link manually.',
        };
        $this->successMessage .= match ($whatsAppStatus) {
            WhatsAppAccountNotificationService::SENT => ' WhatsApp invitation sent.',
            WhatsAppAccountNotificationService::FAILED => ' WhatsApp delivery failed; use the copied activation link.',
            default => '',
        };
    }

    public function reject(int $id, ActivityLogger $activityLogger): void
    {
        $data = $this->validate(['rejectionReason' => ['required', 'string', 'max:1000']]);
        $accessRequest = AccessRequest::query()->where('status', 'Pending')->findOrFail($id);
        $accessRequest->update([
            'status' => 'Rejected',
            'rejection_reason' => trim($data['rejectionReason']),
            'reviewed_by' => auth()->id(),
            'reviewed_at' => now(),
            'cooldown_until' => now()->addDays(30),
        ]);
        $activityLogger->record('access_request.rejected', $accessRequest, ['cooldown_until' => $accessRequest->cooldown_until]);
        $this->reset('rejectionReason');
        $this->successMessage = 'Access request rejected with a 30-day cooldown.';
    }

    public function render(): View
    {
        return view('livewire.admin.access-requests', [
            'requests' => AccessRequest::query()->with('reviewer')->latest()->get(),
            'roles' => Role::query()->where('is_super_admin', false)->orderBy('role_name')->get(),
        ]);
    }
}
