import assert from 'node:assert/strict';
import { test } from 'node:test';

// What writes a day reads `window` for the time zone as it loads.
globalThis.window = {};
const { branchesOf } = await import('./colleagues.js');

const one = (id, manager = null) => ({ id, person: { id: 30 + id }, manager: manager === null ? null : { id: 30 + manager } });
const told = (branches) => branches.map(({ one: { id }, team }) => (team.length > 0 ? [id, told(team)] : id));

test('colleagues stand under whoever they work for, and whoever leads somebody comes first', () => {
    assert.deepEqual(told(branchesOf([one(4), one(1), one(2, 1), one(3, 2), one(5, 1)])), [[1, [[2, [3]], 5]], 4]);
});

test('a manager who is not of the office begins nothing, and two who name each other stand once', () => {
    assert.deepEqual(told(branchesOf([one(1, 9), one(2)])), [1, 2]);
    assert.deepEqual(told(branchesOf([one(1, 2), one(2, 1), one(3, 3)])), [[1, [2]], 3]);
});
