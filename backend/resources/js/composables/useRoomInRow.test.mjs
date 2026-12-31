import assert from 'node:assert/strict';
import { test } from 'node:test';
import { fitsBeside, LEAST } from './useRoomInRow.js';

test('one act stands beside the one choice of a page in a small window', () => {
    assert.equal(fitsBeside([145], [209], 390), true);
    assert.equal(fitsBeside([145], [], 390), true);
});

test('what has no room beside it, or meets two choices, stays where the page has it', () => {
    assert.equal(fitsBeside([160, 110], [209], 390), false);
    assert.equal(fitsBeside([170], [209], 390), false);
    assert.equal(fitsBeside([100], [60, 60], 390), false);
});

test('a page with nothing to do asks for no room', () => assert.equal(fitsBeside([], [209], 390), false));

test('the mark of the kept views takes its room and is no second choice', () => {
    assert.equal(fitsBeside([124], [LEAST], 390, [44]), true);
    assert.equal(fitsBeside([124], [209], 390, [44]), false);
    assert.equal(fitsBeside([124], [LEAST, LEAST], 390, [44]), false);
});
