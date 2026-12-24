/* What is asked for when a guardian is to look for something else: only what differs from what holds, and an empty box is the usual limit. */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};
const { lookingBody, lookingHeld, watchingBody } = await import('./guardForms.js');
const { stepOf, stepsOf, stoppedAt } = await import('./guard.js');

const settings = {
    sensitivity: 'normal', look_back_days: 30, horizon_days: 90, left_out: [], weekday: 0, told_to: [2],
    questions: [{ key: 'a', limits: [{ key: 'percent', value: '15', usual: '10', is_set_here: true }, { key: 'steps', value: '3', usual: '3', is_set_here: false }] }],
};

test('limits that nobody touched are not sent, and a new one goes with those that were set before', () => {
    const held = lookingHeld(settings);
    assert.deepEqual(held['a.percent'], '15');
    assert.equal('a.steps' in held, false);
    assert.deepEqual(lookingBody({ ...held, sensitivity: 'keen', because: 'why' }, settings), { sensitivity: 'keen', because: 'why' });
    assert.deepEqual(lookingBody({ ...held, 'a.steps': '4', because: 'why' }, settings), { limits: { a: { percent: '15', steps: '4' } }, because: 'why' });
});

test('a limit whose box was emptied goes back to the usual one', () => {
    assert.deepEqual(lookingBody({ ...lookingHeld(settings), 'a.percent': null, because: 'why' }, settings), { limits: {}, because: 'why' });
});

test('how it watches is sent as what changed, and people who were taken away as none', () => {
    assert.deepEqual(watchingBody({ weekday: '0', told_to: [], because: 'why' }, settings), { told_to: [], because: 'why' });
});

test('an incident stands at the work that goes on, and at its result once none does', () => {
    const at = (...states) => stepOf({ remedies: states.map((state) => ({ state })) });
    assert.deepEqual([at('offered'), at('measured', 'waiting'), at('measured', 'refused'), at('underway', 'waiting')], ['diagnose', 'approve', 'learn', 'work']);
});

test('light work waits for nobody, and what was refused or dropped stands where it stopped', () => {
    assert.deepEqual(stepsOf({ needs_approval: false }), ['underway', 'done', 'measured']);
    assert.equal(stoppedAt({ state: 'refused', needs_approval: true }), 'waiting');
    assert.equal(stoppedAt({ state: 'dropped', needs_approval: true, started_on: '2026-07-01' }), 'underway');
    assert.equal(stoppedAt({ state: 'measured' }), null);
});
