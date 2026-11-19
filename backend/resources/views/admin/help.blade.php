@extends('layouts.admin', ['title' => \App\Support\HelpGuide::text('Help', $language).' | SafeLab Sentinel'])

@section('content')
    @php($t = fn (string $english) => \App\Support\HelpGuide::text($english, $language))
    @php($guides = \App\Support\HelpGuide::for(auth()->user(), $language))
    <div class="apple-collection-page help-page" lang="{{ \App\Support\HelpGuide::LANGUAGE_TAGS[$language] }}">
        <header class="apple-page-header help-header">
            <div><h1>{{ $t('Help') }}</h1><p>{{ $t('Short guides for everyday tasks. Pick what you want to do; Show me opens the page and points out where to click.') }} {{ $t('The guides under Start here follow one alert, from the sensor to the report. The guides under More are for the pages under More at the bottom of the menu.') }}@if($language !== 'en')<br>{{ $t('Buttons and page names are left in English, as they appear on screen.') }}@endif</p></div>
            <nav class="help-languages asset-view-switcher" aria-label="Language">
                @foreach(\App\Support\HelpGuide::LANGUAGES as $code => $name)
                    <a href="{{ route('admin.help', ['lang' => $code]) }}" lang="{{ \App\Support\HelpGuide::LANGUAGE_TAGS[$code] }}" class="{{ $code === $language ? 'is-active' : '' }}" @if($code === $language) aria-current="true" @endif>{{ $name }}</a>
                @endforeach
            </nav>
        </header>

        <nav class="help-topics" aria-label="Guides">
            @foreach($guides as $guide)
                {{-- Same split as the menu: the main line first, then the pages under More. --}}
                @if($loop->first || ($guide['more'] && ! $guides[$loop->index - 1]['more']))
                    <p class="admin-eyebrow" style="grid-column: 1 / -1; text-transform: uppercase;">{{ $t($guide['more'] ? 'More' : 'Start here') }}</p>
                @endif
                <a href="#{{ $guide['key'] }}"><i data-lucide="{{ $guide['icon'] }}"></i><span>{{ $guide['title'] }}</span></a>
            @endforeach
            <a href="#faq"><i data-lucide="circle-help"></i><span>{{ $t('Words and common questions') }}</span></a>
        </nav>

        @foreach($guides as $guide)
            @if($guide['more'] && ($loop->first || ! $guides[$loop->index - 1]['more']))
                <p class="admin-eyebrow" style="text-transform: uppercase;">{{ $t('More') }}</p>
            @endif
            <section class="help-guide" id="{{ $guide['key'] }}">
                <header><span><i data-lucide="{{ $guide['icon'] }}"></i></span><div><h2>{{ $guide['title'] }}</h2><p>{{ $guide['intro'] }}</p></div></header>
                <ol>
                    @foreach($guide['steps'] as $step)
                        <li><p>{{ $step['text'] }}</p>@if($step['url'])<a wire:navigate class="apple-secondary-link" href="{{ $step['url'] }}">{{ $step['link'] }}<i data-lucide="arrow-right"></i></a>@endif</li>
                    @endforeach
                </ol>
            </section>
        @endforeach

        @php($faq = \App\Support\HelpGuide::faq($language))
        <section class="help-guide help-faq" id="faq">
            <header><span><i data-lucide="circle-help"></i></span><div><h2>{{ $t('Words and common questions') }}</h2><p>{{ $t('What the labels on alerts mean, and answers to what new users ask most.') }}</p></div></header>
            <dl>
                @foreach($faq['terms'] as [$term, $meaning])
                    <div><dt>{{ $term }}</dt><dd>{{ $meaning }}</dd></div>
                @endforeach
            </dl>
            @foreach($faq['questions'] as [$question, $answer])
                <details><summary>{{ $question }}</summary><p>{{ $answer }}</p></details>
            @endforeach
        </section>
    </div>
@endsection
