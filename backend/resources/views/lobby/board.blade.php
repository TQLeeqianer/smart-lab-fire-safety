@php($now = now()->local())
@php($fireRooms = $rooms->where('state', 'fire'))
@php($fireNames = $fireRooms->map(fn ($item) => $item['room']->name)->join(', ', ' and '))
@php($useExits = $exits->where('blocked', false))
@php($avoidExits = $exits->where('blocked', true))
<div class="lobby" data-state="{{ $state }}">
    <header class="lobby__top">
        <div><p class="lobby__brand">SAFELAB SENTINEL</p><h1>{{ $building->name }}</h1></div>
        <div class="lobby__clock"><b data-clock>{{ $now->format('H:i') }}</b><span>{{ $now->format('l, j F Y') }}</span></div>
    </header>

    @if($state === 'fire')
        <section class="lobby__alarm" role="alert">
            @if($practice)<p class="lobby__practice">PRACTICE DRILL &middot; LATIHAN &middot; 演练</p>@endif
            <h2>FIRE ALARM. LEAVE THE BUILDING NOW.</h2>
            <p class="lobby__langs">KELUAR DARI BANGUNAN SEKARANG &middot; 立即离开大楼</p>
            <p class="lobby__where">{{ $fires->first()->alert_type }} in <b>{{ $fireNames }}</b> since {{ $fires->min('triggered_at')->local()->format($fires->min('triggered_at')->local()->isToday() ? 'H:i' : 'j M, H:i') }}</p>
        </section>
        <div class="lobby__steps">
            <div class="lobby__step is-go">
                <span>Use</span>
                @if($useExits->isNotEmpty())
                    <b>{{ $useExits->pluck('label')->join(' or ') }}</b>
                @else
                    <b>The nearest exit away from {{ $fireNames }}</b>
                @endif
                @if($avoidExits->isNotEmpty())<small>Do not use {{ $avoidExits->map(fn ($exit) => $exit['label'].($exit['room'] ? ' (in '.$exit['room'].')' : ''))->join(', ', ' or ') }}</small>@else<small>Keep away from {{ $fireNames }}</small>@endif
            </div>
            <div class="lobby__step">
                <span>Go to &middot; Pergi ke &middot; 前往</span>
                <b>{{ $point?->currentName() ?? 'The fire assembly point' }}</b>
                <small>Do not use the lift. Do not go back in.</small>
            </div>
            <div class="lobby__step is-call">
                <span>Emergency</span>
                <b>999</b>
                <small>Bomba and ambulance</small>
            </div>
        </div>
    @elseif($state === 'warning')
        <section class="lobby__notice" role="status">
            <h2>{{ $warnings->first()->alert_type }} in {{ $rooms->where('state', 'warning')->map(fn ($item) => $item['room']->name)->join(', ', ' and ') }}</h2>
            <p>Staff are checking it. There is no need to leave. If the fire alarm sounds, leave by the nearest emergency exit.</p>
        </section>
    @else
        @php($silent = $rooms->where('label', 'Sensor offline')->count())
        @if($silent > 0)
        {{-- No alarm is not the same as safe: a room whose sensor is silent is not being watched. --}}
        <section class="lobby__clear is-unknown" role="status">
            <span class="lobby__tick" aria-hidden="true">?</span>
            <div><h2>No fire alarm</h2><p>{{ $silent }} {{ str('room')->plural($silent) }} with a sensor that is not reporting, so {{ $silent === 1 ? 'it' : 'they' }} cannot be confirmed safe &middot; checked {{ $now->format('H:i:s') }}</p></div>
        </section>
        @else
        <section class="lobby__clear" role="status">
            <span class="lobby__tick" aria-hidden="true">&#10003;</span>
            <div><h2>All clear</h2><p>{{ $rooms->where('state', 'clear')->count() }} of {{ $rooms->count() }} {{ str('room')->plural($rooms->count()) }} watched by live sensors &middot; checked {{ $now->format('H:i:s') }}</p></div>
        </section>
        @endif
    @endif

    <div class="lobby__body">
        @if($plan)
            <figure class="lobby__plan">
                <div class="lobby__plan-box"><div class="lobby__plan-frame" style="--plan-aspect: {{ $plan['aspect'] }}">
                    @if($plan['image'])<img src="{{ Storage::url($plan['image']) }}" alt="">@endif
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="Floor plan of {{ $building->name }}">
                        @foreach($plan['zones'] as $zone)
                            @php($roomState = $zone['room'] ? ($rooms->first(fn ($item) => $item['room']->id === $zone['room']->id)['state'] ?? 'muted') : 'muted')
                            <polygon class="lobby__zone is-{{ $roomState }}" points="{{ $zone['points'] }}" />
                        @endforeach
                    </svg>
                    @foreach($plan['zones'] as $zone)
                        <span class="lobby__zone-label {{ $zone['fire'] ? 'is-fire' : '' }}" style="left:{{ $zone['centre'][0] * 100 }}%;top:{{ $zone['centre'][1] * 100 }}%">{{ $zone['fire'] ? 'FIRE: ' : '' }}{{ $zone['room']?->name ?? $zone['name'] }}</span>
                    @endforeach
                    @foreach($exits as $exit)
                        <span class="lobby__exit {{ $exit['blocked'] ? 'is-blocked' : '' }} {{ $exit['x'] < 25 ? 'is-left' : ($exit['x'] > 75 ? 'is-right' : '') }}" style="left:{{ $exit['x'] }}%;top:{{ $exit['y'] }}%"><i aria-hidden="true">{!! $exit['blocked'] ? '&#10005;' : '&#10140;' !!}</i>{{ $exit['label'] }}@if($exit['blocked']) &middot; do not use @endif</span>
                    @endforeach
                </div></div>
                <figcaption>{{ $plan['floor'] ? $plan['floor'].' floor' : 'Floor plan' }} &middot; <span class="is-go">green arrow: exit to use</span>@if($avoidExits->isNotEmpty()) &middot; <span class="is-stop">red cross: exit to avoid</span>@endif</figcaption>
            </figure>
        @endif

        <aside class="lobby__side">
            @if($state === 'fire')
                <section class="lobby__panel">
                    <h3>Roll call at {{ $point?->currentName() ?? 'the assembly point' }}</h3>
                    @if($rollCall)
                        <div class="lobby__counts">
                            <div class="is-ok"><b>{{ $rollCall['safe'] }}</b><span>safe</span></div>
                            <div class="is-help"><b>{{ $rollCall['help'] }}</b><span>need help</span></div>
                            <div class="is-wait"><b>{{ $rollCall['inside'] }}</b><span>still signed in to a lab</span></div>
                        </div>
                        <p>Scan the QR code at the assembly point to say you are safe.</p>
                    @else
                        <p>No roll call is running. Report to the person in charge at the assembly point.</p>
                    @endif
                </section>
            @endif
            <section class="lobby__panel">
                <h3>{{ $state === 'fire' ? 'Rooms affected' : 'Rooms' }}</h3>
                <ul class="lobby__rooms">
                    @foreach($state === 'fire' ? $rooms->whereIn('state', ['fire', 'warning']) : $rooms as $item)
                        <li class="is-{{ $item['state'] }}"><span><b>{{ $item['room']->name }}</b>@if($item['room']->room_code)<small>{{ $item['room']->room_code }}</small>@endif</span><em>@if($item['temperature'] !== null && $item['state'] !== 'muted'){{ number_format($item['temperature'], 1) }} °C &middot; @endif{{ $item['label'] }}</em></li>
                    @endforeach
                </ul>
            </section>
            @if($state !== 'fire')
                <section class="lobby__panel lobby__panel--plain">
                    <p><b>{{ $inside }}</b> {{ $inside === 1 ? 'person is' : 'people are' }} signed in to a lab now.</p>
                    <p>If there is a fire: leave by the nearest emergency exit, do not use the lift and go to <b>{{ $point?->currentName() ?? 'the fire assembly point' }}</b>. Emergency: <b>999</b>.</p>
                </section>
            @endif
        </aside>
    </div>
</div>
