<div class="apple-collection-page claims-page">
    @php($rm = fn ($value) => 'RM '.number_format((float) $value, 2))
    <header class="apple-page-header"><div><h1>Loss &amp; claims</h1><p>After a fire: check each item, then download the purchase list and the claim.</p></div></header>
    @if($successMessage)<div class="apple-action-success" role="status"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif

    <div class="claims-layout">
        <aside class="claims-side">
            <section class="apple-data-card">
                <header class="apple-inventory-heading"><div><h2>New claim</h2></div></header>
                <form wire:submit="start" class="claims-form">
                    <label class="apple-operations-field"><span>Fire</span><select wire:model="alertId"><option value="">Choose a fire</option>@foreach($fires as $fire)<option value="{{ $fire->id }}">{{ $fire->triggered_at?->local()->format('j M Y') }} &middot; {{ $fire->sensorNode?->area?->name ?? 'Unknown room' }}@if($fire->source === 'simulation') (practice)@endif</option>@endforeach</select>@error('alertId')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>or a room</span><select wire:model="roomId"><option value="">Choose a room</option>@foreach($rooms as $room)<option value="{{ $room->id }}">{{ $room->name }}@if($room->room_code) ({{ $room->room_code }})@endif</option>@endforeach</select></label>
                    <button type="submit" class="apple-primary-button"><i data-lucide="clipboard-plus"></i>Start claim</button>
                </form>
            </section>

            <section class="apple-data-card">
                <header class="apple-inventory-heading"><div><h2>Claims</h2></div></header>
                @forelse($claims as $item)
                    <button type="button" class="claims-pick {{ $claim?->id === $item->id ? 'is-active' : '' }}" wire:click="open({{ $item->id }})" wire:key="claim-{{ $item->id }}">
                        <b>{{ $item->room?->name ?? 'Room removed' }}</b><small>{{ $item->incident_at?->local()->format('j M Y') }} &middot; {{ $item->status }}</small>
                    </button>
                @empty
                    <p class="apple-empty-state">No claims yet.</p>
                @endforelse
            </section>

            <details class="apple-data-card claims-policy" @if(! $policy || $errors->hasAny(['insurer', 'policyNumber', 'sumInsured', 'excess', 'startsOn', 'endsOn'])) open @endif>
                <summary><h2>Insurance policy</h2>@if($policy)<small>{{ $policy->insurer }} &middot; {{ $rm($policy->sum_insured) }}@unless($policy->coversToday()) &middot; <b class="claims-warn">not valid today</b>@endunless</small>@else<small>Not set</small>@endif</summary>
                <form wire:submit="savePolicy" class="claims-form">
                    <label class="apple-operations-field"><span>Insurer</span><input wire:model="insurer" maxlength="160">@error('insurer')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Policy number</span><input wire:model="policyNumber" maxlength="80">@error('policyNumber')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Sum insured (RM)</span><input wire:model="sumInsured" type="number" min="0" step="0.01">@error('sumInsured')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Excess (RM)</span><input wire:model="excess" type="number" min="0" step="0.01">@error('excess')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>From</span><input wire:model="startsOn" type="date">@error('startsOn')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>To</span><input wire:model="endsOn" type="date">@error('endsOn')<small>{{ $message }}</small>@enderror</label>
                    <button type="submit" class="apple-secondary-button"><i data-lucide="save"></i>Save policy</button>
                </form>
            </details>
        </aside>

        <section class="apple-data-card claims-main">
            @if(! $claim)
                <p class="apple-empty-state">Start a claim for a fire to check what was lost.</p>
            @else
                <header class="apple-inventory-heading claims-head">
                    <div><h2>{{ $claim->room?->name ?? 'Room removed' }}</h2><p>{{ $claim->incident_at?->local()->format('j M Y, H:i') }} &middot; {{ $claim->status }} &middot; {{ $totals['checked'] }} of {{ $totals['items'] }} checked</p></div>
                    <div class="claims-actions">
                        <a class="apple-filter-button" href="{{ route('admin.claims.purchase-list', $claim) }}"><i data-lucide="sheet"></i>Purchase list</a>
                        <a class="apple-filter-button" href="{{ route('admin.claims.pdf', $claim) }}" target="_blank" rel="noopener"><i data-lucide="file-text"></i>Claim PDF</a>
                    </div>
                </header>

                <dl class="claims-totals">
                    <div><dt>Buy again</dt><dd>{{ $rm($totals['rebuy']) }}</dd></div>
                    <div><dt>Repairs</dt><dd>{{ $rm($totals['repair']) }}</dd></div>
                    <div><dt>Total loss</dt><dd>{{ $rm($totals['lost']) }}</dd></div>
                    <div class="is-claim"><dt>Insurance pays</dt><dd>{{ $rm($totals['claim']) }}</dd><small>@if($claim->policy)after {{ $rm($totals['excess']) }} excess{{ $totals['capped'] ? ', capped at sum insured' : '' }}@else No policy set @endif</small></div>
                </dl>

                @if($claim->status === 'Checking' && $totals['checked'] < $totals['items'])
                    <div class="claims-rest"><span>Not checked yet: {{ $totals['items'] - $totals['checked'] }}</span>
                        <button type="button" class="apple-filter-button" wire:click="markRest('destroyed')" wire:confirm="Mark every item not checked yet as destroyed?">All destroyed</button>
                        <button type="button" class="apple-filter-button" wire:click="markRest('fine')" wire:confirm="Mark every item not checked yet as fine?">All fine</button>
                    </div>
                @endif

                <ul class="claims-items">
                    @forelse($claim->items as $item)
                        <li wire:key="item-{{ $item->id }}" class="is-{{ $item->condition }}">
                            <div class="claims-item__name"><b>{{ $item->name }}</b><small>{{ $item->kind }} &middot; {{ $rm($item->value) }}@if($item->purchase_date) &middot; bought {{ $item->purchase_date->format('M Y') }}@endif</small>@if($item->contents)<small>{{ $item->contents }}</small>@endif</div>
                            <div class="claims-item__choice" role="group" aria-label="Condition of {{ $item->name }}">
                                @foreach(['destroyed', 'repairable', 'used_up', 'fine'] as $choice)
                                    <button type="button" wire:click="mark({{ $item->id }}, '{{ $choice }}')" aria-pressed="{{ $item->condition === $choice ? 'true' : 'false' }}" @disabled($claim->status === 'Paid')>{{ $conditions[$choice] }}</button>
                                @endforeach
                            </div>
                            <div class="claims-item__more">
                                @if($item->condition === 'repairable')<label><span>Repair RM</span><input wire:model="repairCosts.{{ $item->id }}" type="number" min="0" step="0.01" inputmode="decimal">@error("repairCosts.$item->id")<small>{{ $message }}</small>@enderror</label>@endif
                                <label><span>Note</span><input wire:model="notes.{{ $item->id }}" maxlength="255"></label>
                                <label class="claims-photo"><span>@if($item->photo_path)<i data-lucide="image"></i>Photo kept @else Photo @endif</span><input wire:model="photos.{{ $item->id }}" type="file" accept="image/*">@error("photos.$item->id")<small>{{ $message }}</small>@enderror</label>
                                <button type="button" class="apple-filter-button" wire:click="saveDetails({{ $item->id }})">Save</button>
                            </div>
                        </li>
                    @empty
                        <li class="apple-empty-state">Nothing was recorded in this room.</li>
                    @endforelse
                </ul>

                <footer class="claims-foot">
                    @if($claim->status === 'Checking')
                        <button type="button" class="apple-primary-button" wire:click="send" wire:confirm="Mark this claim as sent to the insurer?"><i data-lucide="send"></i>Mark as sent</button>@error('send')<small class="claims-warn">{{ $message }}</small>@enderror
                    @elseif($claim->status === 'Sent')
                        <form wire:submit="paid" class="claims-paid"><label class="apple-operations-field"><span>Amount paid (RM)</span><input wire:model="paidAmount" type="number" min="0" step="0.01">@error('paidAmount')<small>{{ $message }}</small>@enderror</label><button type="submit" class="apple-primary-button"><i data-lucide="badge-check"></i>Mark as paid</button></form>
                    @else
                        <p>Paid {{ $rm($claim->settled_amount) }}.</p>
                    @endif
                </footer>
            @endif
        </section>
    </div>
</div>
