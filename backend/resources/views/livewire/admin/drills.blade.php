<div class="apple-collection-page drills-page">
    <header class="apple-page-header"><div><h1>Drills</h1><p>Every fire drill, how it went and its scorecard. Plan and start a drill here or in the app; responders take part in the app and a running drill can be watched live here.</p></div>@if($canManage)<button type="button" class="apple-primary-button" wire:click="$toggle('planning')"><i data-lucide="plus"></i>Plan a drill</button>@endif</header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    <section class="apple-summary-grid drills-summary">
        <article><span><i data-lucide="list-checks"></i></span><p>Drills</p><strong>{{ $drills->count() }}</strong></article>
        <article><span><i data-lucide="play"></i></span><p>Running now</p><strong>{{ $drills->where('status', 'Running')->count() }}</strong></article>
        <article><span><i data-lucide="badge-check"></i></span><p>Average score</p><strong>{{ ($scored = $drills->pluck('scorecard_snapshot.total')->filter(fn ($total) => $total !== null))->isNotEmpty() ? round($scored->avg()).' / 100' : '--' }}</strong></article>
    </section>
    @if($message)<p class="apple-action-success"><i data-lucide="circle-check"></i>{{ $message }}</p>@endif
    @foreach(['readiness', 'status', 'assignments'] as $key)@error($key)<p class="apple-form-error drills-error">{{ is_array($message) ? implode(' ', $message) : $message }}</p>@enderror @endforeach
    @if($canManage && $planning)
        <section class="apple-data-card drills-plan">
            <form wire:submit="planDrill" class="twin-management-form drills-plan__form">
                <h3>Plan a drill</h3>
                <label>Room<select wire:model="planAreaId"><option value="">Choose a room</option>@foreach($rooms as $room)<option value="{{ $room->id }}">{{ $room->name }}</option>@endforeach</select>@error('planAreaId')<small>{{ $message }}</small>@enderror</label>
                <label>Scenario<select wire:model="planScenario"><option value="">Choose a scenario</option>@foreach($scenarios as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>@error('planScenario')<small>{{ $message }}</small>@enderror</label>
                <div class="places-add-building__actions"><button type="button" class="apple-secondary-button" wire:click="$set('planning', false)">Cancel</button><button type="submit" class="apple-primary-button">Plan drill</button></div>
            </form>
        </section>
    @endif
    <div class="apple-table-controls admin-toolbar">
        <select class="apple-filter-select" wire:model.live="status" aria-label="Drill status"><option value="All">All statuses</option>@foreach($statuses as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select>
    </div>
    <section class="apple-data-card" data-help="drill-list">
        <div class="apple-table-scroll"><table class="apple-data-table"><thead><tr><th>Drill</th><th>Room</th><th>Status</th><th>When</th><th>Score</th><th>Open</th></tr></thead><tbody>
            @forelse($drills as $drill)
                <tr wire:key="drill-{{ $drill->id }}">
                    <td data-label="Drill"><div class="apple-table-value"><b>{{ str($drill->scenario)->replace('_', ' ')->title() }}</b><small class="apple-table-secondary">{{ $drill->reference }}</small></div></td>
                    <td data-label="Room">@if(isset($roomLinks[$drill->area_id]))<a wire:navigate class="apple-room-link" href="{{ $roomLinks[$drill->area_id] }}">{{ $drill->area?->name }}</a>@else{{ $drill->area?->name ?? '--' }}@endif</td>
                    <td data-label="Status"><span class="apple-table-status {{ match ($drill->status) { 'Completed' => 'is-ok', 'Running' => 'is-risk', default => '' } }}">{{ $drill->status }}</span></td>
                    <td data-label="When">{{ ($drill->started_at ?? $drill->created_at)?->local()->format('d M Y, H:i') }}</td>
                    <td data-label="Score">@if($drill->scorecard_snapshot){{ $drill->scorecard_snapshot['total'] }} / 100 <small class="apple-table-secondary">{{ $drill->scorecard_snapshot['label'] }}</small>@else -- @endif</td>
                    <td data-label="Open"><div class="drills-actions">
                        @if($canManage && $drill->status === 'Draft')<button type="button" class="apple-room-link" wire:click="markReady({{ $drill->id }})">Mark ready</button>@endif
                        @if($canManage && $drill->status === 'Ready')<button type="button" class="apple-room-link" wire:click="startDrill({{ $drill->id }})" wire:confirm="Start this drill now? Responders get it in the app.">Start</button>@endif
                        @if($drill->status === 'Running' && in_array($drill->area_id, $twinAreas, true))<a class="apple-room-link" href="{{ route('admin.areas.twin', $drill->area_id).'?drill='.$drill->id }}">Watch live</a>@endif
                        @if($drill->scorecard_snapshot)<a wire:navigate class="apple-room-link" href="{{ route('admin.safety-drills.scorecard', $drill) }}">Scorecard</a>@endif
                        @if($drill->alert_event_id && $canReplay && $drill->status === 'Completed' && in_array($drill->area_id, $twinAreas, true))<a class="apple-room-link" href="{{ route('admin.areas.twin', $drill->area_id).'?presentation=1&replay='.$drill->alert_event_id }}">Replay</a>@endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6" class="apple-empty-state">No drills yet.@if($canManage) Click Plan a drill to set one up.@endif</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
    @if($canSetTargets)
        <section class="apple-data-card drills-plan" data-help="drill-targets">
            <form wire:submit="saveTargets" class="twin-management-form drills-plan__form">
                <h3>Time targets</h3>
                <small style="grid-column:1/-1">Each drill is scored against these. A drill keeps the targets it started with.</small>
                <label>Acknowledge within (seconds)<input wire:model="acknowledgementTarget" type="number" min="1" max="3600">@error('acknowledgementTarget')<small>{{ $message }}</small>@enderror</label>
                <label>Start responding within (seconds)<input wire:model="responseStartTarget" type="number" min="1" max="7200">@error('responseStartTarget')<small>{{ $message }}</small>@enderror</label>
                <div class="places-add-building__actions"><button type="submit" class="apple-primary-button">Save targets</button></div>
            </form>
        </section>
    @endif
</div>
