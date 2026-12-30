/* What a plan is told by: its columns, how a step stands, the box of a question, and what goes back to the server. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { andKnown, answerTo, changeFrom, graphOf, isUnderWay, partsOf, questionFields, settledParts, standsAt, waitsFor } from './plans.js';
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

test('the days a request is about are chosen among those offered, and go back as they came', () => {
    const days = { from: '2026-01-01', to: '2026-01-31' };
    const question = { key: 'period', type: 'choice', text: 'Which days?', choices: [{ value: days, label: 'January 2026' }, { value: { range: 'last_month' }, label: 'Last month' }] };
    const [field] = questionFields(question, 'en', { other: 'Another' });
    assert.deepEqual(field.options.map(({ label }) => label), ['January 2026', 'Last month']);
    assert.deepEqual(answerTo(question, { answer: field.options[0].value }), { period: days });
    assert.deepEqual(answerTo(question, { answer: field.options[1].value }), { period: { range: 'last_month' } });
});

test('other words go without what was settled with the former ones, and are held against the version that waits', () => {
    const { data } = project('proposed', { proposed: versionOf(2, 'proposed', { understood: { request: 'The second aim' } }) });
    assert.equal(changeFrom({ request: 'The second aim' }, data, { country: 'SA' }), null);
    assert.deepEqual(changeFrom({ request: 'A third aim', without: ['market'] }, data, { country: 'SA', without: ['fit'] }), { request: 'A third aim', known: { without: ['market'] } });
});

test('every part of a plan is one box called after it: as it is, left out, or done by somebody else', () => {
    const staff = [{ value: steps()[0].who.id, label: 'Sami' }, { value: 'd9', label: 'Reem' }];
    const boxes = partsOf(steps(), { called: ({ title }) => title, stays: ({ who }) => who?.name ?? 'Nobody yet', leaveOut: 'Leave it out', staff });
    assert.deepEqual(boxes.map(({ label }) => label), steps().map(({ title }) => title));
    assert.deepEqual(boxes[0].options.map(({ label }) => label), [steps()[0].who.name, 'Leave it out', 'Reem'], 'who does it already is not offered twice');
    assert.deepEqual(settledParts({ [boxes[0].key]: 'out', [boxes[1].key]: 'd9', [boxes[2].key]: '' }, steps()), { who: [{ step: 'demand', to: 'd9' }], without: ['market'] });
});
