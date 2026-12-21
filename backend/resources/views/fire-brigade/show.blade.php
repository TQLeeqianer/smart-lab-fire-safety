<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $building->name }} fire brigade information | SafeLab Sentinel</title>
<style>
    :root { color-scheme: light dark; --bg: #f2f2f6; --panel: #fff; --line: #d9dbe2; --text: #111318; --muted: #5b6070; --fire: #c1121f; --fire-soft: #fde4e4; --hazard: #9a4a00; --hazard-soft: #ffedd5; --hazard-line: #f08c2b; --ok: #1d7a35; --ok-soft: #dcf5e3; --accent: #0a5bc4; }
    @media (prefers-color-scheme: dark) { :root { --bg: #0b0d12; --panel: #161a22; --line: #2a303c; --text: #f4f6fa; --muted: #a2aaba; --fire: #ff6b61; --fire-soft: #3a1416; --hazard: #ffb366; --hazard-soft: #3a2410; --hazard-line: #f08c2b; --ok: #4ade80; --ok-soft: #12301d; --accent: #6cb0ff; } }
    * { box-sizing: border-box; }
    body { margin: 0; color: var(--text); background: var(--bg); font: 16px/1.45 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans SC", sans-serif; }
    a { color: var(--accent); }
    .fb { display: grid; gap: 16px; max-width: 1180px; margin: 0 auto; padding: 20px 16px 40px; }
    .fb__top { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 8px 16px; }
    .fb__brand { margin: 0; color: var(--fire); font-size: 13px; font-weight: 800; letter-spacing: .08em; }
    .fb__top h1 { margin: 2px 0 0; font-size: 30px; line-height: 1.1; }
    .fb__top p { margin: 2px 0 0; color: var(--muted); }
    .fb__time { color: var(--muted); font-size: 14px; text-align: right; font-variant-numeric: tabular-nums; }
    .fb__box { padding: 16px 18px; border-radius: 16px; background: var(--panel); border: 1px solid var(--line); }
    .fb__box h2 { margin: 0 0 10px; font-size: 19px; }
    .fb__box > p { margin: 0; color: var(--muted); }
    .fb__alarm { color: #fff; background: var(--fire); border: 0; }
    @media (prefers-color-scheme: dark) { .fb__alarm { background: #c1121f; } }
    .fb__alarm h2 { margin: 0; font-size: 26px; line-height: 1.15; }
    .fb__alarm p { margin: 6px 0 0; color: #fff; }
    .fb__alarm .fb__practice { display: inline-block; margin: 0 0 8px; padding: 2px 10px; border-radius: 6px; color: #c1121f; background: #fff; font-size: 13px; font-weight: 800; letter-spacing: .05em; }
    .fb__calm { display: flex; gap: 12px; align-items: flex-start; background: var(--ok-soft); border-color: transparent; }
    .fb__calm b { color: var(--ok); }
    .fb__grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 340px), 1fr)); gap: 16px; }
    .fb__people li, .fb__contacts li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; padding: 10px 0; border-top: 1px solid var(--line); }
    .fb__people ul, .fb__contacts ul, .fb__list { margin: 0; padding: 0; list-style: none; }
    .fb__people li:first-child, .fb__contacts li:first-child { border-top: 0; }
    .fb__people small, .fb__contacts small { color: var(--muted); }
    .fb__contacts a { font-weight: 700; font-size: 18px; text-decoration: none; }
    .fb__sos { grid-column: 1 / -1; border: 2px solid #ff5a4f; }
    .fb__sos ul { margin: 0; padding: 0; list-style: none; }
    .fb__sos li { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 6px 14px; padding: 10px 0; border-top: 1px solid var(--line); }
    .fb__sos li:first-child { border-top: 0; }
    .fb__sos a { font-weight: 700; font-size: 18px; text-decoration: none; }
    .fb__counts { display: grid; grid-template-columns: repeat(3, 1fr); gap: 8px; margin: 0 0 12px; }
    .fb__counts div { padding: 10px; border-radius: 12px; background: var(--bg); }
    .fb__counts dt { color: var(--muted); font-size: 13px; }
    .fb__counts dd { margin: 0; font-size: 26px; font-weight: 800; font-variant-numeric: tabular-nums; }
    .fb__nowater { display: grid; gap: 10px; }
    .fb__nowater li { padding: 12px 14px; border-left: 5px solid var(--hazard-line); border-radius: 10px; background: var(--hazard-soft); }
    .fb__nowater b { display: block; }
    .fb__nowater li > span { color: var(--hazard); font-weight: 700; }
    .fb__plan { margin: 0; }
    .fb__plan-frame { position: relative; width: 100%; aspect-ratio: var(--plan-aspect); border-radius: 12px; overflow: hidden; background: var(--bg); }
    .fb__plan-frame img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: fill; opacity: .35; }
    @media (prefers-color-scheme: dark) { .fb__plan-frame img { filter: grayscale(1) invert(1); opacity: .25; } }
    .fb__plan-frame svg { position: absolute; inset: 0; width: 100%; height: 100%; }
    .fb__zone { fill: rgba(120, 128, 145, .12); stroke: var(--muted); stroke-width: 1.5px; vector-effect: non-scaling-stroke; }
    .fb__zone.is-hazard { fill: rgba(240, 140, 43, .28); stroke: var(--hazard-line); stroke-width: 2.5px; }
    .fb__zone.is-fire { fill: rgba(193, 18, 31, .38); stroke: var(--fire); stroke-width: 3px; }
    .fb__label { position: absolute; display: grid; justify-items: center; transform: translate(-50%, -50%); max-width: 44%; padding: 3px 8px; border-radius: 8px; background: color-mix(in srgb, var(--panel) 88%, transparent); font-size: 12px; font-weight: 700; line-height: 1.2; text-align: center; }
    .fb__label small { color: var(--hazard); font-weight: 700; }
    .fb__label.is-fire { color: #fff; background: #c1121f; }
    .fb__label.is-fire small { color: #fff; }
    .fb__exit { position: absolute; transform: translate(-50%, -50%); padding: 2px 8px; border-radius: 999px; color: #04210c; background: #30d158; font-size: 11px; font-weight: 800; white-space: nowrap; }
    .fb__exit.is-left { transform: translate(-10px, -50%); }
    .fb__exit.is-right { transform: translate(calc(-100% + 10px), -50%); }
    .fb__exit.is-blocked { color: #fff; background: #c1121f; }
    .fb__plan figcaption { margin-top: 8px; color: var(--muted); font-size: 13px; }
    .fb__rooms { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr)); gap: 12px; }
    .fb__room { display: grid; align-content: start; gap: 8px; padding: 14px 16px; border: 1px solid var(--line); border-top: 5px solid var(--line); border-radius: 14px; background: var(--panel); }
    .fb__room.is-hazard { border-top-color: var(--hazard-line); }
    .fb__room.is-fire { border-color: var(--fire); border-top-color: var(--fire); background: var(--fire-soft); }
    .fb__room h3 { margin: 0; font-size: 17px; }
    .fb__room h3 small { color: var(--muted); font-size: 13px; font-weight: 500; }
    .fb__room p { margin: 0; font-size: 14px; }
    .fb__head { font-weight: 800; }
    .is-hazard .fb__head { color: var(--hazard); }
    .is-fire .fb__head { color: var(--fire); }
    .fb__room ul { margin: 0; padding-left: 18px; font-size: 14px; }
    .fb__room .fb__muted, .fb__muted { color: var(--muted); }
    .fb__tag { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px; color: #fff; background: #c1121f; font-size: 12px; font-weight: 800; vertical-align: 2px; }
    .fb__section-title { margin: 6px 2px 10px; font-size: 19px; }
    .fb__offline { position: fixed; right: 12px; bottom: 12px; padding: 6px 12px; border-radius: 999px; color: #1c1300; background: #ffb340; font-size: 13px; font-weight: 700; }
    .fb__offline[hidden] { display: none; }
    @media (max-width: 560px) { .fb__top h1 { font-size: 24px; } .fb__time { text-align: left; } .fb__label { font-size: 10px; padding: 2px 5px; } .fb__exit { font-size: 9px; } }
</style>
</head>
<body>
<main id="brigade">@include('fire-brigade.body')</main>
<p class="fb__offline" data-offline hidden>Reconnecting&hellip; showing the last update</p>
<script>
    (() => {
        const main = document.getElementById('brigade');
        const offline = document.querySelector('[data-offline]');
        window.setInterval(async () => {
            try {
                const response = await fetch(window.location.href, { headers: { 'X-Brigade-Refresh': '1' }, cache: 'no-store' });
                if (!response.ok) throw new Error(String(response.status));
                main.innerHTML = await response.text();
                offline.hidden = true;
            } catch {
                offline.hidden = false;
            }
        }, 10000);
    })();
</script>
</body>
</html>
