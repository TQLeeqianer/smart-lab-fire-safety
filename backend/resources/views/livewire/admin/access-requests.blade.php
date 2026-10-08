<div class="apple-directory-page">
    <header class="apple-page-header"><div><h1>Access Requests</h1><p>Approve verified staff or reject requests that cannot be confirmed.</p></div></header>
    @if($successMessage)<div class="apple-action-success">{{ $successMessage }}</div>@endif
    @if($invitationUrl)<section class="apple-invitation-result"><div><h2>Activation link ready</h2><input readonly value="{{ $invitationUrl }}"></div></section>@endif
    <section class="apple-data-card"><div class="apple-table-scroll"><table class="apple-data-table apple-access-request-table"><thead><tr><th>Applicant</th><th>Identity</th><th>Status</th><th>Review</th></tr></thead><tbody>
        @forelse($requests as $request)
            <tr><td><b>{{ $request->full_name }}</b><small class="apple-table-secondary">{{ $request->department ?: 'No department' }}</small></td><td>{{ $request->email }}<small class="apple-table-secondary">{{ $request->phone_number }} · {{ $request->staff_id }}</small></td><td><span class="apple-table-status {{ $request->status === 'Approved' ? 'is-ok' : ($request->status === 'Rejected' ? 'is-risk' : '') }}">{{ $request->status }}</span></td><td>
                @if($request->status === 'Pending')
                    <div class="apple-inline-review"><select wire:model="selectedRoleId"><option value="">Choose role</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->role_name }}</option>@endforeach</select><button class="apple-primary-button" wire:click="approve({{ $request->id }})">Approve</button></div>
                    <div class="apple-inline-review"><input wire:model="rejectionReason" placeholder="Reason required"><button class="apple-filter-button" wire:click="reject({{ $request->id }})">Reject</button></div>
                @else
                    <small>{{ $request->reviewer?->full_name ?: 'Reviewed' }}<br>{{ $request->reviewed_at?->format('d M Y, H:i') }}</small>
                @endif
            </td></tr>
        @empty<tr><td colspan="4" class="apple-empty-state">No access requests.</td></tr>@endforelse
    </tbody></table></div></section>
</div>
