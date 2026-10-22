import assert from 'node:assert/strict';
import test from 'node:test';
import { detectRoomContours } from '../floor-plan-contour-detector.js';

function image(width = 48, height = 28) {
    return { width, height, data: new Uint8ClampedArray(width * height * 4).fill(255) };
}

function pixel(source, x, y, value = 0) {
    const index = (y * source.width + x) * 4;
    source.data[index] = value;
    source.data[index + 1] = value;
    source.data[index + 2] = value;
    source.data[index + 3] = 255;
}

function line(source, x1, y1, x2, y2, thickness = 2) {
    for (let y = Math.min(y1, y2); y <= Math.max(y1, y2); y += 1) {
        for (let x = Math.min(x1, x2); x <= Math.max(x1, x2); x += 1) {
            for (let offset = 0; offset < thickness; offset += 1) {
                pixel(source, Math.min(source.width - 1, x + offset), Math.min(source.height - 1, y + offset));
            }
        }
    }
}

function room(source, left, top, right, bottom) {
    line(source, left, top, right, top);
    line(source, left, bottom, right, bottom);
    line(source, left, top, left, bottom);
    line(source, right, top, right, bottom);
}

test('detects two stable closed room proposals with normalized polygons', () => {
    const source = image();
    room(source, 3, 3, 22, 22);
    room(source, 25, 3, 44, 22);

    const proposals = detectRoomContours(source, { threshold: 180, minAreaRatio: 0.05 });

    assert.equal(proposals.length, 2);
    assert.ok(proposals[0].confidence >= 0.8);
    assert.deepEqual(proposals.map((proposal) => proposal.id), ['room-1', 'room-2']);
    for (const proposal of proposals) {
        assert.ok(proposal.polygon.length >= 4);
        assert.ok(proposal.polygon.flat().every((value) => value >= 0 && value <= 1));
    }
});

test('filters small enclosed noise using minAreaRatio', () => {
    const source = image();
    room(source, 3, 3, 22, 22);
    room(source, 25, 3, 44, 22);
    room(source, 1, 24, 4, 27, 1);

    assert.equal(detectRoomContours(source, { threshold: 180, minAreaRatio: 0.05 }).length, 2);
});

test('does not propose a room when its wall is open', () => {
    const source = image(28, 28);
    room(source, 3, 3, 24, 24);
    for (let y = 10; y <= 17; y += 1) {
        for (let x = 3; x <= 5; x += 1) pixel(source, x, y, 255);
    }

    assert.deepEqual(detectRoomContours(source, { threshold: 180, minAreaRatio: 0.08 }), []);
});

test('bridges wall-sized door gaps while preserving two room proposals', () => {
    const source = image(120, 72);
    room(source, 6, 6, 58, 58, 3);
    room(source, 61, 6, 114, 58, 3);
    for (const [left, right] of [[22, 28], [82, 88]]) {
        for (let y = 58; y <= 61; y += 1) {
            for (let x = left; x <= right; x += 1) pixel(source, x, y, 255);
        }
    }

    const proposals = detectRoomContours(source, { threshold: 180, minAreaRatio: 0.08 });

    assert.equal(proposals.length, 2);
});

test('processes the competition demo dimensions with exactly two proposals under two seconds', () => {
    const source = image(1600, 900);
    room(source, 100, 120, 780, 760, 8);
    room(source, 800, 120, 1490, 760, 8);
    const startedAt = performance.now();

    const proposals = detectRoomContours(source, { threshold: 180, minAreaRatio: 0.05 });

    assert.equal(proposals.length, 2);
    assert.ok(performance.now() - startedAt < 2000);
});
