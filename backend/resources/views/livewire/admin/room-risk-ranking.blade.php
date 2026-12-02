<div class="apple-collection-page room-risk-page">
    @php($labels = \App\Livewire\Admin\RoomRiskRanking::LABELS)
    @php($levels = ['high' => 'High', 'medium' => 'Medium', 'low' => 'Low'])
    <header class="apple-page-header"><div><h1>Room risk</h1><p>Every room scored from 0 to 100 for fire risk, from what is in it, its alerts in the last {{ \App\Services\RoomRisk::DAYS }} days, whether its sensors can be trusted, its fire equipment and recent hot work. Each point says why and what would bring it down.</p></div></header>

    <section class="room-risk__summary" aria-label="Rooms by risk">
        @foreach($levels as $key => $label)
            @php($count = $rooms->where('level', $key)->count())
            <button type="button" wire:click="showLevel('{{ $key }}')" aria-pressed="{{ $level === $key ? 'true' : 'false' }}" class="apple-data-card room-risk__count is-{{ $key }} {{ $level === $key ? 'is-selected' : '' }}"><span>{{ $label }} risk</span><b>{{ $count }}</b><small>{{ $key === 'high' ? \App\Services\RoomRisk::HIGH.' or more' : ($key === 'medium' ? \App\Services\RoomRisk::MEDIUM.' to '.(\App\Services\RoomRisk::HIGH - 1) : 'under '.\App\Services\RoomRisk::MEDIUM) }}</small></button>
        @endforeach
    </section>

    @if($firstFixes->isNotEmpty())
        <section class="apple-data-card room-risk__fixes" data-help="room-risk-fixes">
            <header class="apple-inventory-heading"><div><h2>Do these first</h2><p>The biggest parts of the scores, and what to do about each.</p></div></header>
            <ol>
                @foreach($firstFixes as $fix)
                    <li><span class="room-risk__minus">{{ $fix['points'] }} pts</span><div><b>{{ $fix['room']->name }}:</b> {{ $fix['fix'] }}<small>{{ $fix['reason'] }}</small></div></li>
                @endforeach
            </ol>
        </section>
    @endif

    <section class="apple-data-card room-risk__list" data-help="room-risk-list">
        <header class="apple-inventory-heading"><div><h2>All rooms</h2><p>Highest risk first. Open a room to see every part of its score.</p></div>@if($filtered)<span class="room-risk__shown">{{ $shown->count() }} of {{ $rooms->count() }} rooms</span>@endif</header>
        @if($rooms->isNotEmpty())
            <div class="apple-directory-controls room-risk__filters">
                <label><i data-lucide="search"></i><input wire:model.live.debounce.250ms="search" type="search" placeholder="Search room name or code" aria-label="Search rooms"></label>
                <select wire:model.live="building" aria-label="Building"><option value="">All buildings</option>@foreach($buildings as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select>
                <select wire:model.live="level" aria-label="Risk"><option value="">Any risk</option>@foreach($levels as $key => $label)<option value="{{ $key }}">{{ $label }} risk</option>@endforeach</select>
                @if($filtered)<button type="button" class="apple-filter-button" wire:click="clearFilters">Show all</button>@endif
            </div>
        @endif
        @if($rooms->isNotEmpty() && $shown->isEmpty())
            <p class="apple-empty-state room-risk__none">No rooms match. Try another building or risk level.</p>
        @endif
        @forelse($shown as $item)
            <details class="room-risk__room is-{{ $item['level'] }}" wire:key="risk-{{ $item['room']->id }}" @if($loop->first) open @endif>
                <summary>
                    <span class="room-risk__name"><b>{{ $item['room']->name }}</b><small>{{ collect([$item['room']->room_code, $buildings[$item['room']->building_id] ?? null])->filter()->join(' · ') }}</small></span>
                    <span class="room-risk__meter" role="img" aria-label="Score {{ $item['score'] }} of 100"><span style="width: {{ max(2, $item['score']) }}%"></span></span>
                    <span class="room-risk__score"><b>{{ $item['score'] }}</b><em class="room-risk__level">{{ $levels[$item['level']] }}</em></span>
                </summary>
                <table class="room-risk__parts">
                    <thead><tr><th>Part</th><th>Points</th><th>Why</th><th>What would lower it</th></tr></thead>
                    <tbody>
                        @foreach($item['parts'] as $part)
                            <tr class="{{ $part['points'] ? '' : 'is-zero' }}">
                                <td data-label="Part">{{ $labels[$part['key']] }}</td>
                                <td data-label="Points"><b>{{ $part['points'] }}</b> / {{ $part['max'] }}</td>
                                <td data-label="Why">{{ $part['reason'] }}</td>
                                <td data-label="What would lower it">{{ $part['fix'] ?? '--' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="room-risk__links"><a wire:navigate href="{{ $roomLinks[$item['room']->id] ?? route('admin.areas.twin', $item['room']) }}">Open the room</a></p>
            </details>
        @empty
            @if($rooms->isEmpty())<p class="apple-empty-state">No rooms yet. Add rooms in Buildings &amp; rooms.</p>@endif
        @endforelse
    </section>
    <p class="room-risk__note">The score is a guide for the safety officer to decide what to fix first, not an official rating.</p>
</div>
