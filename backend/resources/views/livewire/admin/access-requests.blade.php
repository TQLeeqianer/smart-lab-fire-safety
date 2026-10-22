<div class="apple-directory-page">
    <header class="apple-page-header"><div><h1>Access requests</h1><p>Approve verified staff or reject requests that cannot be confirmed.</p></div></header>
    <x-admin.section-tabs label="People & access sections" :tabs="\App\Support\AdminNavigation::subTabs('People & access', auth()->user(), request())" />
    @if($successMessage)<div class="apple-action-success">{{ $successMessage }}</div>@endif
    @if($invitationLinks)
        <section class="apple-data-card access-links"><h2>Activation links</h2><p>Each person also gets their link by email when email is set up.</p>
            @foreach($invitationLinks as $name => $link)<label><span>{{ $name }}</span><input readonly value="{{ $link }}"></label>@endforeach
        </section>
    @endif
    @if($pendingCount > 1)
        <section class="access-approve-all">
            <i data-lucide="user-check"></i>
            <div><strong>{{ $pendingCount }} people are waiting for access</strong><small>Check the list below, then approve everyone with one role.</small></div>
            <select wire:model="selectedRoleId" aria-label="Role for everyone"><option value="">Choose role</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->role_name }}</option>@endforeach</select>
            <button class="apple-primary-button" type="button" wire:click="approveAll" wire:confirm="Approve all {{ $pendingCount }} waiting people with the chosen role?">{{ $pendingCount === 2 ? 'Approve both' : 'Approve all '.$pendingCount }}</button>
            @error('selectedRoleId')<small class="access-approve-all__error">{{ $message }}</small>@enderror
        </section>
    @endif
    @if($invitationUrl)<section class="apple-invitation-result"><div><h2>Activation link ready</h2><input readonly value="{{ $invitationUrl }}"></div></section>@endif
    <div class="admin-toolbar apple-table-controls">
        <div class="asset-view-switcher" role="group" aria-label="Request status">@foreach(['All', 'Pending', 'Approved', 'Rejected'] as $option)<button type="button" wire:click="$set('status', '{{ $option }}')" class="{{ $status === $option ? 'is-active' : '' }}">{{ $option }}</button>@endforeach</div>
        <label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" type="search" placeholder="Name, email, or staff ID..."></label>
        <label class="admin-date-field">From<input wire:model.live="startDate" type="date"></label>
        <label class="admin-date-field">To<input wire:model.live="endDate" type="date"></label>
        <button class="apple-filter-button" type="button" wire:click="resetFilters"><i data-lucide="rotate-ccw"></i>Reset</button>
    </div>
    <section class="apple-data-card" data-help="access-list"><div class="apple-table-scroll"><table class="apple-data-table apple-access-request-table"><thead><tr><th>Applicant</th><th>Identity</th><th>Submitted</th><th>Status</th><th>Review</th></tr></thead><tbody>
        @forelse($requests as $request)
            <tr><td data-label="Applicant"><div class="apple-table-value"><b>{{ $request->full_name }}</b><small class="apple-table-secondary">{{ $request->department ?: 'No department' }}</small></div></td><td data-label="Identity"><div class="apple-table-value">{{ $request->email }}<small class="apple-table-secondary">{{ $request->phone_number }} · {{ $request->staff_id }}</small></div></td><td data-label="Submitted">{{ $request->created_at->local()->format('d M Y, H:i') }}</td><td data-label="Status"><span class="apple-table-status {{ $request->status === 'Approved' ? 'is-ok' : ($request->status === 'Rejected' ? 'is-risk' : '') }}">{{ $request->status }}</span></td><td data-label="Review">
                @if($request->status === 'Pending')
                    <div class="apple-inline-review"><select wire:model="selectedRoleId"><option value="">Choose role</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->role_name }}</option>@endforeach</select><button class="apple-primary-button" wire:click="approve({{ $request->id }})">Approve</button></div>
                    <div class="apple-inline-review"><input wire:model="rejectionReason" placeholder="Reason required"><button class="apple-filter-button" wire:click="reject({{ $request->id }})">Reject</button></div>
                @else
                    <small>{{ $request->reviewer?->full_name ?: 'Reviewed' }}<br>{{ $request->reviewed_at?->local()->format('d M Y, H:i') }}</small>
                @endif
            </td></tr>
        @empty<tr><td colspan="5" class="apple-empty-state">No access requests match these filters.</td></tr>@endforelse
    </tbody></table></div><footer>{{ $requests->links() }}</footer></section>
</div>
