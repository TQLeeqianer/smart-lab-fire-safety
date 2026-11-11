<div class="apple-collection-page system-check-page">
    @php($labels = ['ok' => 'Ready', 'warn' => 'Check', 'fail' => 'Fix this', 'optional' => 'Optional', 'ignored' => 'Ignored for now'])
    @php($icons = ['ok' => 'circle-check', 'warn' => 'triangle-alert', 'fail' => 'circle-x', 'optional' => 'circle-dashed', 'ignored' => 'eye-off'])
    <header class="apple-page-header">
        <div><h1>System check</h1><p>Whether everything the system needs to protect the labs is in place, and how to fix what is not. Go through it before a presentation and before real use.</p></div>
        <div class="apple-header-actions"><button type="button" class="apple-filter-button" wire:click="$refresh"><i data-lucide="refresh-cw"></i>Check again</button></div>
    </header>

    <section class="apple-data-card system-check__summary {{ $counts['fail'] ? 'is-fail' : ($counts['warn'] ? 'is-warn' : 'is-ok') }}" data-help="system-check-summary">
        <div class="system-check__ring" role="img" aria-label="{{ $counts['ok'] }} of {{ $counts['total'] }} ready"><b>{{ $counts['ok'] }}</b><span>of {{ $counts['total'] }}</span></div>
        <div>
            <h2>@if($counts['fail']){{ $counts['fail'] }} {{ str('thing')->plural($counts['fail']) }} will not work until fixed @elseif($counts['warn']){{ $counts['warn'] }} {{ str('thing')->plural($counts['warn']) }} to check @elseif($counts['ignored']) Everything else is ready @else Everything is ready @endif</h2>
            <p>{{ $counts['ok'] }} ready &middot; {{ $counts['warn'] }} to check &middot; {{ $counts['fail'] }} to fix @if($counts['ignored'])&middot; {{ $counts['ignored'] }} ignored for now @endif. Optional items are not counted.</p>
        </div>
    </section>

    @foreach($checks->groupBy('group') as $group => $items)
        <section class="apple-data-card system-check__group">
            <header class="apple-inventory-heading"><div><h2>{{ $group }}</h2></div></header>
            <ul>
                @foreach($items->sortBy(fn ($check) => array_search($check['status'], ['fail', 'warn', 'ignored', 'ok', 'optional'], true)) as $check)
                    {{-- An ignored item borrows the grey look of an optional one. --}}
                    <li class="system-check__item is-{{ $check['status'] === 'ignored' ? 'optional' : $check['status'] }}" wire:key="check-{{ $check['key'] }}-{{ $check['status'] }}">
                        <i data-lucide="{{ $icons[$check['status']] }}" aria-hidden="true"></i>
                        <div>
                            <h3>{{ $check['title'] }} <span class="system-check__badge">{{ $labels[$check['status']] }}</span></h3>
                            <p>{{ $check['detail'] }}</p>
                            @if($check['fix'])<p class="system-check__fix"><b>{{ $check['status'] === 'optional' ? 'To turn it on:' : 'How to fix:' }}</b> {{ $check['fix'] }}@if($check['url']) <a wire:navigate href="{{ $check['url'] }}">Open</a>@endif</p>@endif
                            @if(in_array($check['status'], ['warn', 'fail'], true))
                                <p><button type="button" class="apple-filter-button" data-help="system-check-ignore" wire:click="ignore('{{ $check['key'] }}')" @if($check['status'] === 'fail') wire:confirm="Ignore this for now? The menu will stop counting it, but it stays a problem until it is fixed." @endif><i data-lucide="eye-off"></i>Ignore for now</button></p>
                            @elseif($check['status'] === 'ignored')
                                <p>You chose to ignore this for now, so the menu does not count it. It is counted again by itself if it is fixed and later comes back. <button type="button" class="apple-filter-button" wire:click="stopIgnoring('{{ $check['key'] }}')"><i data-lucide="eye"></i>Count it again</button></p>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>
