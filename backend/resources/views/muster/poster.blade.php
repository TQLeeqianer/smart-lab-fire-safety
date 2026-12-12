<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Assembly point poster | SafeLab Sentinel</title>
<style>
    @page { size: A4; margin: 14mm; }
    * { box-sizing: border-box; }
    body { margin: 0; padding: 24px 16px; color: #111; background: #e9e9ee; font: 16px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    .tools { max-width: 720px; margin: 0 auto 16px; }
    .tools button { min-height: 44px; padding: 0 18px; border: 0; border-radius: 10px; color: #fff; background: #0a66d6; font: inherit; font-weight: 600; cursor: pointer; }
    .warning { margin-top: 12px; padding: 12px 14px; border-radius: 10px; background: #fff4d6; color: #6b4a00; font-size: 14px; }
    .poster { max-width: 720px; margin: 0 auto; padding: 40px 36px; border-radius: 6px; background: #fff; text-align: center; }
    .banner { margin: -40px -36px 28px; padding: 22px 20px; border-radius: 6px 6px 0 0; color: #fff; background: #1f8f3a; }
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
@include('partials.print-bar', ['title' => 'Assembly point poster · '.$point->name, 'label' => 'Print poster'])
<div class="tools">
    @if($localOnly)<p class="warning">This code points to {{ $url }}, which phones cannot open. To let phones reach it, start the server with <code>php artisan serve --host=0.0.0.0</code>, open this page using your computer's network address (for example http://192.168.1.20:8000) and print it from there.</p>@endif
</div>
<section class="poster">
    <div class="banner"><h1>FIRE ASSEMBLY POINT</h1><p>Tempat Berkumpul Kebakaran · 火警集合点</p></div>
    <p class="name">{{ $point->name }}</p>
    <p class="building">{{ $point->building->name }}</p>
    <div class="qr">{!! $qr !!}</div>
    <div class="steps">
        <p><b>Scan when you arrive to tell the team you are safe.</b><small>Imbas apabila tiba untuk memberitahu pasukan anda selamat. · 到达后请扫码，告诉团队你已安全。</small></p>
        <p>No app or sign-in needed.<small>Tidak perlu aplikasi atau log masuk. · 不需要下载应用或登录。</small></p>
    </div>
    <p class="url">{{ $url }}</p>
</section>
</body>
</html>
