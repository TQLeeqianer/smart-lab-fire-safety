<div class="apple-collection-page claims-page">
    @php($rm = fn ($value) => 'RM '.number_format((float) $value, 2))
    <header class="apple-page-header"><div><h1>Loss &amp; claims</h1><p>After a fire: check each item, add the reports, then download everything the insurer needs in one go.</p></div></header>
    @if($successMessage)<div class="apple-action-success" role="status"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif

    <div class="claims-layout">
        <aside class="claims-side">
            <section class="apple-data-card">
                <header class="apple-inventory-heading"><div><h2>New claim</h2></div></header>
                <form wire:submit="start" class="claims-form">
                    <label class="apple-operations-field"><span>Fire</span><select wire:model="alertId"><option value="">Choose a fire</option>@foreach($fires as $fire)<option value="{{ $fire->id }}">{{ $fire->triggered_at?->local()->format('j M, H:i') }} &middot; {{ $fire->alert_type }} &middot; {{ $fire->sensorNode?->area?->name ?? 'Unknown room' }}@if($fire->source === 'simulation') (practice)@endif</option>@endforeach</select>@error('alertId')<small>{{ $message }}</small>@enderror</label>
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

            <details class="apple-data-card claims-policy" @if(! $policy || $errors->hasAny(['insurer', 'policyNumber', 'sumInsured', 'excess', 'startsOn', 'endsOn', 'insuredName', 'propertyValue'])) open @endif>
                <summary><h2>Insurance policy</h2>@if($policy)<small>{{ $policy->insurer }} &middot; {{ $rm($policy->sum_insured) }}@unless($policy->coversToday()) &middot; <b class="claims-warn">not valid today</b>@endunless</small>@else<small>Not set</small>@endif</summary>
                <form wire:submit="savePolicy" class="claims-form">
                    <label class="apple-operations-field"><span>Insurer</span><input wire:model="insurer" maxlength="160">@error('insurer')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Insured (name on the policy)</span><input wire:model="insuredName" maxlength="160">@error('insuredName')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Policy number</span><input wire:model="policyNumber" maxlength="80">@error('policyNumber')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Sum insured (RM)</span><input wire:model="sumInsured" type="number" min="0" step="0.01">@error('sumInsured')<small>{{ $message }}</small>@enderror</label>
                    <label class="apple-operations-field"><span>Value of everything insured (RM)</span><input wire:model="propertyValue" type="number" min="0" step="0.01"><small class="claims-hint">For the average clause: if this is more than the sum insured, the insurer pays only its share.</small>@error('propertyValue')<small>{{ $message }}</small>@enderror</label>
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
                        <a class="apple-primary-button" href="{{ route('admin.claims.pack', $claim) }}"><i data-lucide="package"></i>Claim pack (all files)</a>
                        <a class="apple-filter-button" href="{{ route('admin.claims.purchase-list', $claim) }}"><i data-lucide="sheet"></i>Purchase list</a>
                        <a class="apple-filter-button" href="{{ route('admin.claims.pdf', $claim) }}" target="_blank" rel="noopener"><i data-lucide="file-text"></i>Claim PDF</a>
                    </div>
                </header>

                <dl class="claims-totals">
                    <div><dt>Buy again</dt><dd>{{ $rm($totals['rebuy']) }}</dd></div>
                    <div><dt>Repairs</dt><dd>{{ $rm($totals['repair']) }}</dd></div>
                    <div><dt>Total loss</dt><dd>{{ $rm($totals['lost']) }}</dd></div>
                    <div class="is-claim"><dt>Insurance pays</dt><dd>{{ $rm($totals['claim']) }}</dd><small>@if($claim->policy)@if($totals['average'] < 1)under-insured: {{ round($totals['average'] * 100) }}% share, @endif after {{ $rm($totals['excess']) }} excess{{ $totals['capped'] ? ', capped at sum insured' : '' }}@else No policy set @endif</small></div>
                </dl>

                @if($claim->status === 'Checking' && $totals['checked'] < $totals['items'])
                    <div class="claims-rest" role="status"><p><b>{{ $totals['items'] - $totals['checked'] }} of {{ $totals['items'] }} items not checked yet.</b> The amounts count only items you mark below as destroyed, used up or can repair.</p>
                        <a class="apple-primary-button" href="#claim-items">Check the items</a>
                        <button type="button" class="apple-filter-button" wire:click="markRest('destroyed')" wire:confirm="Mark every item not checked yet as destroyed?">All destroyed</button>
                        <button type="button" class="apple-filter-button" wire:click="markRest('fine')" wire:confirm="Mark every item not checked yet as fine?">All fine</button>
                    </div>
                @endif

                @php($ready = collect($readiness)->where('done', true)->count())
                <section class="claims-ready" aria-labelledby="claims-ready-title">
                    <h3 id="claims-ready-title">What the insurer needs <small>{{ $ready }} of {{ count($readiness) }} ready</small></h3>
                    <ul>
                        @foreach($readiness as $need)
                            <li class="{{ $need['done'] ? 'is-done' : '' }}"><i data-lucide="{{ $need['done'] ? 'circle-check' : 'circle' }}"></i><div><b>{{ $need['label'] }}</b>@unless($need['done'])<small>{{ $need['hint'] }}</small>@endunless</div></li>
                        @endforeach
                    </ul>
                </section>

                <details class="claims-section" @if($claim->status === 'Checking') open @endif>
                    <summary><h3>Claim form</h3><small>What the insurer's claim form asks</small></summary>
                    <form wire:submit="saveClaimDetails" class="claims-details">
                        <label class="apple-operations-field"><span>Cause of the fire</span><input wire:model="details.cause" maxlength="160" placeholder="e.g. electrical fault in hot plate">@error('details.cause')<small>{{ $message }}</small>@enderror</label>
                        <label class="apple-operations-field"><span>Was anyone in the room?</span><select wire:model="details.premises_occupied"><option value="">Not stated</option><option value="1">Yes</option><option value="0">No, empty</option></select></label>
                        <label class="apple-operations-field claims-wide"><span>What happened</span><textarea wire:model="details.what_happened" rows="3" maxlength="2000"></textarea>@error('details.what_happened')<small>{{ $message }}</small>@enderror</label>
                        <label class="apple-operations-field"><span>Police station</span><input wire:model="details.police_station" maxlength="120"></label>
                        <label class="apple-operations-field"><span>Police report number</span><input wire:model="details.police_report_no" maxlength="60"></label>
                        <label class="apple-operations-field"><span>Bomba station</span><input wire:model="details.bomba_station" maxlength="120"></label>
                        <label class="apple-operations-field"><span>Bomba report (SLKK) number</span><input wire:model="details.bomba_report_no" maxlength="60"></label>
                        <label class="apple-operations-field"><span>Insurer told on</span><input wire:model="details.insurer_notified_on" type="date">@error('details.insurer_notified_on')<small>{{ $message }}</small>@enderror</label>
                        <label class="apple-operations-field"><span>Insurer's claim number</span><input wire:model="details.insurer_claim_no" maxlength="60"></label>
                        <label class="apple-operations-field claims-wide"><span>Other insurance on the same things</span><input wire:model="details.other_insurance" maxlength="255" placeholder="Leave empty if none"></label>
                        <button type="submit" class="apple-secondary-button" @disabled($claim->status === 'Paid')><i data-lucide="save"></i>Save claim form</button>
                    </form>
                </details>

                <details class="claims-section" open>
                    <summary><h3>Papers</h3><small>{{ $claim->documents->count() }} added &middot; reports, invoices, quotations</small></summary>
                    @if($claim->documents->isNotEmpty())
                        <ul class="claims-docs">
                            @foreach($claim->documentsInOrder() as $document)
                                <li wire:key="doc-{{ $document->id }}"><i data-lucide="file"></i><div><b>{{ $kinds[$document->kind] ?? $document->kind }}</b><small>{{ $document->original_name }}</small></div>@unless($claim->status === 'Paid')<button type="button" class="apple-filter-button" wire:click="removeDocument({{ $document->id }})" wire:confirm="Remove {{ $document->original_name }}?">Remove</button>@endunless</li>
                            @endforeach
                        </ul>
                    @endif
                    @unless($claim->status === 'Paid')
                        <form wire:submit="uploadDocument" class="claims-upload">
                            <label class="apple-operations-field"><span>Kind</span><select wire:model="docKind">@foreach($kinds as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('docKind')<small>{{ $message }}</small>@enderror</label>
                            <label class="apple-operations-field"><span>File (PDF or photo)</span><input wire:model="docFile" type="file" accept=".pdf,image/*">@error('docFile')<small>{{ $message }}</small>@enderror</label>
                            <button type="submit" class="apple-secondary-button"><i data-lucide="upload"></i>Add</button>
                        </form>
                    @endunless
                </details>

                <ul class="claims-items" id="claim-items">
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
