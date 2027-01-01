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

test('a bar that is wider folded than open is opened again once, and does not go on without end', () => {
    const room = foldAtWidth();
    room.fold(62);
    assert.equal(room.hasRoom(114), true);

    room.fold(62);
    assert.equal(room.hasRoom(114), false);
    assert.equal(room.hasRoom(114), false);
    assert.equal(room.hasRoom(400), true);
});

test('a bar that folded while its place was still growing opens once the place has its width', () => {
    const room = foldAtWidth();
    room.fold(713);
    assert.equal(room.hasRoom(1159), true);
});

test('with something else in it the bar is tried anew at the same width, and once alone', () => {
    const room = foldAtWidth();
    room.fold(900, 'five stages');
    assert.equal(room.hasRoom(900, 'five stages'), false);
    assert.equal(room.hasRoom(900, 'one stage'), true);

    room.fold(900, 'one stage');
    assert.equal(room.hasRoom(900, 'one stage'), false);
    assert.equal(room.hasRoom(900, 'five stages'), false);
});

test('a bar that holds something else folded than open comes to rest as well', () => {
    const room = foldAtWidth();
    room.fold(700, 'a menu of stages');
    assert.equal(room.hasRoom(760, 'every stage'), true);

    room.fold(700, 'a menu of stages');
    assert.equal(room.hasRoom(760, 'every stage'), false);
});

test('what was opened again and stood is opened again after something wider stood there for a while', () => {
    const room = foldAtWidth();
    room.fold(908, 'five fields');
    assert.equal(room.hasRoom(908, 'four fields'), true);
    room.stood();

    room.fold(908, 'five fields');
    assert.equal(room.hasRoom(908, 'five fields'), false);
    assert.equal(room.hasRoom(908, 'four fields'), true);
});
