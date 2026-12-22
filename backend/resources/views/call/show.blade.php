<!DOCTYPE html>
<html lang="en" data-palette="navy">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#04110e">
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<title>{{ $mode === 'brigade' ? 'SafeLab fire report call' : 'Call SafeLab AI' }} | SafeLab Sentinel</title>
<style>
    :root { --bg: #04110e; --text: #eefaf5; --muted: #9fbab0; --glass: rgba(255,255,255,.07); --line: rgba(255,255,255,.12); --mint: #3ee0b0; --accept: #34c759; --end: #ff3b30; --accent: var(--mint); }
    .is-brigade { --accent: #ff6b4a; }
    * { box-sizing: border-box; }
    html, body { height: 100%; }
    body { margin: 0; overflow: hidden; color: var(--text); background: radial-gradient(120% 70% at 50% 0%, color-mix(in srgb, var(--accent) 22%, transparent), transparent 60%), var(--bg); font: 16px/1.45 -apple-system, BlinkMacSystemFont, "SF Pro Text", "Segoe UI", Roboto, "PingFang SC", "Microsoft YaHei", sans-serif; -webkit-tap-highlight-color: transparent; }
    main { display: flex; flex-direction: column; height: 100dvh; max-width: 460px; margin: 0 auto; padding: max(20px, env(safe-area-inset-top)) 20px max(22px, env(safe-area-inset-bottom)); }
    .tag { align-self: center; margin: 0; padding: 3px 12px; border-radius: 999px; background: var(--glass); border: 1px solid var(--line); color: var(--muted); font-size: 12px; }
    .tag--practice { color: #ffd2c7; border-color: rgba(255,107,74,.5); }
    .who { display: flex; flex-direction: column; align-items: center; gap: 4px; margin-top: 7vh; text-align: center; }
    .avatar { position: relative; display: grid; place-items: center; width: 104px; height: 104px; border-radius: 50%; color: #03130e; background: var(--accent); font-size: 40px; font-weight: 800; transition: box-shadow 90ms linear; }
    .avatar svg { width: 50px; height: 50px; fill: currentColor; }
    .ringing .avatar::before, .ringing .avatar::after { content: ""; position: absolute; inset: -6px; border-radius: 50%; border: 2px solid var(--accent); opacity: 0; animation: ring 2s ease-out infinite; }
    .ringing .avatar::after { animation-delay: 1s; }
    @keyframes ring { from { transform: scale(.9); opacity: .8; } to { transform: scale(1.6); opacity: 0; } }
    @media (prefers-reduced-motion: reduce) { .ringing .avatar::before, .ringing .avatar::after { animation: none; } }
    h1 { margin: 14px 0 0; font-size: 28px; line-height: 1.15; font-weight: 650; letter-spacing: -.01em; }
    .status { margin: 0; color: var(--muted); font-size: 17px; font-variant-numeric: tabular-nums; }
    .about { margin: 6px 0 0; color: var(--muted); font-size: 15px; }
    .log { display: flex; flex: 1; min-height: 0; flex-direction: column; gap: 8px; margin: 20px 0 8px; overflow-y: auto; overscroll-behavior: contain; }
    .in-call .who { margin-top: 2vh; }
    .in-call .avatar { width: 72px; height: 72px; font-size: 28px; }
    .in-call .avatar svg { width: 36px; height: 36px; }
    .in-call h1 { margin-top: 8px; font-size: 22px; }
    .bubble { max-width: 88%; padding: 10px 14px; border-radius: 18px; font-size: 15px; line-height: 1.4; white-space: pre-wrap; }
    .bubble--you { align-self: flex-end; color: #03130e; background: var(--accent); }
    .bubble--ai { align-self: flex-start; background: var(--glass); border: 1px solid var(--line); backdrop-filter: blur(18px); }
    .bubble small { display: block; margin-top: 3px; opacity: .7; font-size: 12px; }
    .hint { margin: 0; color: var(--muted); font-size: 15px; text-align: center; }
    .error { padding: 12px 14px; border-radius: 14px; color: #ffb4ab; background: rgba(255,59,48,.14); border: 1px solid rgba(255,59,48,.35); font-size: 14px; }
    form.type { display: flex; gap: 8px; margin-top: 8px; }
    form.type input { flex: 1; min-width: 0; padding: 12px 16px; border-radius: 999px; color: var(--text); background: var(--glass); border: 1px solid var(--line); font: inherit; outline: none; }
    form.type input:focus-visible { border-color: var(--accent); }
    form.type button { padding: 0 18px; border: 0; border-radius: 999px; color: #03130e; background: var(--accent); font: inherit; font-weight: 650; }
    .controls { display: flex; justify-content: center; gap: 44px; margin-top: 18px; }
    .ctl { display: flex; flex-direction: column; align-items: center; gap: 7px; padding: 0; border: 0; color: var(--muted); background: none; font: inherit; font-size: 13px; cursor: pointer; }
    .ctl span { display: grid; place-items: center; width: 70px; height: 70px; border-radius: 50%; background: var(--glass); border: 1px solid var(--line); color: var(--text); }
    .ctl svg { width: 30px; height: 30px; fill: currentColor; }
    .ctl--accept span { background: var(--accept); border: 0; }
    .ctl--end span { background: var(--end); border: 0; }
    .ctl--end svg { transform: rotate(135deg); }
    .ctl:disabled { opacity: .35; cursor: default; }
    .ctl:focus-visible span { outline: 3px solid var(--accent); outline-offset: 3px; }
    .langs { display: flex; justify-content: center; gap: 6px; margin-top: 12px; }
    .langs button { padding: 4px 12px; border-radius: 999px; color: var(--muted); background: none; border: 1px solid var(--line); font: inherit; font-size: 13px; }
    .langs button[aria-pressed="true"] { color: var(--text); border-color: var(--accent); }
    /* Like a phone call (BossBuddy): no text while talking, only what is happening; the notes show after hang-up or when typing. */
    .live { display: none; margin: 6vh 0 0; text-align: center; font-size: 40px; }
    .in-call:not(.typing) .live { display: block; }
    .in-call:not(.typing) .bubble, .in-call:not(.typing) .notes-title { display: none; }
    .notes-title { margin: 0; color: var(--muted); font-size: 14px; font-weight: 650; }
    [hidden] { display: none !important; }
</style>
</head>
<body class="{{ $mode === 'brigade' ? 'is-brigade' : '' }}">
<main>
@if(! $token)
    <p class="tag">SafeLab Sentinel</p>
    <section class="who"><div class="avatar">SL</div><h1>Call link expired</h1><p class="about">Open the call again from the SafeLab alert in Telegram, the alert page or the app.</p></section>
@else
    <p class="tag {{ $alert?->source === 'simulation' ? 'tag--practice' : '' }}">{{ $alert?->source === 'simulation' ? 'Practice alert' : 'SafeLab Sentinel' }}</p>
    <section class="who {{ $mode === 'brigade' ? 'ringing' : '' }}" id="who">
        <div class="avatar" id="avatar" aria-hidden="true">
            @if($mode === 'brigade')<svg viewBox="0 0 24 24"><path d="M12 2c.6 3.2-1.6 4.9-3 6.6C7.6 10.3 7 11.8 7 13.5a5 5 0 0010 0c0-1.3-.4-2.5-1.1-3.6-.3 1.3-1 2.2-2 2.6.6-3.6-.4-7.7-1.9-10.5z"/></svg>@else SL @endif
        </div>
        <h1>{{ $mode === 'brigade' ? 'SafeLab fire report' : 'SafeLab AI' }}</h1>
        <p class="status" id="status" role="status" aria-live="polite">{{ $mode === 'brigade' ? 'Incoming call' : 'Ready' }}</p>
        @if($room)<p class="about">Alert #{{ $alert->id }} · {{ $room }}</p>@endif
    </section>

    <p class="live" id="live" aria-hidden="true"></p>
    <section class="log" id="log" aria-label="Call transcript">
        <p class="hint" id="hint">{{ $mode === 'brigade'
            ? 'Answer to hear where the fire is, who may be inside and what is in the room. Then ask by voice.'
            : 'Ask by voice in English, 中文 or BM. Answers come from SafeLab records.' }}</p>
    </section>
    <p class="error" id="error" role="alert" hidden></p>

    <form class="type" id="typeForm" hidden>
        <input id="typed" aria-label="Type your question" placeholder="Type a question" autocomplete="off">
        <button type="submit">Send</button>
    </form>

    <div class="controls" id="idleControls">
        @if($mode === 'brigade')
            <button type="button" class="ctl ctl--end" id="decline"><span><svg viewBox="0 0 24 24"><path d="M6.6 10.8a15.1 15.1 0 006.6 6.6l2.2-2.2a1 1 0 011-.25 11.4 11.4 0 003.6.57 1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.25 1z"/></svg></span>Decline</button>
        @endif
        <button type="button" class="ctl ctl--accept" id="start"><span><svg viewBox="0 0 24 24"><path d="M6.6 10.8a15.1 15.1 0 006.6 6.6l2.2-2.2a1 1 0 011-.25 11.4 11.4 0 003.6.57 1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.25 1z"/></svg></span><b id="startLabel">{{ $mode === 'brigade' ? 'Answer' : 'Call' }}</b></button>
    </div>
    <div class="controls" id="callControls" hidden>
        <button type="button" class="ctl" id="done" disabled><span><svg viewBox="0 0 24 24"><path d="M9 16.2l-3.5-3.6L4 14.1 9 19 20 8l-1.4-1.4z"/></svg></span>Done talking</button>
        <button type="button" class="ctl ctl--end" id="hangup"><span><svg viewBox="0 0 24 24"><path d="M6.6 10.8a15.1 15.1 0 006.6 6.6l2.2-2.2a1 1 0 011-.25 11.4 11.4 0 003.6.57 1 1 0 011 1V20a1 1 0 01-1 1A17 17 0 013 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.45.57 3.57a1 1 0 01-.25 1z"/></svg></span>End</button>
        <button type="button" class="ctl" id="keyboard" aria-pressed="false"><span><svg viewBox="0 0 24 24"><path d="M20 5H4a2 2 0 00-2 2v10a2 2 0 002 2h16a2 2 0 002-2V7a2 2 0 00-2-2zm-9 3h2v2h-2V8zm0 3h2v2h-2v-2zM8 8h2v2H8V8zm0 3h2v2H8v-2zM5 8h2v2H5V8zm0 3h2v2H5v-2zm11 5H8v-2h8v2zm0-3h-2v-2h2v2zm0-3h-2V8h2v2zm3 3h-2v-2h2v2zm0-3h-2V8h2v2z"/></svg></span>Type</button>
    </div>
    <div class="langs" id="langs" aria-label="Language you speak" @if($groq) hidden @endif>
        <button type="button" data-lang="en-MY" aria-pressed="true">English</button>
        <button type="button" data-lang="zh-CN" aria-pressed="false">中文</button>
        <button type="button" data-lang="ms-MY" aria-pressed="false">BM</button>
    </div>
@endif
</main>
@if($token)
<script>
(() => {
    const TOKEN = @json($token), MODE = @json($mode), GROQ = @json($groq), TURN_URL = @json(url('/api/call/turn'));
    const $ = (id) => document.getElementById(id);
    const els = { live: $('live'), who: $('who'), avatar: $('avatar'), status: $('status'), log: $('log'), hint: $('hint'), error: $('error'), typeForm: $('typeForm'), typed: $('typed'), idle: $('idleControls'), call: $('callControls'), done: $('done'), start: $('start'), startLabel: $('startLabel'), langs: $('langs') };
    // Voice detection (from BossBuddy's call screen): speech starts above the room's noise and ends after a short quiet.
    const SILENCE_MS = 900, MAX_MS = 15000, MIN_SPEECH_MS = 300;
    const BARGE_MIN = 0.012, BARGE_X = 2.5, BARGE_MS = 300, BARGE_GRACE_MS = 700;
    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
    let live = false, stream = null, ctx = null, recorder = null, recognition = null, player = null, stopTalking = null;
    let history = [], seconds = 0, timer = null, talkStarted = 0, interrupted = false, typing = false;
    let speechLang = 'en-MY', busy = false;
    // The call's language once the person picks one or asks for one ("讲中文", "speak English"); null follows the speaker.
    let callLang = null, lastQ = null;
    const SPEECH = { en: 'en-MY', zh: 'zh-CN', ms: 'ms-MY' };
    const tg = window.Telegram && window.Telegram.WebApp;
    if (tg && tg.initData) { try { tg.ready(); tg.expand(); } catch (e) {} } // inside Telegram: open full height, like BossBuddy
    const canRecord = () => GROQ && stream && typeof MediaRecorder !== 'undefined';
    const canRecognise = () => !GROQ && Recognition;

    const mmss = (s) => String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
    const setStatus = (text) => { els.status.textContent = text + (live ? ' · ' + mmss(seconds) : ''); els.status.dataset.text = text; };
    const showLive = (icon) => { els.live.textContent = icon; };
    function setLang(lang) {
        callLang = lang; speechLang = SPEECH[lang] || speechLang;
        els.langs.querySelectorAll('button').forEach((x) => x.setAttribute('aria-pressed', String(x.dataset.lang === speechLang)));
    }
    const showError = (text) => { els.error.textContent = text; els.error.hidden = !text; };
    function addBubble(who, text, note) {
        els.hint.hidden = true;
        const b = document.createElement('div');
        b.className = 'bubble bubble--' + who;
        b.textContent = text;
        if (note) { const s = document.createElement('small'); s.textContent = note; b.appendChild(s); }
        els.log.appendChild(b);
        els.log.scrollTop = els.log.scrollHeight;
    }
    function glow(level) { els.avatar.style.boxShadow = level ? `0 0 0 ${6 + level * 26}px color-mix(in srgb, var(--accent) 25%, transparent)` : ''; }

    function silentWavUrl() {
        const n = 800, b = new ArrayBuffer(44 + n), v = new DataView(b);
        const w = (o, s) => { for (let i = 0; i < s.length; i++) v.setUint8(o + i, s.charCodeAt(i)); };
        w(0, 'RIFF'); v.setUint32(4, 36 + n, true); w(8, 'WAVE'); w(12, 'fmt '); v.setUint32(16, 16, true);
        v.setUint16(20, 1, true); v.setUint16(22, 1, true); v.setUint32(24, 8000, true); v.setUint32(28, 16000, true);
        v.setUint16(32, 2, true); v.setUint16(34, 16, true); w(36, 'data'); v.setUint32(40, n, true);
        return URL.createObjectURL(new Blob([b], { type: 'audio/wav' }));
    }
    function pickMime() {
        if (typeof MediaRecorder === 'undefined') return '';
        for (const m of ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus']) if (MediaRecorder.isTypeSupported(m)) return m;
        return '';
    }
    function voiceLang(text) {
        if (callLang === 'zh' || /\p{Script=Han}/u.test(text)) return 'zh-CN';
        if (callLang === 'ms') return 'ms-MY';
        if (/\b(anda|orang|bilik|tingkat|kebakaran|tidak|ada)\b/i.test(text)) return 'ms-MY';
        return 'en-GB';
    }

    /** Reads text with the phone's own voice; resolves when it finishes or is talked over. */
    function speak(text) {
        return new Promise((done) => {
            const synth = window.speechSynthesis;
            if (!synth || !text) { setTimeout(done, 800); return; }
            const u = new SpeechSynthesisUtterance(text);
            u.lang = voiceLang(text);
            const same = synth.getVoices().filter((x) => x.lang.replace('_', '-').toLowerCase().startsWith(u.lang.slice(0, 2)));
            const v = same.find((x) => /natural|neural|enhanced|premium|google/i.test(x.name)) || same[0];
            if (v) u.voice = v;
            u.rate = 1.02;
            let finished = false;
            const end = () => { if (finished) return; finished = true; clearTimeout(guard); clearTimeout(noStart); stopTalking = null; done(); };
            const guard = setTimeout(end, Math.min(90000, 3000 + text.length * (/\p{Script=Han}/u.test(text) ? 280 : 80)));
            const noStart = setTimeout(() => { if (!talkStarted) end(); }, 4000); // the voice never started: do not hang
            u.onstart = () => { talkStarted = performance.now(); };
            u.onend = end; u.onerror = end;
            stopTalking = () => { try { synth.cancel(); } catch (e) {} end(); };
            synth.cancel(); synth.speak(u);
        });
    }
    /** Plays the natural-voice clips in order; false if the phone would not play the first one. */
    async function playClips(clips) {
        for (const [i, c] of clips.entries()) {
            if (!live) return true;
            const ok = await new Promise((done) => {
                const finish = (v) => { clearTimeout(guard); player.onended = null; player.onerror = null; stopTalking = null; done(v); };
                stopTalking = () => { player.pause(); finish(true); };
                const guard = setTimeout(() => finish(true), 4000 + c.length / 6);
                player.onended = () => finish(true);
                player.onerror = () => finish(false);
                player.onplaying = () => { if (!talkStarted) talkStarted = performance.now(); };
                player.src = 'data:audio/wav;base64,' + c;
                player.play().catch(() => finish(false));
            });
            if (!ok) return i > 0;
            if (interrupted) return true;
        }
        return true;
    }
    /** While the AI talks, listen for the person talking over it, then stop at once (recorded calls only). */
    function watchBargeIn() {
        if (!stream || !ctx) return () => {};
        const src = ctx.createMediaStreamSource(stream), an = ctx.createAnalyser();
        an.fftSize = 1024; src.connect(an);
        const buf = new Float32Array(an.fftSize);
        let loudMs = 0, base = 0;
        const t = setInterval(() => {
            an.getFloatTimeDomainData(buf);
            const rms = Math.sqrt(buf.reduce((x, v) => x + v * v, 0) / buf.length);
            if (!talkStarted) return;
            if (performance.now() - talkStarted <= BARGE_GRACE_MS) { base = Math.max(base, rms); return; }
            const loud = rms > Math.max(BARGE_MIN, base * BARGE_X);
            if (!loud) base = Math.max(base * 0.998, rms);
            loudMs = loud ? loudMs + 50 : 0;
            glow(Math.min(1, rms * 12));
            if (loudMs >= BARGE_MS && !interrupted) { interrupted = true; stopTalking && stopTalking(); }
        }, 50);
        return () => { clearInterval(t); src.disconnect(); };
    }

    async function send(payload) {
        busy = true;
        setStatus('Checking SafeLab…');
        showLive('…');
        els.done.disabled = true;
        let resume = null;
        const f = new FormData();
        f.append('t', TOKEN);
        if (payload.start) f.append('start', '1');
        if (payload.audio) f.append('audio', payload.audio, payload.audio.type.includes('mp4') ? 'voice.m4a' : 'voice.webm');
        if (payload.text) f.append('text', payload.text);
        if (callLang) f.append('lang', callLang);
        f.append('history', JSON.stringify(history.slice(-6)));
        let d = {}, ok = false;
        try {
            const r = await fetch(TURN_URL, { method: 'POST', body: f, headers: { Accept: 'application/json' }, cache: 'no-store' });
            d = await r.json().catch(() => ({ error: 'Something went wrong (' + r.status + ').' }));
            ok = r.ok;
            if (r.status === 401 || r.status === 403 || r.status === 404) { addBubble('ai', d.error || 'This call cannot continue.'); busy = false; hangUp(); return; }
        } catch (e) { d = { error: 'Network problem. Please try again.' }; }
        if (!live) return;
        const you = d.heard || payload.text;
        if (you) addBubble('you', you, payload.resumed ? 'asked again' : d.unclear ? 'not clear' : d.unsure ? 'not sure I heard that right' : null);
        const reply = ok ? d.reply : d.error;
        if (reply) addBubble('ai', reply);
        if (ok && you && d.reply && !d.unclear && !d.langSwitched) history.push({ role: 'user', text: you }, { role: 'assistant', text: d.speak || d.reply });
        if (ok && d.lang) setLang(d.lang);
        setStatus((MODE === 'brigade' ? 'SafeLab is reporting' : 'SafeLab is talking') + (canRecord() ? ' · talk to interrupt' : ''));
        showLive('🔊');
        interrupted = false; talkStarted = 0;
        const unwatch = canRecord() ? watchBargeIn() : () => {};
        try {
            const played = ok && Array.isArray(d.audio) && d.audio.length && await playClips(d.audio);
            if (!played && live && !interrupted) await speak(ok ? (d.speak || d.reply) : d.error);
        } finally { unwatch(); glow(0); }
        busy = false;
        if (d.hangUp) { hangUp(); return; }
        // "讲中文" / "speak English": the last question is asked again so its answer comes in the new language
        // (not when the person talked over "OK, English now": then they want to say something).
        if (ok && d.langSwitched) resume = interrupted ? null : lastQ;
        else if (ok && you && !d.unclear) lastQ = you;
        if (live && resume) { send({ text: resume, resumed: true }); return; }
        if (live) listen();
    }

    function listen() {
        if (!live) return;
        if (typing || (!canRecord() && !canRecognise())) { setStatus('Type your question'); els.typeForm.hidden = false; document.body.classList.add('typing'); showLive(''); return; }
        setStatus('Listening…');
        showLive('🎙️');
        els.done.disabled = false;
        if (canRecord()) return record();
        // No Groq key: the phone's own speech recognition.
        recognition = new Recognition();
        recognition.lang = speechLang; recognition.interimResults = false; recognition.maxAlternatives = 1;
        let said = '';
        recognition.onresult = (e) => { said = Array.from(e.results).map((r) => r[0].transcript).join(' ').trim(); };
        recognition.onerror = (e) => {
            if (e.error === 'no-speech' || e.error === 'aborted') return; // nothing said yet: listen again
            typing = true;
            document.body.classList.add('typing');
            showError(e.error === 'not-allowed' || e.error === 'service-not-allowed' ? 'The microphone is blocked here, so type instead.' : 'Voice recognition is not available on this phone, so type instead.');
        };
        recognition.onend = () => { recognition = null; if (!live || busy) return; if (said) send({ text: said }); else setTimeout(listen, 250); };
        try { recognition.start(); } catch (e) { typing = true; listen(); }
    }
    function record() {
        if (ctx.state !== 'running') ctx.resume().catch(() => {});
        const mime = pickMime();
        const rec = new MediaRecorder(stream, mime ? { mimeType: mime } : undefined);
        recorder = rec;
        const chunks = [], src = ctx.createMediaStreamSource(stream), an = ctx.createAnalyser();
        an.fftSize = 1024; src.connect(an);
        const buf = new Float32Array(an.fftSize), t0 = performance.now(), afterBarge = interrupted;
        let noise = 0.01, spokeAt = afterBarge ? t0 : 0, spokeMs = afterBarge ? MIN_SPEECH_MS : 0, quietSince = 0;
        rec.ondataavailable = (e) => { if (e.data.size) chunks.push(e.data); };
        rec.onstop = () => {
            clearInterval(meter); src.disconnect(); glow(0);
            if (!live || rec.skip) return;
            if (spokeMs < MIN_SPEECH_MS || !chunks.length) { listen(); return; }
            send({ audio: new Blob(chunks, { type: rec.mimeType || mime || 'audio/webm' }) });
        };
        const meter = setInterval(() => {
            an.getFloatTimeDomainData(buf);
            const rms = Math.sqrt(buf.reduce((a, v) => a + v * v, 0) / buf.length), now = performance.now();
            if (now - t0 < 400 && !afterBarge) noise = Math.max(noise * 0.8 + rms * 0.2, 0.004);
            const talking = rms > Math.max(0.02, noise * 3);
            glow(Math.min(1, rms * 12));
            if (talking) { if (!spokeAt) spokeAt = now; spokeMs += 100; quietSince = 0; } else if (spokeAt && !quietSince) quietSince = now;
            const finished = (spokeAt && quietSince && now - quietSince > SILENCE_MS) || (spokeAt && now - spokeAt > MAX_MS);
            if (finished && rec.state === 'recording') rec.stop();
        }, 100);
        rec.start(250);
    }

    async function start() {
        showError(''); live = true; seconds = 0; history = []; lastQ = null;
        document.body.classList.add('in-call');
        document.body.classList.toggle('typing', typing);
        els.log.querySelectorAll('.bubble, .notes-title').forEach((b) => b.remove());
        els.who.classList.remove('ringing');
        els.idle.hidden = true; els.call.hidden = false; els.hint.hidden = true;
        timer = setInterval(() => { seconds++; setStatus(els.status.dataset.text || ''); }, 1000);
        setStatus('Calling…');
        showLive('📞');
        // Phones only allow sound after a tap: unlock both the voice and the audio clips now.
        try { const u = new SpeechSynthesisUtterance(' '); u.volume = 0; window.speechSynthesis.speak(u); } catch (e) {}
        try { player = new Audio(); player.src = silentWavUrl(); player.play().catch(() => {}); } catch (e) {}
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: true, noiseSuppression: true } });
            const AC = window.AudioContext || window.webkitAudioContext;
            ctx = new AC(); await ctx.resume().catch(() => {});
            if (!GROQ) { stream.getTracks().forEach((t) => t.stop()); stream = null; } // the phone's recogniser opens the mic itself
        } catch (e) {
            stream = null;
            if (!canRecognise()) { typing = true; showError('No microphone here, so type your questions.'); }
        }
        document.body.classList.toggle('typing', typing);
        send({ start: true });
    }
    function hangUp() {
        live = false;
        clearInterval(timer);
        try { recorder && recorder.state === 'recording' && recorder.stop(); } catch (e) {}
        try { recognition && recognition.abort(); } catch (e) {}
        try { window.speechSynthesis.cancel(); } catch (e) {}
        try { player && player.pause(); } catch (e) {}
        stopTalking && stopTalking();
        stream && stream.getTracks().forEach((t) => t.stop());
        ctx && ctx.close().catch(() => {});
        stream = null; ctx = null; glow(0);
        document.body.classList.remove('in-call', 'typing');
        // The call notes: what was said, shown after hang-up like BossBuddy.
        const first = els.log.querySelector('.bubble');
        if (first) { const h = document.createElement('p'); h.className = 'notes-title'; h.textContent = 'Call notes'; els.log.insertBefore(h, first); }
        els.call.hidden = true; els.typeForm.hidden = true; els.idle.hidden = false;
        els.startLabel.textContent = 'Call again';
        els.status.textContent = 'Call ended · ' + mmss(seconds);
        const decline = $('decline'); if (decline) decline.hidden = true;
    }

    els.start.addEventListener('click', start);
    const decline = $('decline');
    if (decline) decline.addEventListener('click', () => { els.who.classList.remove('ringing'); els.status.textContent = 'Declined'; decline.hidden = true; els.startLabel.textContent = 'Call back'; });
    $('hangup').addEventListener('click', hangUp);
    els.done.addEventListener('click', () => {
        if (recorder && recorder.state === 'recording') recorder.stop();
        if (recognition) recognition.stop();
    });
    $('keyboard').addEventListener('click', (e) => {
        typing = !typing;
        document.body.classList.toggle('typing', typing);
        e.currentTarget.setAttribute('aria-pressed', String(typing));
        els.typeForm.hidden = !typing;
        if (typing) { try { recognition && recognition.abort(); } catch (x) {} els.typed.focus(); setStatus('Type your question'); }
    });
    els.typeForm.addEventListener('submit', (e) => {
        e.preventDefault();
        const text = els.typed.value.trim();
        if (!text || !live) return;
        els.typed.value = '';
        stopTalking && stopTalking();
        try { recognition && recognition.abort(); } catch (x) {}
        if (recorder && recorder.state === 'recording') { recorder.skip = true; recorder.stop(); }
        send({ text });
    });
    els.langs.querySelectorAll('button').forEach((b) => b.addEventListener('click', () => {
        setLang({ 'en-MY': 'en', 'zh-CN': 'zh', 'ms-MY': 'ms' }[b.dataset.lang]);
    }));
    window.speechSynthesis && window.speechSynthesis.getVoices();
})();
</script>
@endif
</body>
</html>
