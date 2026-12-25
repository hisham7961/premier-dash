/* What a plan is told by: its columns, how a step stands, the box of a question, and what goes back to the server. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { andKnown, answerTo, changeFrom, graphOf, isUnderWay, questionFields, standsAt, waitsFor } from './plans.js';
import { asks, became, project, steps, versionOf } from '../../testing/workforceChief.mjs';

test('a step stands in the column it begins in, and one that is tied to none stands beside them', () => {
    const { columns, edges, alone } = graphOf(steps());
    assert.deepEqual(columns.map(({ nodes }) => nodes.map(({ key }) => key)), [['market'], ['fit']]);
    assert.deepEqual([edges, alone.map(({ key }) => key)], [[['market', 'fit']], ['demand']]);
    assert.deepEqual(waitsFor(steps()[2], steps(), 'ar'), ['ما يُعرف عن السوق']);
    assert.deepEqual(graphOf([{ key: 'one', at: 2, after: ['gone'] }]).edges, [], 'a step left out ties nothing');
});

test('a step has no state before the plan began, and the one of its piece of work after', () => {
    const [step] = steps();
    assert.equal(standsAt(step), null);
    assert.deepEqual(standsAt({ ...step, became: became('running') }), { of: 'order', state: 'running', why: null });
    assert.equal(standsAt({ ...step, became: became(null) }).state, 'not_begun');
    assert.equal(standsAt({ ...step, became: became('cancelled', { left_out: { text: 'x' } }) }).state, 'left_out');
    assert.deepEqual([isUnderWay({ state: 'running' }), isUnderWay({ state: 'blocked' }), isUnderWay(null)], [true, false, false]);
});

test('a question of several offers every other country beside, and no box used is no answer', () => {
    const { question } = asks();
    const [several, other] = questionFields(question, 'en', { other: 'Another' });
    assert.deepEqual([several.type, several.required, other.options.some(({ value }) => value === 'KW')], ['several', false, false]);
    assert.equal(answerTo(question, { answer: [] }), null);
    assert.deepEqual(answerTo(question, { answer: ['KW'], other: 'QA' }), { countries: ['KW', 'QA'] });
    assert.deepEqual(answerTo({ key: 'x', step: 'market', field: 'days', type: 'number' }, { answer: '30' }), { fields: { market: { days: 30 } } });
});

test('what is settled is put over what was settled, one by one', () => {
    assert.deepEqual(andKnown({ country: 'SA', who: { a: 'd1' }, without: ['x'], fields: { a: { one: 1 } } }, { who: { b: 'd2' }, without: ['x', 'y'], fields: { a: { two: 2 } } }), { country: 'SA', who: { a: 'd1', b: 'd2' }, without: ['x', 'y'], fields: { a: { one: 1, two: 2 } } });
});

test('a change says only what changed, gives a new part a key of its own, and nothing is no change', () => {
    const { data } = project('proposed', { proposed: versionOf(1, 'proposed') });
    assert.equal(changeFrom({ request: data.request, who: [], without: [], add: [] }, data, {}), null);
    assert.deepEqual(changeFrom({ request: ' Another aim ', because: 'New facts', add: [{ method: 'cash', title: '' }, { method: 'sales', title: 'Sales' }] }, data, {}), {
        request: 'Another aim', because: 'New facts', known: { add: [{ key: 'added_1', method: 'cash' }, { key: 'added_2', method: 'sales', title: 'Sales' }] },
    });
});
