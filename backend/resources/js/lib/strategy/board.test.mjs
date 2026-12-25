/*
 * What the pages of the board share, by itself.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

// The addresses of the application read where they stand when they are loaded.
globalThis.window ??= { location: { origin: 'https://app.example.test', pathname: '/' }, localStorage: { getItem: () => null, setItem: () => {} } };
const { saidToTheReader } = await import('./board.js');

test('leaving things as they are is said in the language of whoever reads, and a name somebody gave stays', () => {
    const kept = { options: [{ key: 'nothing', name: 'Leave things as they are', points: '50' }, { key: 'nothing', name: 'Wait a year' }, { key: 'a', name: 'Leave things as they are' }], best: null };
    assert.deepEqual(saidToTheReader(kept, 'إبقاء الأمور كما هي').options.map(({ name }) => name), ['إبقاء الأمور كما هي', 'Wait a year', 'Leave things as they are']);
    assert.equal(kept.options[0].name, 'Leave things as they are');
});
