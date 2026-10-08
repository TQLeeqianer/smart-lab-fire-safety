<div class="apple-directory-page">
    <header class="apple-page-header"><div><h1>Users &amp; Roles</h1><p>Manage system access, assign roles, and monitor personnel status.</p></div><button class="apple-primary-button" wire:click="openInvitationForm">Invite user</button></header>
    @if(auth()->user()?->isSuperAdmin())
        <section class="apple-data-card apple-role-profiles" aria-labelledby="role-profiles-heading">
            <header class="apple-card-heading">
                <div><h2 id="role-profiles-heading">Role Profiles</h2><p>Choose exactly which modules each administrator profile can access.</p></div>
                <span class="apple-role-chip">Super Admin: Full access</span>
            </header>
            <div class="apple-table-scroll">
                <table class="apple-data-table">
                    <thead><tr><th>Profile</th><th>Permissions</th><th>Protection</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($roles as $role)
                            <tr>
                                <td><b>{{ $role->role_name }}</b><small class="apple-table-secondary">{{ $role->description ?: 'Custom access profile' }}</small></td>
                                <td>{{ $role->is_super_admin ? 'All current and future permissions' : $role->permissions()->count().' granted' }}</td>
                                <td>{{ $role->is_system_role ? 'System role' : 'Custom role' }}</td>
                                <td>
                                    @if(!$role->is_super_admin)
                                        <button wire:click="editRoleProfile({{ $role->id }})" aria-label="Edit {{ $role->role_name }} permissions"><i data-lucide="sliders-horizontal"></i></button>
                                    @else
                                        <span class="apple-table-status is-ok">Locked</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    <div class="apple-directory-controls"><label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" type="search" placeholder="Search users by name or email..."></label><select wire:model.live="status"><option>All</option><option>Active</option><option>Inactive</option></select></div>
    <section class="apple-data-card"><div class="apple-table-scroll"><table class="apple-data-table apple-user-table"><thead><tr><th>User</th><th>Work Assignment</th><th>Contact</th><th>Role</th><th>Status</th><th>Actions</th></tr></thead><tbody>@forelse($users as $user)<tr><td><div class="apple-user-cell"><span>{{ strtoupper(mb_substr($user->full_name, 0, 1)) }}</span><div><b>{{ $user->full_name }}</b><small>{{ $user->staff_id ?: 'No staff ID' }}</small></div></div></td><td><b>{{ $user->job_title ?: 'Not assigned' }}</b><small class="apple-table-secondary">{{ $user->department ?: 'No department' }}</small></td><td><b>{{ $user->phone_number ?: 'No phone' }}</b><small class="apple-table-secondary">{{ $user->email }}</small></td><td><span class="apple-role-chip">{{ $user->role?->role_name ?? 'Unassigned' }}</span></td><td><span class="apple-table-status {{ $user->user_status === 'Active' ? 'is-ok' : 'is-risk' }}">{{ $user->user_status }}</span></td><td><button wire:click="edit({{ $user->id }})" aria-label="Edit user"><i data-lucide="pencil"></i></button></td></tr>@empty<tr><td colspan="6" class="apple-empty-state">No users found.</td></tr>@endforelse</tbody></table></div><footer>Showing {{ $users->count() }} user(s)</footer></section>
    @if($editingUserId)<div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer"><header><div><h2>Edit User</h2><p>Keep access, contact, and duty details accurate.</p></div><button type="button" wire:click="$set('editingUserId', null)" aria-label="Close user form"><i data-lucide="x"></i></button></header><form wire:submit="save"><label>Staff ID<input wire:model="staffId">@error('staffId')<small>{{ $message }}</small>@enderror</label><label>Phone Number<input wire:model="phoneNumber" type="tel">@error('phoneNumber')<small>{{ $message }}</small>@enderror</label><label>Department<input wire:model="department">@error('department')<small>{{ $message }}</small>@enderror</label><label>Job Title<input wire:model="jobTitle">@error('jobTitle')<small>{{ $message }}</small>@enderror</label><label>Role<select wire:model="roleId">@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->role_name }}</option>@endforeach</select>@error('roleId')<small>{{ $message }}</small>@enderror</label><label>Account Status<select wire:model="userStatus"><option>Active</option><option>Inactive</option></select></label><div><button type="button" class="apple-filter-button" wire:click="$set('editingUserId', null)">Cancel</button><button class="apple-primary-button" type="submit" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">Save User</span><span wire:loading wire:target="save">Saving...</span></button></div></form></aside></div>@endif
    @if($editingRoleId)
        <div class="stitch-drawer-backdrop">
            <aside class="stitch-node-drawer apple-action-drawer">
                <header><div><h2>Edit Role Profile</h2><p>Changes apply to every active user assigned to this profile.</p></div><button type="button" wire:click="$set('editingRoleId', null)" aria-label="Close role profile"><i data-lucide="x"></i></button></header>
                <form wire:submit="saveRoleProfile">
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
    @if($showInvitationForm)<div class="stitch-drawer-backdrop"><aside class="stitch-node-drawer apple-action-drawer"><header><div><h2>Invite User</h2><p>Create a secure one-time account activation link.</p></div><button type="button" wire:click="$set('showInvitationForm', false)" aria-label="Close invitation form"><i data-lucide="x"></i></button></header><form wire:submit="invite"><label>Full Name<input wire:model="invitationName" placeholder="e.g. Ason Lee">@error('invitationName')<small>{{ $message }}</small>@enderror</label><label>Email Address<input wire:model="invitationEmail" type="email" placeholder="name@example.com">@error('invitationEmail')<small>{{ $message }}</small>@enderror</label><label>Phone Number<input wire:model="invitationPhone" type="tel" placeholder="+60 12-345 6789">@error('invitationPhone')<small>{{ $message }}</small>@enderror</label><label>System Role<select wire:model="invitationRoleId"><option value="">Select role</option>@foreach($roles as $role)<option value="{{ $role->id }}">{{ $role->role_name }}</option>@endforeach</select>@error('invitationRoleId')<small>{{ $message }}</small>@enderror</label><div><button type="button" class="apple-filter-button" wire:click="$set('showInvitationForm', false)">Cancel</button><button class="apple-primary-button" type="submit" wire:loading.attr="disabled" wire:target="invite"><span wire:loading.remove wire:target="invite">Create Invitation</span><span wire:loading wire:target="invite">Creating...</span></button></div></form></aside></div>@endif
    @if($invitationUrl)<section class="apple-invitation-result" x-data="{ copied: false }"><span><i data-lucide="link"></i></span><div><h2>Activation link ready</h2><p>This one-time link expires in 7 days. Send it only to the invited person.</p><input readonly value="{{ $invitationUrl }}"></div><button type="button" class="apple-primary-button" @click="navigator.clipboard.writeText('{{ $invitationUrl }}'); copied = true" x-text="copied ? 'Copied' : 'Copy activation link'">Copy activation link</button></section>@endif
</div>
