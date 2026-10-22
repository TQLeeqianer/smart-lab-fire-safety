<div class="apple-collection-page drills-page">
    <header class="apple-page-header"><div><h1>Drills</h1><p>Every fire drill, how it went and its scorecard. Drills are planned and started from the mobile app; a running drill can be watched live here.</p></div></header>
    <x-admin.section-tabs label="Response sections" :tabs="\App\Support\AdminNavigation::tabs('Response', auth()->user(), request())" />
    <section class="apple-summary-grid drills-summary">
        <article><span><i data-lucide="list-checks"></i></span><p>Drills</p><strong>{{ $drills->count() }}</strong></article>
        <article><span><i data-lucide="play"></i></span><p>Running now</p><strong>{{ $drills->where('status', 'Running')->count() }}</strong></article>
        <article><span><i data-lucide="badge-check"></i></span><p>Average score</p><strong>{{ ($scored = $drills->pluck('scorecard_snapshot.total')->filter(fn ($total) => $total !== null))->isNotEmpty() ? round($scored->avg()).' / 100' : '--' }}</strong></article>
    </section>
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
                        @if($drill->status === 'Running' && in_array($drill->area_id, $twinAreas, true))<a class="apple-room-link" href="{{ route('admin.areas.twin', $drill->area_id).'?drill='.$drill->id }}">Watch live</a>@endif
                        @if($drill->scorecard_snapshot)<a wire:navigate class="apple-room-link" href="{{ route('admin.safety-drills.scorecard', $drill) }}">Scorecard</a>@endif
                        @if($drill->alert_event_id && $canReplay && $drill->status === 'Completed' && in_array($drill->area_id, $twinAreas, true))<a class="apple-room-link" href="{{ route('admin.areas.twin', $drill->area_id).'?presentation=1&replay='.$drill->alert_event_id }}">Replay</a>@endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6" class="apple-empty-state">No drills yet. Plan one from the mobile app.</td></tr>
            @endforelse
        </tbody></table></div>
    </section>
</div>
