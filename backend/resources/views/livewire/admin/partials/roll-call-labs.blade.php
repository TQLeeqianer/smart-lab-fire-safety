{{-- One wide row per lab with people in it; their names fill a dense grid, so a class of 30 still fits on one screen.
     During a roll call only the people to look for are listed, the safe ones fold away. Needs $building, $labs and $running. --}}
@php($all = $labs[$building->id] ?? collect())
@php($rows = $all->filter(fn ($lab) => $lab['people']->isNotEmpty())->sortByDesc('in')->values())
@php($empty = $all->filter(fn ($lab) => $lab['people']->isEmpty()))
@php($label = fn ($room) => trim($room->room_code.' '.$room->name))
<section class="lab-heads" @if($loop->first) data-help="roll-call-inside" @endif>
    <h3>{{ $running ? 'Who was in each lab' : 'Who is in each lab now' }}</h3>
    @foreach($rows as $lab)
        @php($people = $lab['people']->sortBy(fn ($person) => [$person['lecturer'] ? 0 : 1, mb_strtolower($person['name'])])->values())
        @php($help = $people->where('state', 'help'))
        @php($inside = $people->where('state', 'inside'))
        @php($out = $people->whereIn('state', ['safe', 'left']))
        @php($total = $people->count())
        <article class="{{ $running ? ($lab['in'] ? 'is-risk' : 'is-clear') : '' }}" wire:key="lab-{{ $building->id }}-{{ $lab['room']->id }}">
            <header>
                <strong>{{ $running ? $lab['in'] : $total }}</strong>
                <div>
                    <b>@if($lab['room']->room_code)<em>{{ $lab['room']->room_code }}</em>@endif{{ $lab['room']->name }}</b>
                    <span>@if($running){{ $lab['in'] ? 'still to find, out of '.$total : 'still to find. Everyone is out ('.$total.')' }}@else{{ Str::plural('person', $total) }} inside{{ ($classes = $people->pluck('class')->filter()->unique())->isNotEmpty() ? ' · '.$classes->join(', ') : '' }}@endif</span>
                </div>
            </header>
            @if($running)
                <div class="lab-heads__bar" aria-hidden="true">@foreach(['help' => $help->count(), 'inside' => $inside->count(), 'out' => $out->count()] as $part => $number)@if($number)<i class="is-{{ $part }}" style="flex-grow: {{ $number }}"></i>@endif @endforeach</div>
                @if($help->isNotEmpty())<h4 class="is-help">Needs help: {{ $help->count() }}</h4><ul>@foreach($help as $person)<li class="is-help" wire:key="lab-person-{{ $person['id'] }}">{{ $person['name'] }}</li>@endforeach</ul>@endif
                @if($inside->isNotEmpty())<h4 class="is-inside">Not out yet: {{ $inside->count() }}</h4><ul>@foreach($inside as $person)<li wire:key="lab-person-{{ $person['id'] }}">{{ $person['name'] }}@if($person['lecturer'])<small>Lecturer</small>@endif</li>@endforeach</ul>@endif
                @if($out->isNotEmpty())
                    <div x-data="{ open: false }" wire:key="lab-out-{{ $lab['room']->id }}">
                        <button type="button" class="lab-heads__toggle" x-on:click="open = ! open" x-bind:aria-expanded="open"><span>Out and safe: {{ $out->count() }}</span><span x-text="open ? 'Hide names' : 'Show names'">Show names</span></button>
                        <ul x-show="open" x-cloak>@foreach($out as $person)<li class="is-out" wire:key="lab-person-{{ $person['id'] }}">{{ $person['name'] }}@if($person['state'] === 'left')<small>Signed out</small>@elseif($person['lecturer'])<small>Lecturer</small>@endif</li>@endforeach</ul>
                    </div>
                @endif
            @else
                <ul>@foreach($people as $person)<li wire:key="lab-person-{{ $person['id'] }}" title="In since {{ $person['since']->local()->format('H:i') }}">{{ $person['name'] }}@if($person['lecturer'])<small>Lecturer</small>@endif</li>@endforeach</ul>
            @endif
        </article>
    @endforeach
    @if($rows->isEmpty())
        <p class="lab-heads__empty"><b>All labs are empty.</b> Names appear here when people scan the QR code at a lab door.</p>
    @elseif($empty->isNotEmpty())
        <p class="lab-heads__empty"><b>Empty:</b> {{ $empty->map(fn ($lab) => $label($lab['room']))->join(', ') }}</p>
    @endif
</section>
