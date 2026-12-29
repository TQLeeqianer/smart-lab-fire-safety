import test from 'node:test';
import assert from 'node:assert/strict';

import {
    analyseCoverage,
    fireNotes,
    metresBetween,
    nearestExtinguisher,
    planEvacuation,
    predictSpread,
    rankByDistance,
    spreadSpeed,
    formatSeconds,
} from '../room-safety.js';

const square = [[0, 0], [1, 0], [1, 1], [0, 1]];

test('distances use the 10 m room scale', () => {
    assert.equal(metresBetween([0, 0], [0.3, 0.4]), 5);
});

test('one sensor in a corner leaves blind spots and suggests a spot that watches the unwatched item', () => {
    const result = analyseCoverage({
        polygon: square,
        sensors: [{ id: 1, position: [0.1, 0.1] }],
        assets: [{ id: 1, name: 'Near', position: [0.2, 0.2] }, { id: 2, name: 'Far', position: [0.9, 0.9] }],
    });

    assert.ok(result.ratio > 0.05 && result.ratio < 0.3, `ratio ${result.ratio}`);
    assert.deepEqual(result.unwatchedAssets.map((asset) => asset.name), ['Far']);
    assert.ok(metresBetween(result.suggestion, [0.9, 0.9]) <= result.reachMetres);
});

test('offline sensors do not count as watching', () => {
    const result = analyseCoverage({ polygon: square, sensors: [{ id: 1, position: [0.5, 0.5], online: false }], assets: [] });

    assert.equal(result.ratio, 0);
    assert.equal(result.workingSensors, 0);
    assert.equal(result.offlineSensors, 1);
});

test('items are ranked by distance into 1, 3 and 5 m bands', () => {
    const ranked = rankByDistance([0.5, 0.5], [
        { name: 'Outside', position: [0.5, 1.2] },
        { name: 'Touching', position: [0.55, 0.5] },
        { name: 'Near', position: [0.5, 0.75] },
        { name: 'Watch', position: [0.5, 0.92] },
    ]);

    assert.deepEqual(ranked.map((item) => [item.asset.name, item.metres, item.band]), [
        ['Touching', 0.5, 1],
        ['Near', 2.5, 3],
        ['Watch', 4.2, 5],
        ['Outside', 7, null],
    ]);
});

test('the route avoids the fire and picks the exit with the shorter safe walk', () => {
    const result = planEvacuation({
        polygon: square,
        source: [0.3, 0.5],
        exits: [{ label: 'West', position: [0, 0.5] }, { label: 'East', position: [1, 0.5] }],
    });

    assert.equal(result.reason, null);
    assert.ok(result.path.length >= 2);
    assert.equal(result.exit.label, 'West');
    assert.deepEqual(result.path.at(-1), [0, 0.5]);
    assert.ok(result.path.every((point) => metresBetween(point, [0.3, 0.5]) > 1.4), 'route keeps out of the fire');
    assert.ok(result.metres > 0);
});

test('an exit inside the fire zone is blocked and the other one is used', () => {
    const result = planEvacuation({
        polygon: square,
        source: [0.05, 0.5],
        exits: [{ label: 'West', position: [0, 0.5] }, { label: 'East', position: [1, 0.5] }],
    });

    assert.equal(result.exit.label, 'East');
    assert.deepEqual(result.blockedExits.map((exit) => exit.label), ['West']);
});

test('no exit and every exit blocked are reported', () => {
    assert.equal(planEvacuation({ polygon: square, source: [0.5, 0.5], exits: [] }).reason, 'no-exit');
    assert.equal(planEvacuation({ polygon: square, source: [0.02, 0.5], exits: [{ label: 'West', position: [0, 0.5] }] }).reason, 'all-blocked');
});

test('the nearest extinguisher skips ones too close to the fire', () => {
    const result = nearestExtinguisher({
        source: [0.5, 0.5],
        extinguishers: [{ name: 'Beside fire', position: [0.55, 0.5] }, { name: 'By door', position: [0.9, 0.5] }],
    });

    assert.equal(result.reason, null);
    assert.equal(result.nearest.asset.name, 'By door');
    assert.equal(result.nearest.metres, 4);
    assert.deepEqual(result.tooClose.map((item) => item.asset.name), ['Beside fire']);
    assert.equal(nearestExtinguisher({ source: [0.5, 0.5], extinguishers: [] }).reason, 'none');
    assert.equal(nearestExtinguisher({ source: [0, 0], extinguishers: [{ name: 'Far', position: [1.2, 1] }], maxMetres: 15 }).reason, 'too-far');
});

test('a steeper climb or a flame makes the fire spread faster, up to three times', () => {
    assert.equal(spreadSpeed(), 0.02);
    assert.equal(spreadSpeed({ risePerMinute: 16 }), 0.04);
    assert.equal(spreadSpeed({ risePerMinute: 100 }), 0.06);
    assert.ok(spreadSpeed({ flame: true }) > spreadSpeed());
    assert.equal(formatSeconds(80), '1 min 20 s');
    assert.equal(formatSeconds(180), '3 min');
});

test('fire reaches flammable items sooner than plain ones the same distance away', () => {
    const spread = predictSpread({
        polygon: square,
        source: [0.5, 0.5],
        assets: [
            { name: 'Solvent', category: 'Chemical', risk: 'High', position: [0.5, 0.25] },
            { name: 'Bin', category: 'General', risk: 'Low', position: [0.5, 0.75] },
            { name: 'Extinguisher', category: 'Safety Equipment', risk: 'Low', position: [0.9, 0.9] },
        ],
    });

    assert.deepEqual(spread.items.map((item) => item.asset.name), ['Solvent', 'Bin']);
    assert.ok(spread.items[0].seconds < spread.items[1].seconds * 0.85, JSON.stringify(spread.items.map((item) => item.seconds)));
    assert.ok(spread.squareMetres(60) > spread.squareMetres(30));
    assert.equal(spread.squareMetres(0), 0.0625);
});

test('as the fire grows the nearer exit is cut off and the way out switches to the far one', () => {
    const exits = [{ label: 'Near door', position: [0.5, 0.05] }, { label: 'Far door', position: [0.5, 0.95] }];
    const source = [0.5, 0.35];
    const spread = predictSpread({ polygon: square, source, exits });

    assert.equal(planEvacuation({ polygon: square, source, exits }).exit.label, 'Near door');
    assert.deepEqual(spread.exits.map((item) => item.exit.label), ['Near door', 'Far door']);
    const cutOff = spread.exits[0].seconds;
    const later = planEvacuation({ polygon: square, source, exits, fire: spread.burning(cutOff) });
    assert.equal(later.exit.label, 'Far door');
    assert.deepEqual(later.blockedExits.map((exit) => exit.label), ['Near door']);
});

test('the 3D room says what must not be used on a fire there', () => {
    const notes = fireNotes({ headline: 'Do not use water', use: 'CO2 or dry powder (ABC)', avoid: [{ what: 'Water', why: 'it spreads burning liquid (Acetone Stock)' }, { what: 'Foam', why: 'it is mostly water' }] });
    assert.equal(notes.title, 'Do not use water or foam on a fire here');
    assert.deepEqual(notes.items[0], { text: 'No water: it spreads burning liquid (Acetone Stock).', tone: 'danger' });
    assert.equal(notes.use, 'Use instead: CO2 or dry powder (ABC).');
    assert.equal(notes.short.text, 'Do not use water or foam. Use instead: CO2 or dry powder (ABC).');
    assert.equal(fireNotes({ headline: 'Water is safe for what is here', use: 'Water, foam or dry powder', avoid: [] }).title, 'Water is safe for what is here');
    assert.equal(fireNotes({ headline: 'x', use: 'Class D powder', avoid: [{ what: 'Water, foam or CO2', why: 'y' }] }).title, 'Do not use water, foam or CO2 on a fire here');
    assert.equal(fireNotes(undefined).title, null);
});
