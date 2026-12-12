<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Door safety signs | SafeLab Sentinel</title>
<style>
    @page { size: A4; margin: 0; }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 24px 16px; color: #111; background: #e9e9ee; font: 14px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    .tools { max-width: 794px; margin: 0 auto 16px; }
    .tools h1 { margin: 0 0 6px; font-size: 22px; }
    .tools p { margin: 0 0 12px; color: #444; }
    .tools button { min-height: 44px; padding: 0 18px; border: 0; border-radius: 10px; color: #fff; background: #0a66d6; font: inherit; font-weight: 600; cursor: pointer; }
    .warning { margin-top: 12px; padding: 12px 14px; border-radius: 10px; background: #fff4d6; color: #6b4a00; font-size: 14px; }
    .sign { display: flex; flex-direction: column; gap: 5mm; width: 210mm; min-height: 297mm; margin: 0 auto 24px; padding: 10mm; background: #fff; box-shadow: 0 6px 24px rgb(0 0 0 / 12%); break-after: page; }
    .sign:last-child { break-after: auto; }
    .head { margin: -10mm -10mm 0; padding: 6mm 10mm 5mm; color: #fff; background: #c1121f; }
    .head p { margin: 0; font-size: 13px; font-weight: 800; letter-spacing: .06em; }
    .head h2 { margin: 2mm 0 0; font-size: 30px; line-height: 1.1; }
    .head small { display: block; margin-top: 1mm; font-size: 13px; opacity: .9; }
    .top { display: grid; grid-template-columns: 1fr 1.15fr; gap: 6mm; align-items: start; }
    .top.is-no-map { grid-template-columns: 1fr; }
    .steps { display: grid; gap: 4mm; margin: 0; padding: 0; list-style: none; counter-reset: step; }
    .steps li { display: grid; grid-template-columns: 11mm 1fr; gap: 3mm; align-items: start; }
    .steps li::before { counter-increment: step; content: counter(step); display: grid; width: 11mm; height: 11mm; place-items: center; border-radius: 50%; color: #fff; background: #c1121f; font-size: 20px; font-weight: 800; }
    .steps b { display: block; font-size: 17px; line-height: 1.25; }
    .steps small { display: block; margin-top: 1mm; color: #555; font-size: 11px; }
    .steps .exit { color: #0a7d32; }
    .plan { margin: 0; }
    .frame { position: relative; width: 100%; aspect-ratio: var(--aspect); border: 1px solid #ccc; border-radius: 3mm; overflow: hidden; background: #fafafa; }
    .frame img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: fill; opacity: .3; }
    .frame svg { position: absolute; inset: 0; width: 100%; height: 100%; }
    .zone { fill: rgba(120, 128, 145, .1); stroke: #8a8f99; stroke-width: 1.2px; vector-effect: non-scaling-stroke; }
    .zone.is-here { fill: rgba(193, 18, 31, .18); stroke: #c1121f; stroke-width: 2.5px; }
    .here, .exit-mark { position: absolute; transform: translate(-50%, -50%); white-space: nowrap; font-weight: 800; }
    .here { padding: 1mm 2.5mm; border-radius: 99px; color: #fff; background: #c1121f; font-size: 11px; box-shadow: 0 0 0 1mm rgba(193, 18, 31, .25); }
    .exit-mark { padding: .6mm 2mm; border-radius: 99px; color: #04210c; background: #30d158; font-size: 9px; }
    .exit-mark.is-first { padding: 1mm 2.5mm; font-size: 11px; box-shadow: 0 0 0 1mm rgba(48, 209, 88, .35); }
    .exit-mark.is-left { transform: translate(-1mm, -50%); }
    .exit-mark.is-right { transform: translate(calc(-100% + 1mm), -50%); }
    .plan figcaption { margin-top: 1.5mm; color: #555; font-size: 10px; }
    .box { padding: 4mm 5mm; border: 1.5px solid #c1121f; border-radius: 3mm; }
    .box h3 { margin: 0 0 2mm; font-size: 16px; }
    .box h3 small { color: #666; font-size: 11px; font-weight: 600; }
    .box p { margin: 0 0 1.5mm; }
    .fire-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 2mm 6mm; }
    .big { font-size: 18px; font-weight: 800; }
    .big.is-danger { color: #c1121f; }
    .hazards { margin: 1mm 0 0; padding-left: 4.5mm; font-size: 12px; }
    .leave { margin-top: 2mm !important; padding: 2mm 3mm; border-radius: 2mm; background: #fdecee; font-size: 12px; font-weight: 700; }
    .box.is-chem { border-color: #d98a00; }
    .box.is-chem ul { margin: 0; padding-left: 4.5mm; font-size: 12px; }
    .box.is-chem li { margin-bottom: 1mm; }
    .foot { display: grid; grid-template-columns: 34mm 1fr; gap: 5mm; align-items: center; margin-top: auto; padding-top: 4mm; border-top: 1px dashed #bbb; }
    .foot svg { display: block; width: 34mm; height: auto; }
    .foot b { display: block; font-size: 16px; }
    .foot small { display: block; color: #555; font-size: 11px; }
    .foot .url { margin-top: 1mm; color: #999; font-size: 8px; word-break: break-all; }
    .none { color: #666; font-style: italic; }
    @media print { body { padding: 0; background: #fff; } .tools { display: none; } .sign { margin: 0; box-shadow: none; } .head, .steps li::before, .here, .exit-mark, .zone, .leave { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
    @media screen and (max-width: 840px) { .sign { width: 100%; min-height: 0; padding: 16px; } .head { margin: -16px -16px 0; padding: 16px; } .top, .fire-grid { grid-template-columns: 1fr; } }
</style>
</head>
<body>
@php($point = $point?->name)
@include('partials.print-bar', ['title' => 'Door safety signs · '.$building->name, 'label' => 'Print signs'])
<div class="tools">
    <h1>Door safety signs &middot; {{ $building->name }}</h1>
    <p>One A4 sign for each lab door: what to do in a fire, where the nearest exits are, how to deal with a small fire in that room and the room's sign-in code. Print and stick at eye level next to the door.</p>
    @if($localOnly)<p class="warning">The sign-in codes point to this computer's own address, which phones cannot open. Start the server with <code>php artisan serve --host=0.0.0.0</code>, open this page using your computer's network address (for example http://192.168.1.20:8000) and print it from there.</p>@endif
    @unless($plan)<p class="warning">{{ $building->name }} has no published floor plan, so the signs have no "you are here" map. Publish one in New building setup.</p>@endunless
</div>

@forelse($signs as $sign)
    @php($room = $sign['room'])
    @php($first = $sign['exits']->first())
    @php($advice = $sign['advice'])
    <section class="sign">
        <header class="head">
            <p>IN CASE OF FIRE &middot; JIKA BERLAKU KEBAKARAN &middot; 发生火灾时</p>
            <h2>{{ $room->name }}</h2>
            <small>{{ collect([$room->room_code, $building->name, $plan['floor'] ?? null ? $plan['floor'].' floor' : null])->filter()->join(' · ') }}</small>
        </header>

        <div class="top {{ $plan && $sign['zone'] ? '' : 'is-no-map' }}">
            <ol class="steps">
                <li><span><b>Raise the alarm and call 999.</b><small>Bunyikan penggera dan hubungi 999. · 拉响警报，拨打 999。</small></span></li>
                <li><span><b>Leave by the nearest exit{!! $first ? ': <span class="exit">'.e($first['label']).'</span>' : '' !!}.</b> Close the door behind you. Do not use the lift.<small>Keluar melalui pintu kecemasan terdekat. Jangan guna lif. · 从最近的出口离开，不要乘电梯。</small></span></li>
                <li><span><b>Go to the assembly point{{ $point ? ': '.$point : '' }}.</b> Wait there and tell the warden you are out.<small>Pergi ke tempat berkumpul. · 到集合点等候并报到。</small></span></li>
                <li><span><b>Do not go back in</b> until you are told it is safe.<small>Jangan masuk semula sehingga diberitahu selamat. · 未获通知安全前不要返回。</small></span></li>
            </ol>

            @if($plan && $sign['zone'])
                <figure class="plan">
                    <div class="frame" style="--aspect: {{ $plan['aspect'] }}">
                        @if($plan['image'])<img src="{{ Storage::url($plan['image']) }}" alt="">@endif
                        <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-label="Floor plan">
                            @foreach($plan['zones'] as $zone)<polygon class="zone {{ $zone['room']?->id === $room->id ? 'is-here' : '' }}" points="{{ $zone['points'] }}" />@endforeach
                        </svg>
                        @foreach($sign['exits'] as $exit)
                            <span class="exit-mark {{ $exit['rank'] === 1 ? 'is-first' : '' }} {{ $exit['x'] < 25 ? 'is-left' : ($exit['x'] > 75 ? 'is-right' : '') }}" style="left:{{ $exit['x'] }}%;top:{{ $exit['y'] }}%">➜ {{ $exit['rank'] === 1 ? 'Nearest exit: ' : '' }}{{ $exit['label'] }}</span>
                        @endforeach
                        <span class="here" style="left:{{ $sign['zone']['centre'][0] * 100 }}%;top:{{ $sign['zone']['centre'][1] * 100 }}%">● YOU ARE HERE</span>
                    </div>
                    <figcaption>{{ $sign['exits']->count() }} emergency {{ str('exit')->plural($sign['exits']->count()) }} on this floor, nearest first. @if($first && $first['here'])The nearest is in this room. @endif If the way is blocked by smoke, use the next exit. Follow the green exit signs.</figcaption>
                </figure>
            @endif
        </div>

        <section class="box">
            <h3>A small fire in this room <small>Kebakaran kecil · 小火</small></h3>
            @if($sign['recorded'])
                <div class="fire-grid">
                    <p><span class="big {{ $advice['water'] ? '' : 'is-danger' }}">{{ $advice['headline'] }}</span></p>
                    <p>Use: <b>{{ $advice['extinguisher'] }}</b>@if($advice['equipment'])<br>Nearest here: <b>{{ $advice['equipment'][0]['name'] }}</b>@else<br><span class="none">No extinguisher recorded in this room: find the nearest one in the corridor.</span>@endif</p>
                </div>
                @if($advice['hazards'])
                    <ul class="hazards">@foreach($advice['hazards'] as $hazard)<li><b>{{ $hazard['label'] }}</b> ({{ implode(', ', array_slice($hazard['items'], 0, 4)) }}): {{ $hazard['advice'] }}</li>@endforeach</ul>
                @endif
            @else
                <p class="none">Nothing is recorded in this room yet, so this sign cannot say what may burn. Dry powder (ABC) works on most fires.</p>
            @endif
            <p class="leave">{{ $advice['leave'] }}</p>
        </section>

        @if($sign['clashes'] !== [])
            <section class="box is-chem">
                <h3>Keep these chemicals apart <small>Simpan berasingan · 分开存放</small></h3>
                <ul>@foreach($sign['clashes'] as $clash)<li><b>{{ $clash['a']->asset_name }}</b> and <b>{{ $clash['b']->asset_name }}</b>: {{ $clash['why'] }} {{ $clash['fix'] }}</li>@endforeach</ul>
            </section>
        @endif

        <footer class="foot">
            {!! $sign['qr'] !!}
            <div>
                <b>Scan when you go in and when you leave.</b>
                <small>Imbas semasa masuk dan keluar. · 进出时请扫码签到、签退。</small>
                <small>In a fire, this tells the team who may still be inside.</small>
                <p class="url">{{ $sign['url'] }} · Printed {{ now()->local()->format('j M Y') }} from SafeLab Sentinel</p>
            </div>
        </footer>
    </section>
@empty
    <p class="tools">This building has no rooms yet.</p>
@endforelse
</body>
</html>
