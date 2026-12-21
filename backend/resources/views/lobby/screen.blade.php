<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>{{ $building->name }} lobby screen | SafeLab Sentinel</title>
<style>
    :root { --bg: #0b0d12; --panel: #161a22; --line: #262c38; --text: #f4f6fa; --muted: #9aa3b2; --ok: #30d158; --ok-soft: rgba(48, 209, 88, .14); --warn: #ffb340; --warn-soft: rgba(255, 179, 64, .16); --fire: #ff453a; --fire-deep: #c1121f; --fire-soft: rgba(255, 69, 58, .2); }
    * { box-sizing: border-box; }
    html, body { height: 100%; }
    body { margin: 0; color: var(--text); background: var(--bg); font: clamp(14px, 1.05vw, 22px)/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Noto Sans SC", sans-serif; overflow: hidden; }
    main { height: 100%; }
    .lobby { display: flex; flex-direction: column; gap: 1.6vh; height: 100%; padding: 2.4vh 2.2vw; }
    .lobby__top { display: flex; align-items: flex-end; justify-content: space-between; gap: 2vw; }
    .lobby__brand { margin: 0; color: #4da3ff; font-size: .8em; font-weight: 700; letter-spacing: .14em; }
    .lobby__top h1 { margin: .1em 0 0; font-size: 2.1em; line-height: 1.1; }
    .lobby__clock { display: grid; justify-items: end; color: var(--muted); }
    .lobby__clock b { color: var(--text); font-size: 2.6em; font-variant-numeric: tabular-nums; line-height: 1; }
    .lobby__clear { display: flex; align-items: center; gap: 1.4vw; padding: 2.2vh 2vw; border-radius: 22px; background: var(--ok-soft); }
    .lobby__tick { display: grid; place-items: center; width: 2.4em; height: 2.4em; border-radius: 50%; color: #04210c; background: var(--ok); font-size: 1.6em; font-weight: 800; }
    .lobby__clear h2 { margin: 0; color: var(--ok); font-size: 2.6em; line-height: 1.05; }
    .lobby__clear.is-unknown { background: #fff1d1; } .lobby__clear.is-unknown h2 { color: #8a5a00; } .lobby__clear.is-unknown .lobby__tick { background: #d48a00; }
    .lobby__clear p, .lobby__notice p { margin: .2em 0 0; color: var(--muted); }
    .lobby__notice { padding: 2.2vh 2vw; border-radius: 22px; background: var(--warn-soft); }
    .lobby__notice h2 { margin: 0; color: var(--warn); font-size: 2em; }
    .lobby__alarm { padding: 2.4vh 2vw; border-radius: 22px; color: #fff; background: var(--fire-deep); animation: lobby-flash 1.2s steps(1) infinite; }
    .lobby__alarm h2 { margin: 0; font-size: 3.4em; line-height: 1.05; letter-spacing: -.01em; }
    .lobby__langs { margin: .3em 0 0; font-size: 1.5em; font-weight: 700; opacity: .92; }
    .lobby__where { margin: .5em 0 0; font-size: 1.3em; }
    .lobby__practice { display: inline-block; margin: 0 0 .5em; padding: .2em .7em; border-radius: 8px; color: var(--fire-deep); background: #fff; font-weight: 800; letter-spacing: .06em; }
    @keyframes lobby-flash { 50% { background: var(--fire); } }
    @media (prefers-reduced-motion: reduce) { .lobby__alarm { animation: none; } }
    .lobby__steps { display: grid; grid-template-columns: 1.4fr 1.4fr .8fr; gap: 1.2vw; }
    .lobby__step { display: grid; align-content: start; gap: .2em; padding: 1.8vh 1.4vw; border: 2px solid var(--line); border-radius: 18px; background: var(--panel); }
    .lobby__step span { color: var(--muted); font-size: .9em; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; }
    .lobby__step b { font-size: 1.65em; line-height: 1.15; }
    .lobby__step small { color: var(--muted); font-size: 1em; }
    .lobby__step.is-go { border-color: var(--ok); }
    .lobby__step.is-go b { color: var(--ok); }
    .lobby__step.is-call b { color: var(--fire); font-size: 2.6em; }
    .lobby__body { display: grid; flex: 1; grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr); gap: 1.4vw; min-height: 0; }
    .lobby__body:has(> .lobby__side:only-child) { grid-template-columns: 1fr; }
    .lobby__plan { display: flex; flex-direction: column; gap: 1vh; min-height: 0; margin: 0; padding: 1.6vh 1.2vw; border-radius: 22px; background: var(--panel); }
    .lobby__plan-box { display: grid; flex: 1; place-items: center; min-height: 0; container-type: size; }
    .lobby__plan-frame { position: relative; width: min(100cqw, 100cqh * var(--plan-aspect)); aspect-ratio: var(--plan-aspect); }
    .lobby__plan-frame img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: fill; opacity: .28; filter: grayscale(1) invert(1); }
    .lobby__plan-frame svg { position: absolute; inset: 0; width: 100%; height: 100%; }
    .lobby__zone { stroke-width: .35; vector-effect: non-scaling-stroke; }
    .lobby__zone.is-clear { fill: rgba(48, 209, 88, .16); stroke: var(--ok); }
    .lobby__zone.is-muted { fill: rgba(154, 163, 178, .1); stroke: #4b5363; }
    .lobby__zone.is-warning { fill: var(--warn-soft); stroke: var(--warn); }
    .lobby__zone.is-fire { fill: rgba(255, 69, 58, .45); stroke: var(--fire); stroke-width: 3px; animation: lobby-zone 1.2s ease-in-out infinite alternate; }
    @keyframes lobby-zone { to { fill: rgba(255, 69, 58, .2); } }
    .lobby__zone-label { position: absolute; transform: translate(-50%, -50%); max-width: 40%; color: var(--text); font-size: .95em; font-weight: 700; text-align: center; text-shadow: 0 1px 3px #000; }
    .lobby__zone-label.is-fire { padding: .2em .6em; border-radius: 8px; background: var(--fire-deep); text-shadow: none; }
    .lobby__exit { position: absolute; display: inline-flex; align-items: center; gap: .35em; transform: translate(-50%, -50%); padding: .3em .7em; border-radius: 999px; color: #04210c; background: var(--ok); font-size: .9em; font-weight: 800; white-space: nowrap; box-shadow: 0 0 0 4px rgba(48, 209, 88, .3); }
    .lobby__exit.is-blocked { color: #fff; background: var(--fire-deep); box-shadow: 0 0 0 4px rgba(255, 69, 58, .35); }
    .lobby__exit i { font-style: normal; }
    /* Near the edge of the plan the label grows inwards so it stays on screen. */
    .lobby__exit.is-left { transform: translate(-1.2em, -50%); }
    .lobby__exit.is-right { transform: translate(calc(-100% + 1.2em), -50%); }
    .lobby[data-state=fire] .lobby__rooms li { padding: .7vh 1vw; }
    .lobby[data-state=fire] .lobby__rooms small { display: none; }
    .lobby[data-state=fire] .lobby__counts div { padding: .8vh .8vw; }
    .lobby__plan figcaption { color: var(--muted); font-size: .9em; text-align: center; }
    .lobby__plan figcaption .is-go { color: var(--ok); }
    .lobby__plan figcaption .is-stop { color: var(--fire); }
    .lobby__side { display: flex; flex-direction: column; gap: 1.4vh; min-height: 0; overflow: hidden; }
    .lobby__panel { padding: 1.8vh 1.4vw; border-radius: 22px; background: var(--panel); }
    .lobby__panel h3 { margin: 0 0 .7em; font-size: 1.15em; }
    .lobby__panel p { margin: .4em 0 0; color: var(--muted); }
    .lobby__panel p b { color: var(--text); }
    .lobby__panel--plain { margin-top: auto; }
    .lobby__counts { display: grid; grid-template-columns: repeat(3, 1fr); gap: .8vw; }
    .lobby__counts div { display: grid; padding: 1.2vh .8vw; border-radius: 14px; background: var(--bg); }
    .lobby__counts b { font-size: 2.6em; line-height: 1; font-variant-numeric: tabular-nums; }
    .lobby__counts span { color: var(--muted); font-size: .85em; }
    .lobby__counts .is-ok b { color: var(--ok); }
    .lobby__counts .is-help b { color: var(--fire); }
    .lobby__counts .is-wait b { color: var(--warn); }
    .lobby__rooms { display: grid; gap: .6vh; margin: 0; padding: 0; list-style: none; }
    .lobby__rooms li { display: flex; align-items: center; justify-content: space-between; gap: 1vw; padding: 1vh 1vw; border-left: 6px solid #4b5363; border-radius: 10px; background: var(--bg); }
    .lobby__rooms span { display: grid; }
    .lobby__rooms small { color: var(--muted); font-size: .8em; }
    .lobby__rooms em { color: var(--muted); font-style: normal; font-weight: 600; text-align: right; }
    .lobby__rooms .is-clear { border-color: var(--ok); }
    .lobby__rooms .is-clear em { color: var(--ok); }
    .lobby__rooms .is-warning { border-color: var(--warn); }
    .lobby__rooms .is-warning em { color: var(--warn); }
    .lobby__rooms .is-fire { border-color: var(--fire); background: var(--fire-soft); }
    .lobby__rooms .is-fire em { color: var(--fire); }
    .lobby__offline { position: fixed; right: 1vw; bottom: 1vh; padding: .4em .9em; border-radius: 999px; color: #1c1300; background: var(--warn); font-size: .85em; font-weight: 700; }
    .lobby__offline[hidden] { display: none; }
    /* A small screen (or a phone checking the link) scrolls instead of squeezing everything in. */
    @media (max-width: 900px), (max-height: 560px) {
        body { overflow: auto; font-size: 15px; }
        main, .lobby { height: auto; }
        .lobby { padding: 16px; gap: 14px; }
        .lobby__top { align-items: flex-start; }
        .lobby__top h1 { font-size: 1.6em; }
        .lobby__clock b { font-size: 2em; }
        .lobby__alarm h2 { font-size: 2em; }
        .lobby__langs { font-size: 1.1em; }
        .lobby__steps, .lobby__body { grid-template-columns: 1fr; }
        .lobby__plan-box { container-type: normal; }
        .lobby__plan-frame { width: 100%; }
        .lobby__zone-label { font-size: .75em; }
        .lobby__exit { font-size: .72em; }
    }
</style>
</head>
<body>
<main id="lobby">@include('lobby.board')</main>
<p class="lobby__offline" data-offline hidden>Reconnecting&hellip; showing the last update</p>
<script>
    (() => {
        const main = document.getElementById('lobby');
        const offline = document.querySelector('[data-offline]');
        const tick = () => {
            const clock = main.querySelector('[data-clock]');
            if (clock) clock.textContent = new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: @json(config('app.operational_timezone')) });
        };
        const refresh = async () => {
            try {
                const response = await fetch(window.location.href, { headers: { 'X-Lobby-Refresh': '1' }, cache: 'no-store' });
                if (!response.ok) throw new Error(String(response.status));
                main.innerHTML = await response.text();
                offline.hidden = true;
                tick();
            } catch {
                offline.hidden = false;
            }
        };
        window.setInterval(tick, 1000);
        window.setInterval(refresh, 5000);
    })();
</script>
</body>
</html>
