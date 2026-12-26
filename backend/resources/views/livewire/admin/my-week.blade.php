<div class="my-week" lang="{{ $language }}" wire:poll.60s>
    <section class="my-safety__week" aria-labelledby="my-week-title" x-data="{ day: null }">
        <h2 id="my-week-title">{{ $teaches ? $t['teaching_week'] : $t['my_week'] }}</h2>
        @if($classes->isEmpty())
            <p class="my-safety__class-empty">{{ $teaches ? $t['no_teaching'] : $t['no_classes'] }}</p>
        @else
            @if($next)
                <article @class(['my-week__next', 'is-now' => $next['now']])>
                    <small>{{ $next['now'] ? str_replace(':time', $next['end'], $t['now_until']) : $t['next_class'] }}</small>
                    <strong>{{ $next['name'] }}</strong>
                    <span>@unless($next['now']){{ $next['today'] ? $t['today'] : $t['day_'.$next['day']].' '.$next['date'] }} &middot; {{ $next['time'] }} &middot; @endunless{{ $next['room']?->name }}</span>
                </article>
            @endif
            {{-- Seven days at a glance. Tapping one shows only that day; tapping it again shows the whole week. --}}
            <div class="my-week__days">
                @foreach($days as $day)
                    <button type="button" @class(['is-today' => $day['today']]) x-on:click="day = day === '{{ $day['key'] }}' ? null : '{{ $day['key'] }}'" x-bind:aria-pressed="(day === '{{ $day['key'] }}').toString()" aria-pressed="false"
                        aria-label="{{ $t['day_'.$day['day']] }} {{ $day['number'] }}: {{ $day['count'] }}">
                        <small>{{ $t['day_'.$day['day']] }}</small><b>{{ $day['number'] }}</b><i @class(['has-class' => $day['count'] > 0])></i>
                    </button>
                @endforeach
            </div>
            @foreach($classes as $class)
                <article wire:key="week-{{ $class['key'] }}" x-show="! day || day === '{{ $class['date_key'] }}'" @class(['my-safety__class', 'is-today' => $class['today'], 'is-now' => $class['now'], 'is-moved' => $class['moved_to'] || $class['away']])>
                    <span class="my-safety__class-day">{{ $t['day_'.$class['day']] }}<small>{{ $class['date'] }}</small></span>
                    <div>
                        <strong>{{ $class['name'] }}</strong>
                        <small>{{ $class['time'] }} &middot; {{ $class['room']?->name }}@if($class['building']), {{ $class['building'] }}@endif</small>
                        @if($teaches)<small>{{ str_replace(':count', $class['students'], $t['students']) }}</small>@endif
                        @if($class['moved_to'])<em class="my-safety__class-moved">{{ str_replace(':date', $class['moved_to'], $t['moved_to']) }}</em>
                        @elseif($class['moved_from'])<em class="my-safety__class-moved">{{ str_replace(':date', $class['moved_from'], $t['moved_from']) }}</em>@endif
                        @if($class['away'])<em class="my-safety__class-moved">{{ $t['away'] }}</em>
                        @elseif($class['covering'])<em class="my-safety__class-moved">{{ $t['covering'] }}</em>@endif
                    </div>
                    @if($class['now'])<b class="my-safety__class-now">{{ $t['class_now'] }}</b>@endif
                </article>
            @endforeach
            @foreach($days->where('count', 0) as $day)
                @if($classes->where('date_key', $day['key'])->isEmpty())
                    <p class="my-safety__class-empty" wire:key="free-{{ $day['key'] }}" x-show="day === '{{ $day['key'] }}'" x-cloak>{{ $t['free_day'] }}</p>
                @endif
            @endforeach
        @endif
        @if($teaches)<a wire:navigate class="my-week__manage" href="{{ route('admin.my-classes') }}">{{ $t['manage'] }}</a>@endif
    </section>

    @if($facts)
        <section class="my-week__card" aria-labelledby="my-room-title">
            <h2 id="my-room-title">{{ str_replace(':room', $next['room']->name, $t['room_facts']) }}</h2>
            <ul>
                @if($facts['exit'])<li><i data-lucide="door-open" aria-hidden="true"></i><span>{{ $t['nearest_exit'] }}<b>{{ $facts['exit'] }}</b></span></li>@endif
                @if($facts['point'])<li><i data-lucide="signpost" aria-hidden="true"></i><span>{{ $t['meet_at'] }}<b>{{ $facts['point'] }}</b></span></li>@endif
                @if($facts['no_water'])<li class="is-warning"><i data-lucide="triangle-alert" aria-hidden="true"></i><span>{{ $t['extinguish'] }}<b>{{ $t['no_water'] }}</b></span></li>@endif
            </ul>
        </section>
    @endif

    <section class="my-week__card" aria-labelledby="my-quiz-title" x-data="{ picked: null }">
        <h2 id="my-quiz-title">{{ $t['quiz_title'] }}</h2>
        <p>{{ $quiz['question'] }}</p>
        <div class="my-week__answers">
            @foreach($quiz['answers'] as $index => $answer)
                <button type="button" x-on:click="picked = {{ $index }}" x-bind:class="{ 'is-right': picked !== null && {{ $index === $quiz['right'] ? 'true' : 'false' }}, 'is-wrong': picked === {{ $index }} && {{ $index === $quiz['right'] ? 'false' : 'true' }} }">{{ $answer }}</button>
            @endforeach
        </div>
        <p class="my-week__why" role="status" x-show="picked !== null" x-cloak><b x-text="picked === {{ $quiz['right'] }} ? @js($t['right']) : @js($t['wrong'])"></b> {{ $quiz['why'] }}</p>
    </section>
</div>
