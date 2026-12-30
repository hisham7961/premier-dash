import assert from 'node:assert/strict';
import test from 'node:test';
import { foldAtWidth } from './foldAtWidth.js';

test('a bar unfolds once there is more room than where it folded', () => {
    const room = foldAtWidth();
    room.fold(600);
    assert.equal(room.hasRoom(600), false);
    assert.equal(room.hasRoom(580), false);
    assert.equal(room.hasRoom(601), true);
});

test('a bar that is wider folded than open stays folded, and does not go on without end', () => {
    const room = foldAtWidth();
    room.fold(62);
    assert.equal(room.hasRoom(114), false);
    assert.equal(room.hasRoom(114), false);
    assert.equal(room.hasRoom(400), true);
});
