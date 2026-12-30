import test from 'node:test';
import assert from 'node:assert/strict';
import { onSignal } from './signal.js';

test('a step stands on lime for whoever takes it, and on graphite for whoever only reads of it', () => {
    assert.deepEqual(onSignal(true), { rank: 'signal' });
    assert.deepEqual(onSignal(false), { hue: 'graphite' });
    assert.deepEqual(onSignal(undefined), { hue: 'graphite' });
});
