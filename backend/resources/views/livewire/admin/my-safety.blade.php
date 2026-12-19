<div class="apple-collection-page my-safety" wire:poll.5s x-data="mySafetyLocation($wire, {{ ($alarm['active'] ?? false) ? 'true' : 'false' }})">
    @if(! $alarm['active'])
        <section class="my-safety__calm">
            <i data-lucide="shield-check" aria-hidden="true"></i>
            <h1>No fire alarm now</h1>
            <p>If the alarm goes off, this page turns red. Answer it here or in the SafeLab app.</p>
            @if($message)<p class="my-safety__note" role="status">{{ $message }}</p>@endif
        </section>
    @else
        @php($s = $alarm['situation'])
        <section class="my-safety__alarm is-{{ $alarm['my_status'] }}" role="alert">
            @if($alarm['practice'])<p class="my-safety__practice">Practice drill</p>@endif
            <h1>@if(in_array($alarm['my_status'], ['waiting', 'recheck'], true))Fire alarm. Are you safe?@elseif($alarm['my_status'] === 'help')Help is coming @else You are safe @endif</h1>
            <p class="my-safety__where">{{ $s['type'] }}@if($s['room']) in {{ $s['room'] }}@endif @if($s['building']) &middot; {{ $s['building'] }}@endif</p>
            @if($s['muster_point'])<p>Go to <b>{{ $s['muster_point'] }}</b>.</p>@endif
            @if($s['muster_changed'] ?? null)<p class="my-safety__moved" role="alert"><i data-lucide="signpost"></i>{{ $s['muster_changed'] }}</p>@endif

            @if($alarm['recheck'] ?? null)<p class="my-safety__recheck" role="alert">{{ $alarm['recheck'] }}</p>@endif
            {{-- A property, not the error bag: the page polls every 5 seconds and the next poll would clear the error. --}}
            @if($refusal && in_array($alarm['my_status'], ['waiting', 'recheck'], true))<p class="my-safety__recheck" role="alert">{{ $refusal }}</p>@endif
            @if(in_array($alarm['my_status'], ['waiting', 'recheck'], true))
                @if(! $confirmingHelp)
                    <div class="my-safety__buttons">
                        <button type="button" class="my-safety__safe" x-on:click="safe(false)" x-bind:disabled="busy"><i data-lucide="check"></i><span x-text="busy ? 'Checking where you are…' : 'I am safe'">I am safe</span></button>
                        <button type="button" class="my-safety__help" wire:click="askHelp"><i data-lucide="siren"></i>I need help</button>
                    </div>
                    @if($alarm['demo_assembly'] ?? false)<button type="button" class="my-safety__back my-safety__demo" x-on:click="safe(true)">I am at the assembly point (demo)</button>@endif
                    <p class="my-safety__privacy">Your location is only read during a fire alarm, to check you are out. Only the safety team sees it.</p>
                @else
                    <div class="my-safety__confirm">
                        <p>Where are you?</p>
                        <select wire:model="helpRoomId" aria-label="Where you are"><option value="">The room I signed in to</option>@foreach($rooms as $room)<option value="{{ $room['id'] }}">{{ $room['name'] }}</option>@endforeach</select>
                        <div class="my-safety__buttons">
                            <button type="button" class="my-safety__help" wire:click="help"><i data-lucide="siren"></i>Send for help</button>
                            <button type="button" class="my-safety__back" wire:click="$set('confirmingHelp', false)">Back</button>
                        </div>
                    </div>
                @endif
            @elseif($alarm['my_status'] === 'help')
                <p>Everyone has been told{{ $alarm['my_help']['room'] ? ' you are in '.$alarm['my_help']['room'] : '' }}.</p>
                <div class="my-safety__questions">
                    @foreach($alarm['questions'] as $key => $question)
                        @php($answer = $alarm['my_help']['answers'][$key] ?? null)
                        <div wire:key="q-{{ $key }}"><span>{{ $question }}</span>
                            <button type="button" wire:click="answer('{{ $key }}', true)" aria-pressed="{{ $answer === true ? 'true' : 'false' }}">Yes</button>
                            <button type="button" wire:click="answer('{{ $key }}', false)" aria-pressed="{{ $answer === false ? 'true' : 'false' }}">No</button>
                        </div>
                    @endforeach
                </div>
                <h2 class="my-safety__tips-title">What to do now</h2>
                <ol class="my-safety__tips">@foreach($alarm['tips'] as $tip)<li>{{ $tip }}</li>@endforeach</ol>
                <button type="button" class="my-safety__back" wire:click="cancelHelp" wire:confirm="Take back your call for help?">I pressed it by mistake</button>
            @endif
            @if($alarm['stay_out'])<p class="my-safety__stay">{{ $alarm['stay_out'] }}</p>@endif
            @if($message)<p class="my-safety__note" role="status">{{ $message }}</p>@endif
        </section>
    @endif
</div>
