// Spoken alerts: when a new alert pops up, the browser reads it out in English, Chinese and Malay so everyone in the
// room hears it, not only whoever is looking at the screen. Uses the browser's own speech, so nothing is sent anywhere.

export const VOICE_STORAGE_KEY = 'smartlab.voiceAlerts';

const SENTENCES = {
    'Flame Detected': { en: 'Fire detected in {room}.', zh: '{room} 检测到火焰。', ms: 'Api dikesan di {room}.' },
    'High Temperature': { en: 'High temperature in {room}.', zh: '{room} 温度过高。', ms: 'Suhu tinggi di {room}.' },
    'High Smoke Level': { en: 'Smoke detected in {room}.', zh: '{room} 检测到烟雾。', ms: 'Asap dikesan di {room}.' },
    'Rapid Temperature Rise': { en: 'Warning. Temperature rising fast in {room}.', zh: '警告，{room} 温度快速上升。', ms: 'Amaran. Suhu meningkat dengan cepat di {room}.' },
    'Smoke Rising': { en: 'Warning. Smoke rising in {room}.', zh: '警告，{room} 烟雾正在增加。', ms: 'Amaran. Asap semakin meningkat di {room}.' },
};
const FALLBACK = { en: '{type} alert in {room}.', zh: '{room} 发生警报：{type}。', ms: 'Amaran {type} di {room}.' };
const TEST = { en: 'Spoken alerts are on.', zh: '语音警报已开启。', ms: 'Amaran suara dihidupkan.' };

// Malay voices are rare in browsers; Indonesian reads Malay text closely enough to be understood.
export const LANGUAGES = [
    { key: 'en', tags: ['en-GB', 'en-US', 'en'] },
    { key: 'zh', tags: ['zh-CN', 'zh-SG', 'zh-TW', 'zh-HK', 'zh', 'cmn'] },
    { key: 'ms', tags: ['ms-MY', 'ms', 'id-ID', 'id'] },
];

/** The three sentences for one alert, English first. Offline sensors are not read out: nothing is burning. */
export const announcementFor = ({ type, room }) => {
    if (type === 'Sensor Offline') return [];
    const sentences = SENTENCES[type] ?? FALLBACK;
    return LANGUAGES.map(({ key }) => ({ lang: key, text: sentences[key].replace('{room}', room || 'an unknown room').replace('{type}', type) }));
};

export const testAnnouncement = () => LANGUAGES.map(({ key }) => ({ lang: key, text: TEST[key] }));

/** The best installed voice for a language, or null when the browser has none for it. */
export const pickVoice = (voices, key) => {
    const { tags } = LANGUAGES.find((language) => language.key === key);
    const normalise = (tag) => tag.toLowerCase().replace('_', '-');
    for (const tag of tags) {
        const wanted = normalise(tag);
        const match = voices.find((voice) => normalise(voice.lang) === wanted) ?? voices.find((voice) => normalise(voice.lang).startsWith(`${wanted}-`));
        if (match) return match;
    }
    return null;
};

const voicesOn = () => {
    try { return window.localStorage.getItem(VOICE_STORAGE_KEY) !== 'off'; } catch { return true; }
};

const speak = (lines) => {
    const synth = window.speechSynthesis;
    if (!synth || !voicesOn()) return;
    const voices = synth.getVoices();
    lines.forEach(({ lang, text }) => {
        const voice = pickVoice(voices, lang);
        // Voices load late in some browsers; with none listed yet, let the browser choose by language.
        if (!voice && voices.length) return;
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = voice?.lang ?? LANGUAGES.find((language) => language.key === lang).tags[0];
        if (voice) utterance.voice = voice;
        utterance.rate = 0.95;
        synth.speak(utterance);
    });
};

export const announceAlerts = (alerts = []) => alerts.forEach((alert) => speak(announcementFor(alert)));

/**
 * iPhones stay silent until something was spoken from a tap on this page, and lock again after the page was in the
 * background. The first tap anywhere says nothing out loud but lets the next alert be heard.
 */
export const unlockSpeechOnTap = () => {
    let unlocked = false;
    document.addEventListener('click', () => {
        const synth = window.speechSynthesis;
        if (unlocked || !synth || !voicesOn()) return;
        unlocked = true;
        // Speech left paused by the background would hold back everything after it.
        synth.resume();
        if (synth.speaking) return;
        const silent = new SpeechSynthesisUtterance(' ');
        silent.volume = 0;
        synth.speak(silent);
    }, { capture: true });
    document.addEventListener('visibilitychange', () => { if (!document.hidden) unlocked = false; });
};

export const syncVoiceToggles = () => {
    const on = voicesOn();
    const label = on ? 'Turn off spoken alerts' : 'Turn on spoken alerts';
    document.querySelectorAll('[data-voice-toggle]').forEach((button) => {
        button.setAttribute('aria-pressed', String(on));
        button.setAttribute('aria-label', label);
        button.title = label;
        button.hidden = !window.speechSynthesis;
    });
};

export const initializeVoiceAlerts = () => {
    unlockSpeechOnTap();
    document.addEventListener('click', (event) => {
        if (!event.target.closest('[data-voice-toggle]')) return;
        const next = voicesOn() ? 'off' : 'on';
        try { window.localStorage.setItem(VOICE_STORAGE_KEY, next); } catch { /* storage unavailable */ }
        window.speechSynthesis?.cancel();
        syncVoiceToggles();
        // Turning it on plays a short sample, which also lets the browser speak later without another click.
        if (next === 'on') speak(testAnnouncement());
    });
    // Chrome only starts loading its voices on the first request for them.
    window.speechSynthesis?.getVoices();
    syncVoiceToggles();
};
