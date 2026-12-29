import test from 'node:test';
import assert from 'node:assert/strict';

import { announcementFor, pickVoice, testAnnouncement, unlockSpeechOnTap } from '../voice-alerts.js';

test('an alert is read out in English, Chinese and Malay with the room name', () => {
    assert.deepEqual(announcementFor({ type: 'Flame Detected', room: 'Chemical Room' }), [
        { lang: 'en', text: 'Fire detected in Chemical Room.' },
        { lang: 'zh', text: 'Chemical Room 检测到火焰。' },
        { lang: 'ms', text: 'Api dikesan di Chemical Room.' },
    ]);
    assert.equal(announcementFor({ type: 'Smoke Rising', room: 'Lab 2' })[0].text, 'Warning. Smoke rising in Lab 2.');
    assert.equal(announcementFor({ type: 'Gas Leak', room: null })[2].text, 'Amaran Gas Leak di an unknown room.');
    assert.deepEqual(announcementFor({ type: 'Sensor Offline', room: 'Lab 2' }), []);
    assert.equal(testAnnouncement().length, 3);
});

test('voices are matched by language, with Indonesian standing in for Malay', () => {
    const voices = [{ name: 'English', lang: 'en-US' }, { name: 'Mandarin', lang: 'zh_TW' }, { name: 'Indonesian', lang: 'id-ID' }];

    assert.equal(pickVoice(voices, 'en').name, 'English');
    assert.equal(pickVoice(voices, 'zh').name, 'Mandarin');
    assert.equal(pickVoice(voices, 'ms').name, 'Indonesian');
    assert.equal(pickVoice([{ name: 'Malay', lang: 'ms-MY' }, ...voices], 'ms').name, 'Malay');
    assert.equal(pickVoice([{ name: 'English', lang: 'en-GB' }], 'zh'), null);
});

test('the first tap lets the phone speak later, and again after the page was in the background', () => {
    const listeners = {};
    const spoken = [];
    globalThis.document = { hidden: false, addEventListener: (name, run) => { listeners[name] = run; } };
    globalThis.window = {
        localStorage: { getItem: () => null },
        speechSynthesis: { speaking: false, resume() {}, speak: (line) => spoken.push(line) },
    };
    globalThis.SpeechSynthesisUtterance = class { constructor(text) { this.text = text; } };
    unlockSpeechOnTap();

    listeners.click();
    listeners.click();
    assert.equal(spoken.length, 1);
    assert.equal(spoken[0].volume, 0);
    document.hidden = true; listeners.visibilitychange();
    listeners.click();
    assert.equal(spoken.length, 1);
    document.hidden = false; listeners.visibilitychange();
    listeners.click();
    assert.equal(spoken.length, 2);

    delete globalThis.document; delete globalThis.window; delete globalThis.SpeechSynthesisUtterance;
});
