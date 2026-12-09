<div class="apple-collection-page my-safety" wire:poll.5s>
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
            <h1>@if($alarm['my_status'] === 'waiting')Fire alarm. Are you safe?@elseif($alarm['my_status'] === 'help')Help is coming @else You are safe @endif</h1>
            <p class="my-safety__where">{{ $s['type'] }}@if($s['room']) in {{ $s['room'] }}@endif @if($s['building']) &middot; {{ $s['building'] }}@endif</p>
            @if($s['muster_point'])<p>Go to <b>{{ $s['muster_point'] }}</b>.</p>@endif

            @if($alarm['my_status'] === 'waiting')
                @if(! $confirmingHelp)
                    <div class="my-safety__buttons">
                        <button type="button" class="my-safety__safe" wire:click="safe"><i data-lucide="check"></i>I am safe</button>
                        <button type="button" class="my-safety__help" wire:click="askHelp"><i data-lucide="siren"></i>I need help</button>
                    </div>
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
                <ul class="my-safety__tips">@foreach($alarm['tips'] as $tip)<li>{{ $tip }}</li>@endforeach</ul>
                <button type="button" class="my-safety__back" wire:click="cancelHelp" wire:confirm="Take back your call for help?">I pressed it by mistake</button>
            @endif
            @if($alarm['stay_out'])<p class="my-safety__stay">{{ $alarm['stay_out'] }}</p>@endif
            @if($message)<p class="my-safety__note" role="status">{{ $message }}</p>@endif
        </section>
    @endif
</div>
