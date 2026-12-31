/* What a version says beside its own steps, and against the version before it. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { besideItsSteps, linesAgainst, stepsAgainst, wayOf } from './written.js';

const step = (text, over = {}) => ({ text, is_must: true, activity: null, ...over });

test('a text that is its steps with a number before each is not said again, and one that says more is', () => {
    const steps = [step('Open it.'), step('Read it.')];
    assert.deepEqual(besideItsSteps({ summary: 'Open it.', text: '1. Open it.\n٢. Read it.', steps }), { summary: null, text: null });
    assert.deepEqual(besideItsSteps({ summary: 'In short.', text: '1. Open it.\n2. Read it.\nAnd close it.', steps }), { summary: 'In short.', text: '1. Open it.\n2. Read it.\nAnd close it.' });
    assert.deepEqual(besideItsSteps({ summary: null, text: 'Seven days, never later.', steps: [] }), { summary: null, text: 'Seven days, never later.' });
});

test('steps are new, changed or left out, and without a version in force they are none of it', () => {
    const rows = stepsAgainst([step('a'), step('b', { is_must: 'no' }), step('c')], [step('a'), step('b'), step('d')], ['activity', 'is_must']);
    assert.deepEqual(rows.map(({ step: { text }, how }) => [text, how]), [['a', null], ['b', 'other'], ['c', 'new'], ['d', 'gone']]);
    assert.deepEqual(stepsAgainst([step('a')], null, []).map(({ how }) => how), [null]);
});

test('of two texts only the lines that differ are told', () => {
    assert.deepEqual(linesAgainst('one\ntwo', 'one\nthree'), { come: ['two'], gone: ['three'] });
    assert.deepEqual(linesAgainst(null, null), { come: [], gone: [] });
});

test('what the cases say stands at its step, and what no step is about comes back beside them', () => {
    const followed = { is_known: true, cases: 4, not_measured: ['b', 'old'], steps: [{ activity: 'x', how: 'skipped', count: 1 }, { activity: 'gone', how: 'skipped', count: 2 }] };
    const way = wayOf([step('a', { activity: 'x' }), step('b')], followed);
    assert.deepEqual(way.steps.map(({ around, isMeasured }) => [around, isMeasured]), [[0.25, true], [0, false]]);
    assert.deepEqual(way.elsewhere.map(({ activity }) => activity), ['gone']);
    assert.deepEqual(way.unmeasured, ['old']);
    assert.deepEqual(wayOf([step('a', { activity: 'x' })], null).steps.map(({ told, isMeasured }) => [told.length, isMeasured]), [[0, false]]);
});
