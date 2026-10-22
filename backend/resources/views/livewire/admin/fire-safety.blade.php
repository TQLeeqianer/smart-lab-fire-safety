<div class="apple-collection-page fire-safety-page">
    <header class="apple-page-header"><div><h1>Fire safety checks</h1><p>Monthly checks of extinguishers and other fire safety equipment, their service dates, and how ready the lab is for a BOMBA inspection.</p></div><div class="apple-header-actions"><a class="apple-filter-button" href="{{ route('admin.fire-safety.pdf') }}" target="_blank" rel="noopener" data-help="fire-pdf"><i data-lucide="file-text"></i>BOMBA checklist (PDF)</a></div></header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    @if($successMessage)<div class="apple-action-success"><i data-lucide="circle-check"></i>{{ $successMessage }}</div>@endif

    @php($tone = $summary['score'] >= 90 ? 'ok' : ($summary['score'] >= 70 ? 'warn' : 'risk'))
    <section class="fire-score apple-data-card" data-help="fire-score">
        <div class="fire-score__ring is-{{ $tone }}" style="--score: {{ $summary['score'] }}" role="img" aria-label="Readiness score {{ $summary['score'] }} percent"><div><strong>{{ $summary['score'] }}%</strong><span>{{ $summary['label'] }}</span></div></div>
        <div class="fire-score__rules">
            <h2>Inspection readiness</h2>
            <ul>
                @foreach($summary['rules'] as $rule)
                    @php($ruleOk = $rule['total'] === 0 || $rule['passed'] === $rule['total'])
                    <li class="{{ $ruleOk ? 'is-ok' : 'is-risk' }}"><i data-lucide="{{ $ruleOk ? 'circle-check' : 'circle-alert' }}" aria-hidden="true"></i><span>{{ $rule['label'] }}</span><b>{{ $rule['total'] === 0 ? 'None yet' : $rule['passed'].' of '.$rule['total'] }}</b></li>
                @endforeach
            </ul>
            <p class="fire-score__note">A guide for the safety officer from the records kept here, not an official BOMBA certificate.</p>
        </div>
    </section>

    @if($checking)
        <section class="apple-data-card fire-check" data-help="fire-check-form" wire:key="check-{{ $checking['asset']->id }}">
            <header class="apple-inventory-heading"><div><h2>Check {{ $checking['name'] }}</h2><p>{{ $checking['room'] }}. Untick anything that is not right.</p></div></header>
            <form wire:submit="saveCheck" class="fire-check__form">
                <fieldset class="fire-check__items">
                    <legend class="sr-only">Checklist</legend>
                    @foreach($checkItems as $key => $label)
                        <label class="fire-check__item"><input type="checkbox" wire:model="answers.{{ $key }}"><span>{{ $label }}</span></label>
                    @endforeach
                </fieldset>
                <div class="fire-check__fields">
                    @if($checking['extinguisher'])
                        <label class="apple-operations-field"><span>Next service date on the tag</span><input type="date" wire:model="serviceDueOn" aria-invalid="{{ $errors->has('serviceDueOn') ? 'true' : 'false' }}">@error('serviceDueOn')<small>{{ $message }}</small>@enderror</label>
                    @endif
                    <label class="apple-operations-field"><span>Notes</span><textarea wire:model="checkNotes" rows="2" placeholder="Optional: what was wrong or what you did"></textarea>@error('checkNotes')<small>{{ $message }}</small>@enderror</label>
                </div>
                <div class="fire-check__actions"><button class="apple-primary-button" type="submit"><i data-lucide="clipboard-check"></i>Save check</button><button class="apple-filter-button" type="button" wire:click="cancelCheck">Cancel</button></div>
            </form>
        </section>
    @endif

    <section class="apple-data-card fire-todo" data-help="fire-todo">
        <header class="apple-inventory-heading"><div><h2>To fix</h2><p>What stands between the lab and a clean inspection.</p></div></header>
        @forelse($summary['todo'] as $todo)
            <div class="fire-todo__row">
                <i data-lucide="circle-alert" aria-hidden="true"></i><span>{{ $todo['text'] }}</span>
                @switch($todo['action'])
                    @case('check')<button type="button" class="apple-filter-button" wire:click="startCheck({{ $todo['asset_id'] }})">Check now</button>@break
                    @case('add')<a wire:navigate class="apple-filter-button" href="{{ route('admin.assets') }}">Add equipment</a>@break
                    @case('sensor')@if(auth()->user()->hasPermission('sensor.manage'))<a wire:navigate class="apple-filter-button" href="{{ route('admin.sensor-nodes') }}">Open sensors</a>@endif @break
                    @case('drill')@if(auth()->user()->hasPermission('drill.view'))<a wire:navigate class="apple-filter-button" href="{{ route('admin.drills') }}">Open drills</a>@endif @break
                @endswitch
            </div>
        @empty
            <p class="apple-empty-state">Nothing to fix. Keep up the monthly checks.</p>
        @endforelse
    </section>

    <section class="apple-data-card" data-help="fire-equipment">
        <header class="apple-inventory-heading"><div><h2>Fire safety equipment</h2><p>Everything recorded as Safety Equipment in All equipment. Check each one once a month.</p></div></header>
        <div class="apple-table-scroll"><table class="apple-data-table fire-equipment-table"><thead><tr><th>Equipment</th><th>Room</th><th>Last check</th><th>Monthly check</th><th>Service date</th><th><span class="sr-only">Check</span></th></tr></thead><tbody>
            @forelse($equipment as $item)
                <tr wire:key="fire-asset-{{ $item['asset']->id }}">
                    <td data-label="Equipment"><div class="apple-table-value"><b>{{ $item['name'] }}</b><small class="apple-table-secondary">{{ $item['extinguisher'] ? 'Extinguisher' : ($item['asset']->assetType?->name ?? 'Safety equipment') }}</small></div></td>
                    <td data-label="Room">{{ $item['room'] }}</td>
                    <td data-label="Last check">@if($item['check'])<div class="apple-table-value"><span>{{ $item['check']->checked_at->local()->format('d M Y') }}</span><small class="apple-table-secondary">{{ $item['check']->checker?->full_name ?? 'Unknown' }}</small></div>@else -- @endif</td>
                    <td data-label="Monthly check"><div class="apple-table-value">
                        <span class="apple-table-status {{ match ($item['monthly']) { 'ok' => $item['monthlySoon'] ? 'is-warn' : 'is-ok', 'problem', 'overdue' => 'is-risk', default => 'is-warn' } }}">{{ match ($item['monthly']) { 'ok' => $item['monthlySoon'] ? 'Due soon' : 'Done', 'problem' => 'Problem found', 'overdue' => 'Overdue', default => 'Never checked' } }}</span>
                        @if($item['problems'])<small class="apple-table-secondary">{{ implode('; ', $item['problems']) }}</small>@endif
                    </div></td>
                    <td data-label="Service date">
                        @if($item['extinguisher'])<span class="apple-table-status {{ match ($item['service']) { 'ok' => 'is-ok', 'soon', 'missing' => 'is-warn', default => 'is-risk' } }}">{{ $item['serviceDue']?->format('d M Y') ?? 'Not recorded' }}</span>@else<span class="apple-table-secondary">Not needed</span>@endif
                    </td>
                    <td data-label="Check"><button type="button" class="apple-filter-button" wire:click="startCheck({{ $item['asset']->id }})"><i data-lucide="clipboard-check"></i>Check now</button></td>
                </tr>
            @empty
                <tr><td colspan="6" class="apple-empty-state">No fire safety equipment recorded yet. Add extinguishers in All equipment with the kind set to a Safety Equipment type.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>

    <section class="apple-data-card">
        <header class="apple-inventory-heading"><div><h2>Recent checks</h2></div></header>
        <div class="apple-table-scroll"><table class="apple-data-table fire-recent-table"><thead><tr><th>When</th><th>Equipment</th><th>Checked by</th><th>Result</th><th>Notes</th></tr></thead><tbody>
            @forelse($recent as $check)
                <tr wire:key="fire-check-{{ $check->id }}">
                    <td data-label="When">{{ $check->checked_at->local()->format('d M Y, H:i') }}</td>
                    <td data-label="Equipment"><div class="apple-table-value"><span>{{ $check->asset?->asset_name ?? 'Removed item' }}</span><small class="apple-table-secondary">{{ $check->asset?->area?->name }}</small></div></td>
                    <td data-label="Checked by">{{ $check->checker?->full_name ?? 'Unknown' }}</td>
                    <td data-label="Result"><span class="apple-table-status {{ $check->passed ? 'is-ok' : 'is-risk' }}">{{ $check->passed ? 'All fine' : count($check->failed_items ?? []).' problem'.(count($check->failed_items ?? []) === 1 ? '' : 's') }}</span></td>
                    <td data-label="Notes">{{ $check->notes ?? '--' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="apple-empty-state">No checks recorded yet.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
</div>
