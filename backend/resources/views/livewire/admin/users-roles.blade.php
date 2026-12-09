<div class="apple-directory-page">
    <header class="apple-page-header"><div><h1>People</h1><p>Manage system access, assign roles, and monitor personnel status.</p></div><button class="apple-primary-button" wire:click="openInvitationForm" data-help="invite-user">Invite user</button></header>
    <x-admin.section-tabs label="People & access sections" :tabs="\App\Support\AdminNavigation::subTabs('People & access', auth()->user(), request())" />
    @if($pendingRequests > 0)
        <a wire:navigate class="people-request-banner" href="{{ route('admin.access-requests', ['status' => 'Pending']) }}"><i data-lucide="user-check"></i><span><strong>{{ $pendingRequests }} {{ str('person')->plural($pendingRequests) }} waiting for access</strong><small>Review and approve them in one go.</small></span><i data-lucide="chevron-right" aria-hidden="true"></i></a>
    @endif
    @if(auth()->user()?->isSuperAdmin())
        <section class="apple-data-card apple-role-profiles" data-help="role-profiles" aria-labelledby="role-profiles-heading">
            <header class="apple-card-heading">
                <div><h2 id="role-profiles-heading">Role Profiles</h2><p>Choose exactly which modules each administrator profile can access.</p></div>
                <span class="apple-role-chip">Lab Manager: Full access</span>
            </header>
            <div class="apple-table-scroll">
                <table class="apple-data-table">
                    <thead><tr><th>Profile</th><th>Permissions</th><th>Protection</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($roles as $role)
                            <tr>
                                <td data-label="Profile"><b>{{ $role->role_name }}</b><small class="apple-table-secondary">{{ $role->description ?: 'Custom access profile' }}</small></td>
                                <td data-label="Permissions">{{ $role->is_super_admin ? 'All current and future permissions' : $role->permissions()->count().' granted' }}</td>
                                <td data-label="Protection">{{ $role->is_system_role ? 'System role' : 'Custom role' }}</td>
                                <td data-label="Action"><div class="admin-actions">
                                    @if(!$role->is_super_admin)
                                        <button class="admin-icon-button" wire:click="editRoleProfile({{ $role->id }})" aria-label="Edit {{ $role->role_name }} permissions" title="Edit role profile"><i data-lucide="sliders-horizontal"></i></button>
                                    @else
                                        <span class="apple-table-status is-ok">Locked</span>
                                    @endif
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    <div class="apple-directory-controls admin-toolbar"><label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" type="search" placeholder="Search users by name or email..."></label><select wire:model.live="status" aria-label="Status"><option value="All">All statuses</option><option>Active</option><option>Inactive</option></select></div>
    <section class="apple-data-card"><div class="apple-table-scroll"><table class="apple-data-table apple-user-table"><thead><tr><th>User</th><th>Work Assignment</th><th>Contact</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>@forelse($users as $user)<tr><td data-label="User"><div class="apple-user-cell"><span>{{ strtoupper(mb_substr($user->full_name, 0, 1)) }}</span><div><b>{{ $user->full_name }}</b><small>{{ $user->staff_id ?: 'No staff ID' }}</small></div></div></td><td data-label="Work Assignment"><b>{{ $user->job_title ?: 'Not assigned' }}</b><small class="apple-table-secondary">{{ $user->department ?: 'No department' }}</small></td><td data-label="Contact"><b>{{ $user->phone_number ?: 'No phone' }}</b><small class="apple-table-secondary">{{ $user->email }}</small></td><td data-label="Role"><span class="apple-role-chip">{{ $user->role?->role_name ?? 'Unassigned' }}</span></td><td data-label="Status"><span class="apple-table-status {{ $user->user_status === 'Active' ? 'is-ok' : 'is-risk' }}">{{ $user->user_status }}</span></td><td data-label="Actions"><div class="admin-actions"><button class="admin-icon-button" wire:click="edit({{ $user->id }})" aria-label="Edit user" title="Edit user"><i data-lucide="pencil"></i></button></div></td></tr>@empty<tr><td colspan="6" class="apple-empty-state">No users found.</td></tr>@endforelse</tbody></table></div><footer>Showing {{ $users->count() }} user(s)</footer></section>
    @if($editingUserId)<div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer"><header><div><h2>Edit User</h2><p>Keep access, contact, and duty details accurate.</p></div><button type="button" wire:click="$set('editingUserId', null)" aria-label="Close user form"><i data-lucide="x"></i></button></header><form wire:submit="save" wire:key="user-form-{{ $editingUserId }}-{{ $userStatus }}" @if($userStatus === 'Inactive' && $editingUserStatus === 'Active') wire:confirm="Deactivate this account? The user is signed out everywhere and their upcoming shifts are cancelled." @endif><label>Staff ID<input wire:model="staffId">@error('staffId')<small>{{ $message }}</small>@enderror</label><label>Phone Number<input wire:model="phoneNumber" type="tel">@error('phoneNumber')<small>{{ $message }}</small>@enderror</label><label>Department<input wire:model="department">@error('department')<small>{{ $message }}</small>@enderror</label><label>Job Title<input wire:model="jobTitle">@error('jobTitle')<small>{{ $message }}</small>@enderror</label><label>Role<select wire:model="roleId">@foreach($assignableRoles as $role)<option value="{{ $role->id }}">{{ $role->role_name }}</option>@endforeach</select>@error('roleId')<small>{{ $message }}</small>@enderror</label><label>Account Status<select wire:model.live="userStatus"><option>Active</option><option>Inactive</option></select></label>@if($editingUserStatus === 'Active')<section class="people-password-reset" data-password-reset><div><b>Forgot password?</b><small>Email them a one-time link to choose a new password. You never see their password, and the old one keeps working until they change it.</small></div><button type="button" class="apple-filter-button" wire:click="sendPasswordReset" wire:confirm="Email this person a link to set a new password?" wire:loading.attr="disabled" wire:target="sendPasswordReset"><i data-lucide="key-round"></i><span wire:loading.remove wire:target="sendPasswordReset">Send password reset link</span><span wire:loading wire:target="sendPasswordReset">Sending...</span></button>@error('passwordReset')<small class="is-error">{{ $message }}</small>@enderror @if($resetMessage)<p role="status">{{ $resetMessage }}</p>@endif @if($resetUrl)<div class="people-password-reset-link" x-data="{ copied: false }"><input readonly value="{{ $resetUrl }}" aria-label="Password reset link"><button type="button" class="apple-primary-button" @click="navigator.clipboard.writeText(@js($resetUrl)); copied = true" x-text="copied ? 'Copied' : 'Copy link'">Copy link</button></div>@endif</section>@endif<div><button type="button" class="apple-filter-button" wire:click="$set('editingUserId', null)">Cancel</button><button class="apple-primary-button" type="submit" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save User</span><span wire:loading wire:target="save">Saving...</span></button></div></form></aside></div>@endif
    @if($editingRoleId)
        <div class="stitch-drawer-backdrop">
            <aside class="stitch-node-drawer apple-action-drawer">
                <header><div><h2>Edit Role Profile</h2><p>Changes apply to every active user assigned to this profile.</p></div><button type="button" wire:click="$set('editingRoleId', null)" aria-label="Close role profile"><i data-lucide="x"></i></button></header>
                <form wire:submit="saveRoleProfile" wire:confirm="Save these permissions? They apply immediately to every user with this role.">
                    <fieldset class="apple-permission-list">
                        <legend>Allowed modules and actions</legend>
                        @foreach($permissions as $permission)
                            <label><input type="checkbox" wire:model="selectedPermissions" value="{{ $permission->id }}"><span>{{ str($permission->name)->replace('.', ' ')->headline() }}</span></label>
                        @endforeach
                    </fieldset>
                    <div><button type="button" class="apple-filter-button" wire:click="$set('editingRoleId', null)">Cancel</button><button class="apple-primary-button" type="submit">Save Permissions</button></div>
                </form>
            </aside>
        </div>
    @endif
    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif
    @if($showInvitationForm)<div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer"><header><div><h2>Invite User</h2><p>Create a secure one-time account activation link.</p></div><button type="button" wire:click="$set('showInvitationForm', false)" aria-label="Close invitation form"><i data-lucide="x"></i></button></header><form wire:submit="invite"><label>Full Name<input wire:model="invitationName" placeholder="e.g. Ason Lee">@error('invitationName')<small>{{ $message }}</small>@enderror</label><label>Email Address<input wire:model="invitationEmail" type="email" placeholder="name@example.com">@error('invitationEmail')<small>{{ $message }}</small>@enderror</label><label>Phone Number<input wire:model="invitationPhone" type="tel" placeholder="+60 12-345 6789">@error('invitationPhone')<small>{{ $message }}</small>@enderror</label><label>System Role<select wire:model="invitationRoleId"><option value="">Select role</option>@foreach($assignableRoles as $role)<option value="{{ $role->id }}">{{ $role->role_name }}</option>@endforeach</select>@error('invitationRoleId')<small>{{ $message }}</small>@enderror</label><div><button type="button" class="apple-filter-button" wire:click="$set('showInvitationForm', false)">Cancel</button><button class="apple-primary-button" type="submit" wire:loading.attr="disabled" wire:target="invite"><span wire:loading.remove wire:target="invite">Create Invitation</span><span wire:loading wire:target="invite">Creating...</span></button></div></form></aside></div>@endif
    @if($invitationUrl)<section class="apple-invitation-result" x-data="{ copied: false }"><span><i data-lucide="link"></i></span><div><h2>Activation link ready</h2><p>This one-time link expires in 7 days. Send it only to the invited person.</p><input readonly value="{{ $invitationUrl }}"></div><button type="button" class="apple-primary-button" @click="navigator.clipboard.writeText('{{ $invitationUrl }}'); copied = true" x-text="copied ? 'Copied' : 'Copy activation link'">Copy activation link</button></section>@endif
</div>
