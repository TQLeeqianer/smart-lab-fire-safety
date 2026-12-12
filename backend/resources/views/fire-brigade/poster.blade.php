<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Fire brigade poster | SafeLab Sentinel</title>
<style>
    @page { size: A4; margin: 14mm; }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 24px 16px; color: #111; background: #e9e9ee; font: 16px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    .tools { max-width: 720px; margin: 0 auto 16px; }
    .tools a { display: inline-flex; align-items: center; min-height: 44px; margin-left: 8px; padding: 0 16px; border-radius: 10px; color: #0a66d6; background: #fff; font-weight: 600; text-decoration: none; }
    .tools button { min-height: 44px; padding: 0 18px; border: 0; border-radius: 10px; color: #fff; background: #0a66d6; font: inherit; font-weight: 600; cursor: pointer; }
    .warning { margin-top: 12px; padding: 12px 14px; border-radius: 10px; background: #fff4d6; color: #6b4a00; font-size: 14px; }
    .poster { max-width: 720px; margin: 0 auto; padding: 40px 36px; border-radius: 6px; background: #fff; text-align: center; }
    .banner { margin: -40px -36px 28px; padding: 22px 20px; border-radius: 6px 6px 0 0; color: #fff; background: #c1121f; }
    .banner h1 { margin: 0; font-size: 34px; letter-spacing: .02em; }
    .banner p { margin: 4px 0 0; font-size: 17px; opacity: .92; }
    .name { margin: 0 0 4px; font-size: 26px; font-weight: 700; }
    .building { margin: 0 0 24px; color: #555; }
    .qr { width: min(100%, 360px); margin: 0 auto 20px; }
    .qr svg { display: block; width: 100%; height: auto; }
    .steps { margin: 0 auto 18px; max-width: 520px; font-size: 18px; }
    .steps p { margin: 0 0 6px; }
    .steps small { display: block; color: #555; font-size: 14px; }
    .url { color: #777; font-size: 12px; word-break: break-all; }
    @media print { body { padding: 0; background: #fff; } .tools { display: none; } .poster { max-width: none; padding: 0 0 20px; } .banner { margin: 0 0 28px; border-radius: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; } }
</style>
</head>
<body>
@include('partials.print-bar', ['title' => 'Fire brigade poster · '.$building->name, 'label' => 'Print poster'])
<div class="tools">
    <a style="margin-left:0" href="{{ $url }}" target="_blank" rel="noopener">Open the page</a><a href="{{ route('admin.fire-brigade.pdf', $building) }}" target="_blank" rel="noopener">Printed copy (PDF)</a>
    @if($localOnly)<p class="warning">This code points to {{ $url }}, which phones cannot open. To let phones reach it, start the server with <code>php artisan serve --host=0.0.0.0</code>, open this page using your computer's network address (for example http://192.168.1.20:8000) and print it from there.</p>@endif
</div>
<section class="poster">
    <div class="banner"><h1>FOR THE FIRE BRIGADE</h1><p>Untuk BOMBA · 消防队专用</p></div>
    <p class="name">{{ $building->name }}</p>
    <p class="building">{{ $building->address_or_block ?: 'Building information' }}</p>
    <div class="qr">{!! $qr !!}</div>
    <div class="steps">
        <p><b>Scan for the rooms where water must not be used, the extinguishers, exits and assembly point.</b><small>Imbas untuk bilik yang tidak boleh guna air, alat pemadam, pintu keluar dan tempat berkumpul. · 扫码查看哪些房间不能用水、灭火器、出口和集合点。</small></p>
        <p>During a fire alarm it also shows where the fire is, who is still inside and who to call.<small>Semasa penggera kebakaran, ia juga menunjukkan lokasi api, siapa masih di dalam dan siapa untuk dihubungi. · 火警时还会显示着火位置、还有谁在里面和联系人。</small></p>
    </div>
    <p class="url">{{ $url }}</p>
</section>
</body>
</html>
