import test from 'node:test';
import assert from 'node:assert/strict';
import { fitWithin } from '../door-scanner.js';

test('a big photo is shrunk with its shape kept, and a small one is left alone', () => {
    assert.deepEqual(fitWithin(4000, 3000, 800), [800, 600]);
    assert.deepEqual(fitWithin(3000, 4000, 800), [600, 800]);
    assert.deepEqual(fitWithin(320, 240, 800), [320, 240]);
    assert.deepEqual(fitWithin(10000, 1, 800), [800, 1]);
});
