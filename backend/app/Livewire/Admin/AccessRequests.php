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
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AccessRequests extends Component
{
    use WithPagination;

    #[Url(except: 'All')]
    public string $status = 'All';

    public string $search = '';

    public string $startDate = '';

    public string $endDate = '';

    public ?int $selectedRoleId = null;

    public string $rejectionReason = '';

    public ?string $invitationUrl = null;

    /** Activation links from approving several people at once: name => link. */
    public array $invitationLinks = [];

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
        $role = $this->approvalRole();
        $accessRequest = AccessRequest::query()->where('status', 'Pending')->findOrFail($id);
        [$this->invitationUrl, $deliveryStatus, $whatsAppStatus] = $this->approveRequest($accessRequest, $role, $activityLogger, $invitationEmail, $whatsApp);
        $this->invitationLinks = [];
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

    /** Approves everyone still waiting, with the one role chosen for them. */
    public function approveAll(
        ActivityLogger $activityLogger,
        InvitationEmailService $invitationEmail,
        WhatsAppAccountNotificationService $whatsApp,
    ): void {
        $role = $this->approvalRole();
        $links = [];
        $notEmailed = 0;
        foreach (AccessRequest::query()->where('status', 'Pending')->oldest()->get() as $accessRequest) {
            [$url, $deliveryStatus] = $this->approveRequest($accessRequest, $role, $activityLogger, $invitationEmail, $whatsApp);
            $links[$accessRequest->full_name] = $url;
            $notEmailed += $deliveryStatus === InvitationEmailService::SENT ? 0 : 1;
        }
        $this->invitationUrl = null;
        $this->invitationLinks = $links;
        $count = count($links);
        $this->successMessage = $count === 0
            ? 'Nobody is waiting for access.'
            : $count.' '.str('request')->plural($count).' approved as '.$role->role_name.'.'.($notEmailed > 0 ? ' '.$notEmailed.' invitation '.str('email')->plural($notEmailed).' were not sent; copy the activation links below.' : ' Invitation emails sent.');
    }

    private function approvalRole(): Role
    {
        $data = $this->validate(['selectedRoleId' => ['required', 'exists:roles,id']]);
        $role = Role::query()->findOrFail($data['selectedRoleId']);
        abort_if($role->is_super_admin, 422, 'Access requests cannot create a Super Admin.');

        return $role;
    }

    /** @return array{0: string, 1: string, 2: string} activation link, email status, WhatsApp status */
    private function approveRequest(
        AccessRequest $accessRequest,
        Role $role,
        ActivityLogger $activityLogger,
        InvitationEmailService $invitationEmail,
        WhatsAppAccountNotificationService $whatsApp,
    ): array {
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
        $url = route('invitation.create', $token);

        return [$url, $invitationEmail->send($invitation, $url), $whatsApp->sendInvitation($invitation, $url)];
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

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'search', 'startDate', 'endDate'], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->reset('status', 'search', 'startDate', 'endDate');
        $this->status = 'All';
        $this->resetPage();
    }

    public function render(): View
    {
        return view('livewire.admin.access-requests', [
            'requests' => AccessRequest::query()->with('reviewer')
                ->when($this->status !== 'All', fn ($query) => $query->where('status', $this->status))
                ->when($this->search !== '', fn ($query) => $query->where(fn ($request) => $request
                    ->where('full_name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")
                    ->orWhere('staff_id', 'like', "%{$this->search}%")))
                ->when($this->startDate !== '', fn ($query) => $query->whereDate('created_at', '>=', $this->startDate))
                ->when($this->endDate !== '', fn ($query) => $query->whereDate('created_at', '<=', $this->endDate))
                ->orderByRaw("CASE status WHEN 'Pending' THEN 0 WHEN 'Approved' THEN 1 ELSE 2 END")
                ->latest()->paginate(15),
            'roles' => Role::query()->where('is_super_admin', false)->orderBy('role_name')->get(),
            'pendingCount' => AccessRequest::query()->where('status', 'Pending')->count(),
        ]);
    }
}
