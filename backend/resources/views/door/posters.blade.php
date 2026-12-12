<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Door QR codes | SafeLab Sentinel</title>
<style>
    @page { size: A4; margin: 10mm; }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 24px 16px; color: #111; background: #e9e9ee; font: 15px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    .tools { max-width: 900px; margin: 0 auto 16px; }
    .tools h1 { margin: 0 0 10px; font-size: 22px; }
    .tools button { min-height: 44px; padding: 0 18px; border: 0; border-radius: 10px; color: #fff; background: #0a66d6; font: inherit; font-weight: 600; cursor: pointer; }
    .warning { margin-top: 12px; padding: 12px 14px; border-radius: 10px; background: #fff4d6; color: #6b4a00; font-size: 14px; }
    .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 16px; max-width: 900px; margin: 0 auto; }
    .sign { padding: 20px; border: 2px dashed #bbb; border-radius: 6px; background: #fff; text-align: center; break-inside: avoid; }
    .sign .top { margin: -20px -20px 14px; padding: 10px; border-radius: 4px 4px 0 0; color: #fff; background: #0a66d6; font-weight: 700; letter-spacing: .04em; }
    .sign h2 { margin: 0 0 10px; font-size: 20px; }
    .sign svg { display: block; width: 190px; height: auto; margin: 0 auto 10px; }
    .sign p { margin: 0; font-size: 13px; }
    .sign small { display: block; color: #555; font-size: 11px; }
    .sign .url { margin-top: 8px; color: #888; font-size: 9px; word-break: break-all; }
    @media print { body { padding: 0; background: #fff; } .tools { display: none; } .grid { grid-template-columns: repeat(2, 1fr); gap: 8mm; max-width: none; } .sign .top { -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
</style>
</head>
<body>
@include('partials.print-bar', ['title' => 'Door QR codes · '.$building->name, 'label' => 'Print codes'])
<div class="tools">
    <h1>Door QR codes &middot; {{ $building->name }}</h1>
    @if($localOnly)<p class="warning">These codes point to this computer's own address, which phones cannot open. Start the server with <code>php artisan serve --host=0.0.0.0</code>, open this page using your computer's network address (for example http://192.168.1.20:8000) and print it from there.</p>@endif
</div>
<div class="grid">
    @forelse($codes as $code)
        <section class="sign">
            <div class="top">SIGN IN &middot; DAFTAR MASUK &middot; 签到</div>
            <h2>{{ $code['room']->name }}</h2>
            {!! $code['qr'] !!}
            <p><b>Scan when you go in and when you leave.</b><small>Imbas semasa masuk dan keluar. · 进出时请扫码。</small></p>
            <p class="url">{{ $code['url'] }}</p>
        </section>
    @empty
        <p>This building has no rooms yet.</p>
    @endforelse
</div>
</body>
</html>
