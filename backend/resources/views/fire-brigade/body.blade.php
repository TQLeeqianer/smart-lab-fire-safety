@php($now = now()->local())
@php($fireRooms = $rooms->where('state', 'fire'))
@php($fireNames = $fireRooms->map(fn ($item) => $item['room']->name)->join(', ', ' and '))
@php($hazardRoomIds = $noWater->map(fn ($item) => $item['room']->id))
@php($peopleInside = $rooms->filter(fn ($item) => $item['people'] !== []))
<div class="fb" data-state="{{ $state }}">
    <header class="fb__top">
        <div>
            <p class="fb__brand">FIRE BRIGADE INFORMATION &middot; MAKLUMAT UNTUK BOMBA &middot; 消防队资料</p>
            <h1>{{ $building->name }}</h1>
            @if($building->address_or_block)<p>{{ $building->address_or_block }}</p>@endif
        </div>
        <p class="fb__time">Updated {{ $now->format('H:i:s') }}<br>{{ $now->format('j M Y') }}</p>
    </header>

    @if($state === 'fire')
        <section class="fb__box fb__alarm" role="alert">
            @if($practice)<p class="fb__practice">PRACTICE DRILL &middot; LATIHAN &middot; 演练</p>@endif
            <h2>{{ $fires->first()->alert_type }} in {{ $fireNames }}</h2>
            <p>Since {{ $fires->min('triggered_at')->local()->format($fires->min('triggered_at')->local()->isToday() ? 'H:i' : 'j M, H:i') }}. @foreach($fireRooms as $item){{ $item['room']->name }}: {{ $item['advice']['headline'] }}. @endforeach</p>
        </section>
        <div class="fb__grid">
            @if($rollCall && ($rollCall['calls'] ?? []) !== [])
            <section class="fb__box fb__sos" role="alert">
                <h2>Needs rescue &middot; Perlu diselamatkan &middot; 需要救援</h2>
                <ul>@foreach($rollCall['calls'] as $help)<li><span><b>{{ $help['name'] }}</b><br><small>{{ $help['room'] ?? 'Room not known' }}@if($help['floor']), floor {{ $help['floor'] }}@endif @foreach(['trapped' => 'TRAPPED', 'injured' => 'HURT', 'breathing' => 'HARD TO BREATHE'] as $key => $word)@if($help['answers'][$key] ?? false)<span class="fb__tag">{{ $word }}</span> @endif @endforeach</small></span>@if($help['gps'])<a href="https://maps.google.com/?q={{ $help['gps'] }}" target="_blank" rel="noopener">Map</a>@endif @if($help['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $help['phone']) }}">{{ $help['phone'] }}</a>@endif</li>@endforeach</ul>
            </section>
            @endif
            <section class="fb__box fb__people">
                <h2>Still signed in to a lab</h2>
                @if($peopleInside->isEmpty())
                    <p>Nobody is signed in to a lab in this building.</p>
                @else
                    <ul>@foreach($peopleInside as $item)@foreach($item['people'] as $name)<li><b>{{ $name }}</b><small>{{ $item['room']->name }}@if($item['state'] === 'fire') <span class="fb__tag">FIRE</span>@endif</small></li>@endforeach @endforeach</ul>
                @endif
            </section>
            <section class="fb__box">
                <h2>Roll call at {{ $point?->name ?? 'the assembly point' }}</h2>
                @if($rollCall)
                    <dl class="fb__counts"><div><dt>Safe</dt><dd>{{ $rollCall['safe'] }}</dd></div><div><dt>Need help</dt><dd>{{ $rollCall['help'] }}</dd></div><div><dt>On duty, not answered</dt><dd>{{ $rollCall['missing'] }}</dd></div></dl>
                @else
                    <p>No roll call is running. Ask the person in charge at the assembly point.</p>
                @endif
                <div class="fb__contacts">
                    <h2>Call</h2>
                    @if($contacts->isEmpty())<p class="fb__muted">Nobody is on duty in the roster right now.</p>@else
                        <ul>@foreach($contacts as $person)<li><span><b>{{ $person['name'] }}</b><br><small>{{ $person['role'] }}</small></span>@if($person['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $person['phone']) }}">{{ $person['phone'] }}</a>@else<small>No phone number saved</small>@endif</li>@endforeach</ul>
                    @endif
                </div>
            </section>
        </div>
    @else
        <section class="fb__box fb__calm" role="status">
            <div><b>No fire alarm in this building now.</b><p class="fb__muted">During a fire alarm this page also shows where the fire is, who is still signed in to a lab and who to call. Names and phone numbers are only shown then.</p></div>
        </section>
    @endif

    <section class="fb__box">
        <h2>Do not use water in these rooms</h2>
        @if($noWater->isEmpty())
            <p>No room has gas cylinders, flammable chemicals, burning-metal risks or powered equipment recorded.</p>
        @else
            <ul class="fb__list fb__nowater">
                @foreach($noWater as $item)
                    <li><b>{{ $item['room']->name }}@if($item['room']->room_code) ({{ $item['room']->room_code }})@endif @if($item['state'] === 'fire')<span class="fb__tag">FIRE</span>@endif</b><span>{{ $item['advice']['headline'] }}.</span> Use {{ $item['advice']['extinguisher'] }}. Contains: {{ collect($item['advice']['hazards'])->pluck('label')->map(fn ($label) => strtolower($label))->join(', ', ' and ') }}.</li>
                @endforeach
            </ul>
        @endif
    </section>

    @if($plan)
        <section class="fb__box">
            <h2>Floor plan</h2>
            <figure class="fb__plan">
                <div class="fb__plan-frame" style="--plan-aspect: {{ $plan['aspect'] }}">
                    @if($plan['image'])<img src="{{ Storage::url($plan['image']) }}" alt="">@endif
                    <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="Floor plan of {{ $building->name }}">
                        @foreach($plan['zones'] as $zone)
                            <polygon class="fb__zone {{ $zone['fire'] ? 'is-fire' : ($zone['room'] && $hazardRoomIds->contains($zone['room']->id) ? 'is-hazard' : '') }}" points="{{ $zone['points'] }}" />
                        @endforeach
                    </svg>
                    @foreach($plan['zones'] as $zone)
                        @php($info = $zone['room'] ? $rooms->first(fn ($item) => $item['room']->id === $zone['room']->id) : null)
                        <span class="fb__label {{ $zone['fire'] ? 'is-fire' : '' }}" style="left:{{ $zone['centre'][0] * 100 }}%;top:{{ $zone['centre'][1] * 100 }}%">{{ $zone['fire'] ? 'FIRE: ' : '' }}{{ $zone['room']?->name ?? $zone['name'] }}@if($info && $hazardRoomIds->contains($info['room']->id))<small>No water &middot; {{ $info['advice']['hazards'][0]['label'] }}</small>@endif</span>
                    @endforeach
                    @foreach($exits as $exit)
                        <span class="fb__exit {{ $exit['blocked'] ? 'is-blocked' : '' }} {{ $exit['x'] < 25 ? 'is-left' : ($exit['x'] > 75 ? 'is-right' : '') }}" style="left:{{ $exit['x'] }}%;top:{{ $exit['y'] }}%">{{ $exit['blocked'] ? '✕' : '➜' }} {{ $exit['label'] }}</span>
                    @endforeach
                </div>
                <figcaption>{{ $plan['floor'] ? $plan['floor'].' floor' : 'Floor plan' }}. Orange: no water. Red: on fire. Green: emergency exit. @if($exits->where('blocked', true)->isNotEmpty())Red cross: exit inside a room on fire. @endif Assembly point: {{ $point?->name ?? 'not set' }}.</figcaption>
            </figure>
        </section>
    @elseif($point)
        <section class="fb__box"><h2>Assembly point</h2><p>{{ $point->name }}</p></section>
    @endif

    <section>
        <h2 class="fb__section-title">Room by room</h2>
        <div class="fb__rooms">
            @foreach($rooms as $item)
                @php($tone = $item['state'] === 'fire' ? 'is-fire' : ($hazardRoomIds->contains($item['room']->id) ? 'is-hazard' : ''))
                <article class="fb__room {{ $tone }}">
                    <h3>{{ $item['room']->name }} <small>@if($item['room']->room_code){{ $item['room']->room_code }}@endif @if($item['room']->floor) &middot; {{ $item['room']->floor }} floor @endif</small>@if($item['state'] === 'fire')<span class="fb__tag">FIRE</span>@endif</h3>
                    <p class="fb__head">{{ $item['recorded'] ? $item['advice']['headline'] : 'Nothing recorded in this room' }}</p>
                    <p>Use: {{ $item['advice']['extinguisher'] }}</p>
                    @foreach($item['advice']['hazards'] as $hazard)
                        @if($hazard['key'] !== 'ordinary')<p><b>{{ $hazard['label'] }}:</b> {{ implode(', ', $hazard['items']) }}. {{ $hazard['advice'] }}</p>@endif
                    @endforeach
                    <p class="fb__muted">Extinguishers here: {{ $item['advice']['equipment'] ? collect($item['advice']['equipment'])->pluck('name')->join(', ') : 'none recorded' }}</p>
                    @if($item['people'])<p><b>Signed in now:</b> {{ implode(', ', $item['people']) }}</p>@endif
                </article>
            @endforeach
        </div>
    </section>
    <p class="fb__muted">Emergency 999. Information from SafeLab Sentinel; what is in each room comes from the equipment list kept by the lab staff.</p>
</div>
