<!DOCTYPE html>
<html lang="en" data-palette="navy">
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
    .sign .code { font-size: 30px; font-weight: 800; line-height: 1.15; }
    .sign svg { display: block; width: 190px; height: auto; margin: 0 auto 10px; }
    .sign p { margin: 0; font-size: 13px; }
    .sign small { display: block; color: #555; font-size: 11px; }
    .sign .url { margin-top: 8px; color: #888; font-size: 9px; word-break: break-all; }
    .sign .print-one { min-height: 44px; margin-top: 14px; padding: 0 18px; border: 0; border-radius: 10px; color: #fff; background: #0a66d6; font: inherit; font-weight: 600; cursor: pointer; }
    /* On screen a one-line room name takes the same space as a two-line one, so codes and buttons line up across the row. */
    @media screen {
        .sign { display: flex; flex-direction: column; align-items: center; }
        .sign .top { align-self: stretch; }
        .sign h2 { display: grid; place-items: center; min-height: 2.8em; }
        .sign .print-one { margin-top: auto; }
        .sign .url { margin-bottom: 14px; }
    }
    /* On paper every room gets its own A4 sheet, large enough to read and scan from a step away. */
    @media print {
        body { padding: 0; background: #fff; }
        .tools, .sign .print-one { display: none; }
        .grid { display: block; max-width: none; }
        .sign { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 270mm; padding: 34mm 10mm 10mm; position: relative; border: 1px solid #bbb; border-radius: 0; break-after: page; }
        .sign:last-child, .printing-one .sign.is-picked { break-after: auto; }
        .printing-one .sign:not(.is-picked) { display: none; }
        .sign .top { position: absolute; top: 0; right: 0; left: 0; margin: 0; padding: 7mm; border-radius: 0; font-size: 26pt; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .sign .code { font-size: 80pt; line-height: 1; }
        .sign h2 { margin: 5mm 0 8mm; font-size: 32pt; line-height: 1.15; }
        .sign svg { width: 115mm; margin-bottom: 8mm; }
        .sign p { font-size: 20pt; }
        .sign small { margin-top: 2mm; font-size: 15pt; }
        .sign .url { font-size: 9pt; }
    }
</style>
</head>
<body>
@include('partials.print-bar', ['title' => 'Door QR codes · '.$building->name, 'label' => 'Print all'])
<div class="tools">
    <h1>Door QR codes &middot; {{ $building->name }}</h1>
</div>
<div class="grid">
    @forelse($codes as $code)
        <section class="sign">
            <div class="top">SIGN IN &middot; DAFTAR MASUK &middot; 签到</div>
            @if($code['room']->room_code)<p class="code">{{ $code['room']->room_code }}</p>@endif
            <h2>{{ $code['room']->name }}</h2>
            {!! $code['qr'] !!}
            <p><b>Scan when you go in and when you leave.</b><small>Imbas semasa masuk dan keluar. · 进出时请扫码。</small></p>
            <p class="url">{{ $code['url'] }}</p>
            <button type="button" class="print-one" data-print-one aria-label="Print the sign for {{ $code['room']->name }} only">Print this door</button>
        </section>
    @empty
        <p>This building has no rooms yet.</p>
    @endforelse
</div>
<script>
    // Prints one door's sign on its own; the top button prints every door, one sheet each.
    const pick = (sign) => {
        document.querySelectorAll('.sign.is-picked').forEach((other) => other.classList.remove('is-picked'));
        sign?.classList.add('is-picked');
        document.body.classList.toggle('printing-one', Boolean(sign));
    };
    document.querySelectorAll('[data-print-one]').forEach((button) => button.addEventListener('click', () => {
        pick(button.closest('.sign'));
        window.print();
    }));
    window.addEventListener('afterprint', () => pick(null));
</script>
</body>
</html>
