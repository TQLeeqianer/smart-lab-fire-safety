import test from 'node:test';
import assert from 'node:assert/strict';

import { INITIAL_CONNECTION, bannerFor, formatDowntime, nextConnection } from '../connection-watch.js';

const run = (events, start = INITIAL_CONNECTION) => events.reduce((state, [event, at]) => nextConnection(state, event, at), start);

test('one failed check is ignored, two in a row show the banner', () => {
    const once = run([['fail', 1000]]);
    assert.equal(once.status, 'up');
    assert.equal(bannerFor(once, 1000), null);

    assert.equal(run([['fail', 1000], ['ok', 2000], ['fail', 3000]]).status, 'up');

    const down = run([['fail', 1000], ['fail', 6000]]);
    assert.equal(down.status, 'down');
    assert.equal(down.downSince, 6000);
    const banner = bannerFor(down, 81000);
    assert.equal(banner.title, 'Cannot reach the SafeLab server');
    assert.match(banner.text, /New alerts will not show/);
    assert.match(banner.text, /Lost 1 min 15 s ago/);
    assert.equal(banner.action, 'retry');
});

test('the browser going offline shows the banner at once and says so', () => {
    const offline = run([['offline', 500]]);
    assert.equal(offline.status, 'down');
    assert.equal(bannerFor(offline, 500).title, 'This computer is offline');
    assert.equal(bannerFor(run([['online', 900]], offline), 900).title, 'Cannot reach the SafeLab server');
});

test('coming back says so, offers a reload after a long gap, then clears', () => {
    const shortGap = run([['fail', 0], ['fail', 5000], ['ok', 15000]]);
    assert.equal(shortGap.status, 'back');
    assert.deepEqual(bannerFor(shortGap, 15000), { tone: 'success', title: 'Connected again', text: 'Alerts are updating again.', action: null });
    // Livewire's next poll succeeding keeps the notice up until it settles.
    assert.equal(run([['ok', 20000]], shortGap).status, 'back');
    assert.equal(run([['settled', 21000]], shortGap).status, 'up');

    const longGap = run([['fail', 0], ['fail', 5000], ['ok', 125000]]);
    assert.equal(bannerFor(longGap, 125000).action, 'reload');
});

test('a signed-out session stays until the page is reloaded', () => {
    const signedOut = run([['signed-out', 0], ['ok', 1000], ['fail', 2000], ['fail', 3000]]);
    assert.equal(signedOut.status, 'signed-out');
    assert.equal(bannerFor(signedOut, 3000).action, 'sign-in');
});

test('downtime reads in seconds, minutes and hours', () => {
    assert.equal(formatDowntime(4400), '4 s');
    assert.equal(formatDowntime(120000), '2 min');
    assert.equal(formatDowntime(125000), '2 min 5 s');
    assert.equal(formatDowntime(3600000 + 600000), '1 h 10 min');
});
