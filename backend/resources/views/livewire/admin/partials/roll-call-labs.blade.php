{{-- One card per lab: how many people are in it and who they are. Needs $building, $labs and $running. --}}
@php($cards = $labs[$building->id] ?? collect())
@php($cards = $running ? $cards->sortByDesc('in')->values() : $cards)
@php($count = fn (string $state) => $cards->sum(fn ($lab) => $lab['people']->where('state', $state)->count()))
@php($scanned = $cards->sum(fn ($lab) => $lab['people']->count()))
@php($states = ['inside' => 'Not out yet', 'help' => 'Needs help', 'safe' => 'Safe', 'left' => 'Signed out'])
<section class="lab-heads" @if($loop->first) data-help="roll-call-inside" @endif>
    <h3>{{ $running ? 'Who was in each lab' : 'Who is in each lab now' }}<span>{{ $running ? $scanned.' '.Str::plural('person', $scanned).': '.$count('inside').' not out yet, '.$count('help').' '.($count('help') === 1 ? 'needs' : 'need').' help, '.$count('safe').' safe' : $scanned.' '.Str::plural('person', $scanned) }}</span></h3>
    <div class="lab-heads__grid">
        @foreach($cards as $lab)
            <article class="{{ $lab['in'] ? ($running ? 'is-risk' : 'is-in') : ($lab['people']->isEmpty() ? 'is-empty' : 'is-out') }}" wire:key="lab-{{ $building->id }}-{{ $lab['room']->id }}">
                <header><div>@if($lab['room']->room_code)<small>{{ $lab['room']->room_code }}</small>@endif<b>{{ $lab['room']->name }}</b></div><strong aria-label="{{ $lab['in'] }} {{ Str::plural('person', $lab['in']) }} in {{ $lab['room']->name }}">{{ $lab['in'] }}</strong></header>
                @if($lab['people']->isEmpty())
                    <p>Nobody has scanned in.</p>
                @else
                    <ul>@foreach($lab['people'] as $person)
                        <li wire:key="lab-person-{{ $person['id'] }}"><div><b>{{ $person['name'] }}</b><span>@if($person['lecturer'])Lecturer &middot; @endif{{ $person['class'] ? $person['class'].' · ' : '' }}in since {{ $person['since']->local()->format('H:i') }}</span></div>@if($running)<em class="is-{{ $person['state'] }}">{{ $states[$person['state']] }}</em>@endif</li>
                    @endforeach</ul>
                @endif
            </article>
        @endforeach
    </div>
    @if(! $running && $scanned === 0)<p class="roll-call__hint">People appear here when they scan the QR code at a lab door.</p>@endif
</section>
