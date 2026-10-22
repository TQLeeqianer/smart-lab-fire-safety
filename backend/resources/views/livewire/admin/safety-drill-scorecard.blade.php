<div class="apple-settings-page">
    <header class="apple-page-header">
        <div><x-admin.breadcrumb :items="[['Drills', route('admin.drills')], [$drill->reference, null]]" /><span>SAFETY DRILL EVIDENCE</span><h1>Demo Rating</h1><p>{{ $drill->reference }} @if($drill->alert_event_id)&bull; ALT-{{ str_pad((string) $drill->alert_event_id, 4, '0', STR_PAD_LEFT) }}@endif &bull; {{ ucfirst(str_replace('_', ' ', $drill->scenario)) }} &bull; {{ strtoupper($drill->source) }}</p></div>
        <a class="apple-filter-button" href="{{ route('admin.areas.twin', $drill->area_id).'?presentation=1&drill='.$drill->id }}"><i data-lucide="scan-line"></i>Open Command Centre</a>
    </header>
    <section class="drill-score-summary">
        <article><span><i data-lucide="badge-check"></i></span><p>Demo Rating</p><strong>{{ $scorecard['total'] }} / 100</strong><small>{{ $scorecard['label'] }}</small></article>
        <article><span><i data-lucide="timer"></i></span><p>Target profile</p><strong>Version {{ data_get($scorecard, 'training_profile.version', 1) }}</strong><small>Acknowledgement {{ data_get($scorecard, 'training_profile.acknowledgement_target_seconds', 60) }}s &bull; Response {{ data_get($scorecard, 'training_profile.response_start_target_seconds', 120) }}s</small></article>
    </section>
    <section class="apple-data-card">
        <div class="apple-table-scroll"><table class="apple-data-table">
            <thead><tr><th>Dimension</th><th>Weight</th><th>Target</th><th>Actual</th><th>Evidence</th><th>Points</th></tr></thead>
            <tbody>@foreach($scorecard['dimensions'] as $dimension)<tr>
                <td><b>{{ $dimension['name'] }}</b>@if($dimension['gap'])<small style="display:block;color:#b42318;margin-top:4px">{{ $dimension['gap'] }}</small>@endif</td>
                <td>{{ $dimension['weight'] }}</td><td>{{ $dimension['target'] }}</td><td>{{ $dimension['actual'] ?? 'Unavailable' }}</td><td>{{ $dimension['evidence_reference'] ?? 'No evidence' }}</td><td><b>{{ $dimension['points'] }} / {{ $dimension['weight'] }}</b></td>
            </tr>@endforeach</tbody>
        </table></div>
    </section>
    <p class="apple-inline-message">{{ $scorecard['label'] }}</p>
</div>
