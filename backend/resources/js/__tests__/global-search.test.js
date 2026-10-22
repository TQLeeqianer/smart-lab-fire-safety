import test from 'node:test';
import assert from 'node:assert/strict';

import { flatten, highlight, isOpenShortcut, moveSelection } from '../global-search.js';

test('Ctrl+K, Cmd+K and / open the search, but / typed in a field does not', () => {
    assert.equal(isOpenShortcut({ key: 'k', ctrlKey: true }), true);
    assert.equal(isOpenShortcut({ key: 'K', metaKey: true }), true);
    assert.equal(isOpenShortcut({ key: 'k' }), false);
    assert.equal(isOpenShortcut({ key: 'k', ctrlKey: true, shiftKey: true }), false);
    assert.equal(isOpenShortcut({ key: '/', target: { tagName: 'BODY' } }), true);
    assert.equal(isOpenShortcut({ key: '/', target: { tagName: 'INPUT' } }), false);
    assert.equal(isOpenShortcut({ key: '/', target: { tagName: 'DIV', isContentEditable: true } }), false);
});

test('the arrow keys wrap round the list', () => {
    assert.equal(moveSelection(0, 1, 3), 1);
    assert.equal(moveSelection(2, 1, 3), 0);
    assert.equal(moveSelection(0, -1, 3), 2);
    assert.equal(moveSelection(-1, 1, 0), -1);
});

test('typed words are marked in the label, whatever their case', () => {
    assert.deepEqual(highlight('Chemistry Lab', 'lab chem'), [
        { text: 'Chem', match: true }, { text: 'istry ', match: false }, { text: 'Lab', match: true },
    ]);
    assert.deepEqual(highlight('Acetone', ''), [{ text: 'Acetone', match: false }]);
    assert.equal(highlight('NODE-001', 'zz').length, 1);
});

test('results are read in group order for the arrow keys', () => {
    const rows = flatten([{ label: 'Rooms', items: [{ label: 'Lab 1' }, { label: 'Lab 2' }] }, { label: 'Help', items: [{ label: 'Handle an alert' }] }]);
    assert.deepEqual(rows.map((row) => `${row.group}: ${row.label}`), ['Rooms: Lab 1', 'Rooms: Lab 2', 'Help: Handle an alert']);
});
