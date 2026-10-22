<div class="apple-collection-page hot-work-page" @if($current->isNotEmpty()) wire:poll.30s @endif>
    @php($canIssue = auth()->user()->hasPermission('alert.acknowledge'))
    @php($labels = ['scheduled' => 'Starts later', 'active' => 'Work going on', 'fire watch' => 'Fire watch', 'sign off' => 'Waiting for sign-off', 'done' => 'Closed', 'cancelled' => 'Cancelled'])
    <header class="apple-page-header"><div><h1>Hot work permits</h1><p>Welding, cutting, soldering or anything with a flame or strong heat needs a permit first. Alerts in that room still go out as normal; they say hot work is going on, so whoever answers knows what they may find. After the work, someone watches the area for fire before signing off.</p></div></header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif

    <section class="apple-data-card hot-work__now" data-help="hot-work-now">
        <header class="apple-inventory-heading"><div><h2>Now and coming up</h2><p>Updates by itself every 30 seconds.</p></div></header>
        @forelse($current as $permit)
            @php($status = $permit->status())
            <article class="hot-work__permit is-{{ str_replace(' ', '-', $status) }}" wire:key="permit-{{ $permit->id }}">
                <div class="hot-work__main">
                    <span class="hot-work__status"><i data-lucide="{{ $status === 'active' ? 'flame' : ($status === 'scheduled' ? 'hourglass' : 'eye') }}"></i>{{ $labels[$status] }}</span>
                    <h3>{{ $permit->work }} <small>in {{ $permit->room?->name ?? 'a removed room' }}</small></h3>
                    <p>{{ $permit->done_by }} &middot; {{ $permit->starts_at->local()->format('j M, H:i') }} to {{ $permit->ends_at->local()->format('H:i') }} &middot; fire watch until {{ $permit->watchEndsAt()->local()->format('H:i') }} &middot; issued by {{ $permit->issuer?->full_name ?? 'someone' }}</p>
                    @if($status === 'fire watch')<p class="hot-work__say">Keep someone at {{ $permit->room?->name }} looking for smoke, sparks or smouldering until {{ $permit->watchEndsAt()->local()->format('H:i') }}.</p>@endif
                    @if($status === 'sign off')<p class="hot-work__say">The fire watch is over. Check the area once more and sign off if all is safe.</p>@endif
                </div>
                <div class="hot-work__actions">
                    <a class="apple-filter-button" href="{{ route('admin.hot-work.pdf', $permit) }}" target="_blank" rel="noopener"><i data-lucide="file-text"></i>Print</a>
                    @if($canIssue)
                        @if($status === 'active')<button type="button" class="apple-filter-button" wire:click="finish({{ $permit->id }})">Work finished</button>@endif
                        @if($status === 'scheduled')<button type="button" class="apple-filter-button" wire:click="cancel({{ $permit->id }})" wire:confirm="Cancel this permit?">Cancel</button>@endif
                        @if($status === 'sign off')<button type="button" class="apple-primary-button" wire:click="signOff({{ $permit->id }})"><i data-lucide="check"></i>Area is safe, sign off</button>@endif
                    @endif
                </div>
            </article>
        @empty
            <p class="apple-empty-state">No hot work going on or planned.</p>
        @endforelse
    </section>

    @if($canIssue)
        <section class="apple-data-card hot-work__form" data-help="hot-work-issue">
            <header class="apple-inventory-heading"><div><h2>Issue a permit</h2><p>Times are Malaysia time.</p></div></header>
            <form wire:submit="issue">
                <div class="hot-work__fields">
                    <label class="apple-operations-field"><span>Room</span><select wire:model="roomId" aria-invalid="{{ $errors->has('roomId') ? 'true' : 'false' }}"><option value="">Choose a room</option>@foreach($rooms as $room)<option value="{{ $room->id }}">{{ $room->name }}@if($room->room_code) ({{ $room->room_code }})@endif</option>@endforeach</select>@error('roomId')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Work</span><input wire:model="work" maxlength="160" placeholder="Welding a bench frame">@error('work')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Done by</span><input wire:model="doneBy" maxlength="120" placeholder="Ahmad, ABC Engineering">@error('doneBy')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Starts</span><input type="datetime-local" wire:model="startsAt">@error('startsAt')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Ends</span><input type="datetime-local" wire:model="endsAt">@error('endsAt')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Fire watch after the work</span><select wire:model="fireWatch">@foreach(\App\Services\HotWorkService::FIRE_WATCH_CHOICES as $minutes)<option value="{{ $minutes }}">{{ $minutes }} minutes</option>@endforeach</select></label>
                </div>
                <fieldset class="hot-work__checks">
                    <legend>Before work starts</legend>
                    @foreach(\App\Services\HotWorkService::PRECAUTIONS as $key => $label)
                        <label><input type="checkbox" wire:model="precautions.{{ $key }}"><span>{{ $label }}</span></label>
                    @endforeach
                    @if($errors->has('precautions.*'))<small class="hot-work__error">Every precaution must be in place before the permit is issued.</small>@endif
                </fieldset>
                <button type="submit" class="apple-primary-button"><i data-lucide="flame"></i>Issue permit</button>
            </form>
        </section>
    @endif

    <section class="apple-data-card">
        <header class="apple-inventory-heading"><div><h2>Past permits</h2></div></header>
        <div class="apple-table-scroll"><table class="apple-data-table hot-work-table"><thead><tr><th>Work</th><th>Room</th><th>When</th><th>Status</th></tr></thead><tbody>
            @forelse($past as $permit)
                <tr wire:key="past-{{ $permit->id }}">
                    <td data-label="Work"><div class="apple-table-value"><span>{{ $permit->work }}</span><small class="apple-table-secondary">{{ $permit->done_by }}</small></div></td>
                    <td data-label="Room">{{ $permit->room?->name ?? '--' }}</td>
                    <td data-label="When">{{ $permit->starts_at->local()->format('j M Y, H:i') }} to {{ $permit->ends_at->local()->format('H:i') }}</td>
                    <td data-label="Status"><div class="apple-table-value"><span>{{ $labels[$permit->status()] }}</span>@if($permit->signer)<small class="apple-table-secondary">by {{ $permit->signer->full_name }}</small>@endif</div></td>
                </tr>
            @empty
                <tr><td colspan="4" class="apple-empty-state">No past permits.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
</div>
