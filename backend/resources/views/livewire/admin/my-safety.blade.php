@php($t = $alarm['labels'])
<div class="apple-collection-page my-safety" wire:poll.5s x-data="mySafetyLocation($wire, {{ ($alarm['active'] ?? false) ? 'true' : 'false' }})">
    {{-- Each student reads the alarm in their own language. The choice is remembered for the app too. --}}
    <nav class="my-safety__langs" aria-label="{{ $t['language'] }}">
        @foreach($alarm['languages'] as $code => $name)
            <button type="button" wire:click="setLanguage('{{ $code }}')" aria-pressed="{{ $alarm['language'] === $code ? 'true' : 'false' }}" lang="{{ $code }}">{{ $name }}</button>
        @endforeach
    </nav>
    @if(! $alarm['active'])
        <section class="my-safety__calm" lang="{{ $alarm['language'] }}">
            <i data-lucide="shield-check" aria-hidden="true"></i>
            <h1>{{ $t['no_alarm'] }}</h1>
            <p>{{ $t['no_alarm_hint'] }}</p>
            @if($message)<p class="my-safety__note" role="status">{{ $message }}</p>@endif
        </section>
        <livewire:admin.door-check-in key="door-check-in" />
        {{-- The student's week: where they should be, so they know which room the alarm means for them. --}}
        <section class="my-safety__week" lang="{{ $alarm['language'] }}" aria-labelledby="my-week-title">
            <h2 id="my-week-title">{{ $t['my_week'] }}</h2>
            @forelse($week as $class)
                <article @class(['my-safety__class', 'is-today' => $class['today'], 'is-now' => $class['now'], 'is-moved' => $class['moved_to']])>
                    <span class="my-safety__class-day">{{ $t['day_'.$class['day']] }}<small>{{ $class['date'] }}</small></span>
                    <div>
                        <strong>{{ $class['name'] }}</strong>
                        <small>{{ $class['time'] }} &middot; {{ $class['room'] }}@if($class['building']), {{ $class['building'] }}@endif</small>
                        @if($class['moved_to'])<em class="my-safety__class-moved">{{ str_replace(':date', $class['moved_to'], $t['moved_to']) }}</em>
                        @elseif($class['moved_from'])<em class="my-safety__class-moved">{{ str_replace(':date', $class['moved_from'], $t['moved_from']) }}</em>@endif
                    </div>
                    @if($class['now'])<b class="my-safety__class-now">{{ $t['class_now'] }}</b>@endif
                </article>
            @empty
                <p class="my-safety__class-empty">{{ $t['no_classes'] }}</p>
            @endforelse
        </section>
    @else
        @php($s = $alarm['situation'])
        @php($notice = $s['muster_notice'] ?? null)
        @if($notice)
            {{-- A changed assembly point covers the page until it is read, so it is not lost under the big buttons. --}}
            <div x-data="{ key: 'safelab-muster-{{ $notice['key'] }}', open: false }" x-init="open = ! localStorage.getItem(key)" wire:key="notice-{{ $notice['key'] }}">
            <template x-teleport="body">
            <div class="my-safety__notice" role="alertdialog" aria-modal="true" aria-labelledby="muster-notice-title" lang="{{ $alarm['language'] }}"
                 x-show="open" x-cloak>
                <div class="my-safety__notice-card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 13v8"/><path d="M12 3v3"/><path d="M18 6a2 2 0 0 1 1.4.6l2.1 2.1a1 1 0 0 1 0 1.4l-2.1 2.1A2 2 0 0 1 18 13H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1z"/></svg>
                    <h2 id="muster-notice-title">{{ $notice['title'] }}</h2>
                    <p>{{ $notice['body'] }}</p>
                    @if($notice['map'])<a href="{{ $notice['map'] }}" target="_blank" rel="noopener">{{ $t['show_way'] }}</a>@endif
                    <button type="button" x-on:click="localStorage.setItem(key, '1'); open = false">{{ $notice['button'] }}</button>
                </div>
            </div>
            </template>
            </div>
        @endif
        <section class="my-safety__alarm is-{{ $alarm['my_status'] }}" role="alert" lang="{{ $alarm['language'] }}">
            @if($alarm['practice'])<p class="my-safety__practice">{{ $t['practice'] }}</p>@endif
            <h1>@if(in_array($alarm['my_status'], ['waiting', 'recheck'], true)){{ $t['are_you_safe'] }}@elseif($alarm['my_status'] === 'help'){{ $t['help_coming'] }}@else{{ $t['you_are_safe'] }}@endif</h1>
            <p class="my-safety__where">@if($s['room']){{ str_replace([':type', ':room'], [$s['type_label'], $s['room']], $t['where']) }}@else{{ $s['type_label'] }}@endif @if($s['building']) &middot; {{ $s['building'] }}@endif</p>
            @if($s['muster_changed'] ?? null)
                <p class="my-safety__moved" role="alert"><i data-lucide="signpost"></i><span>{{ $s['muster_changed'] }}</span></p>
            @elseif($s['muster_point'])
                <p>{!! str_replace(':place', '<b>'.e($s['muster_point']).'</b>', e($t['go_to'])) !!}</p>
            @endif

            @if($alarm['recheck'] ?? null)<p class="my-safety__recheck" role="alert">{{ $alarm['recheck'] }}</p>@endif
            {{-- A property, not the error bag: the page polls every 5 seconds and the next poll would clear the error. --}}
            @if($refusal && in_array($alarm['my_status'], ['waiting', 'recheck'], true))<p class="my-safety__recheck" role="alert">{{ $refusal }}</p>@endif
            @if(in_array($alarm['my_status'], ['waiting', 'recheck'], true))
                @if(! $confirmingHelp)
                    <div class="my-safety__buttons">
                        <button type="button" class="my-safety__safe" x-on:click="safe(false)" x-bind:disabled="busy"><i data-lucide="check"></i><span x-text="busy ? @js($t['checking']) : @js($t['i_am_safe'])">{{ $t['i_am_safe'] }}</span></button>
                        <button type="button" class="my-safety__help" wire:click="askHelp"><i data-lucide="siren"></i>{{ $t['i_need_help'] }}</button>
                    </div>
                    @if($s['muster_changed'] ?? null)<p class="my-safety__go">{!! str_replace(':place', '<b>'.e($s['muster_point']).'</b>', e($t['go_to'])) !!}</p>@endif
                    @if($alarm['demo_assembly'] ?? false)<button type="button" class="my-safety__back my-safety__demo" x-on:click="safe(true)">{{ $t['demo_assembly'] }}</button>@endif
                    <p class="my-safety__privacy">{{ $t['privacy'] }}</p>
                @else
                    <div class="my-safety__confirm">
                        <p>{{ $t['where_are_you'] }}</p>
                        <select wire:model="helpRoomId" aria-label="{{ $t['where_are_you'] }}"><option value="">{{ $t['room_signed_in'] }}</option>@foreach($rooms as $room)<option value="{{ $room['id'] }}">{{ $room['name'] }}</option>@endforeach</select>
                        <div class="my-safety__buttons">
                            <button type="button" class="my-safety__help" wire:click="help"><i data-lucide="siren"></i>{{ $t['send_help'] }}</button>
                            <button type="button" class="my-safety__back" wire:click="$set('confirmingHelp', false)">{{ $t['back'] }}</button>
                        </div>
                    </div>
                @endif
            @elseif($alarm['my_status'] === 'help')
                <p>{{ $alarm['my_help']['room'] ? str_replace(':room', $alarm['my_help']['room'], $t['told_where']) : $t['told'] }}</p>
                <div class="my-safety__questions">
                    @foreach($alarm['questions'] as $key => $question)
                        @php($answer = $alarm['my_help']['answers'][$key] ?? null)
                        <div wire:key="q-{{ $key }}"><span>{{ $question }}</span>
                            <button type="button" wire:click="answer('{{ $key }}', true)" aria-pressed="{{ $answer === true ? 'true' : 'false' }}">{{ $t['yes'] }}</button>
                            <button type="button" wire:click="answer('{{ $key }}', false)" aria-pressed="{{ $answer === false ? 'true' : 'false' }}">{{ $t['no'] }}</button>
                        </div>
                    @endforeach
                </div>
                <h2 class="my-safety__tips-title">{{ $t['what_now'] }}</h2>
                <ol class="my-safety__steps">
                    @foreach($alarm['steps'] as $step)
                        <li wire:key="step-{{ $step['icon'] }}"><img src="{{ $step['image'] }}" alt="" width="72" height="72"><span>{{ $step['text'] }}</span></li>
                    @endforeach
                </ol>
                <button type="button" class="my-safety__back" wire:click="cancelHelp" wire:confirm="{{ $t['mistake_confirm'] }}">{{ $t['mistake'] }}</button>
            @endif
            @if($alarm['stay_out'])<p class="my-safety__stay">{{ $alarm['stay_out'] }}</p>@endif
            @if($message)<p class="my-safety__note" role="status">{{ $message }}</p>@endif
        </section>
    @endif
</div>
