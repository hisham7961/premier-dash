import test from 'node:test';
import assert from 'node:assert/strict';

// The list is joined by a module that reads the window for its time zone when it loads.
globalThis.window = {};

const { companiesHeld } = await import('./companiesHeld.js');

const tn = (key, count) => `${key}:${count}`;

test('those the reader holds are named and the others are counted', () => {
    const told = companiesHeld({ companies: [{ id: 1, name: 'First Trading' }], other_companies: 2 }, tn, 'en');

    assert.match(told, /First Trading/);
    assert.match(told, /permissions\.otherCompanies:2/);
});

test('nothing is said where nothing is opened', () => {
    assert.equal(companiesHeld({ companies: [], other_companies: 0 }, tn, 'en'), '');
});
