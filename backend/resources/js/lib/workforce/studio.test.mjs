/* What a step holds goes into a form and comes out of it as the server takes it, and is said in words where nothing is written. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { TERMS_OF, fieldsOf, heldIn, saidIn, stepOf, toldIn, valuesOf, whoIs, withNamed } from './studio.js';
import { studioRecord } from '../../testing/workforceStudio.mjs';

const choices = studioRecord('choices');
const { steps, names, employee } = studioRecord('builder');
const word = (key, values = {}) => `${key}${Object.values(values).length > 0 ? `(${Object.values(values).join(',')})` : ''}`;
const office = { departments: [], people: [{ id: 294, name: 'Omar Nasser' }, { id: 295, name: 'Huda Salem' }], employees: [{ id: 245, name: 'Reem', name_ar: 'ريم' }], skills: [] };
const asked = (key, over = {}, given = {}) => {
    const step = steps.find((one) => one.key === key);
    const held = heldIn(key, { ...step, terms: { ...step.terms, ...given } });
    const fields = fieldsOf(key, { word, locale: 'en', choices, office: { ...office, ...over }, held: { ...step.terms, ...given } });
    const values = valuesOf(key, fields, held);

    return { step, held, fields, values };
};

test('a step that nobody touched gives back the terms it held', () => {
    for (const key of ['level', 'costs', 'rhythm', 'results', 'voice', 'training']) {
        const { step, fields, values, held } = asked(key);
        const { terms } = saidIn(key, fields, values, held);
        for (const [term, value] of Object.entries(terms)) assert.deepEqual(value, step.terms[term], `${key}: ${term}`);
    }
});

test('a template is not asked for a place or money, and a person is not made of an employee', () => {
    assert.deepEqual(asked('where', { termsOnly: true }).fields.map(({ key }) => key), ['activities', 'brands'].filter((key) => choices[key].length > 0 || key === 'activities'));
    assert.ok(!asked('costs', { withoutMoney: true }).fields.some(({ key }) => key === 'pays'));
    const { fields, values, held } = asked('where');
    const { place } = saidIn('where', fields, { ...values, reviewer: 'd245' }, held);
    assert.deepEqual([place.reviewer_deployment_id, place.reviewer_user_id ?? null], [245, null]);
});

test('without a budget none is sent, whatever stood in its fields', () => {
    const { fields, values, held } = asked('costs', {}, { budget: { month: '20', day: null, run: null, currency: 'USD' } });
    assert.equal(saidIn('costs', fields, { ...values, pays: 'no' }, held).terms.budget.month, null);
    assert.equal(saidIn('costs', fields, values, held).terms.budget.month, '20');
});

test('each step is said in words, by the names the server gave', () => {
    const told = (key) => toldIn(steps.find((one) => one.key === key), { word, locale: 'en', choices, names, office }).join('\n');
    assert.match(told('skills'), /Financial analysis, Financial statements/);
    assert.match(told('costs'), /told\.budget\.none/);
    assert.ok(told('duties').length > 0 && !told('duties').includes('undefined'));
    for (const { key } of steps) assert.doesNotMatch(told(key), /undefined|null|\[object/, key);
});

test('what is missing leads to its step, and every term of a step has one', () => {
    const bare = studioRecord('bare');
    assert.equal(stepOf(bare.steps, 'name_its_duties'), 'duties');
    assert.equal(stepOf(bare.steps, 'name_a_skill'), 'skills');
    for (const [key, terms] of Object.entries(TERMS_OF)) assert.deepEqual(Object.keys(steps.find((one) => one.key === key).terms).sort(), [...terms].sort(), key);
});

test('an employee is told with its sign, and a skill that left the library keeps its name', () => {
    assert.deepEqual([whoIs(employee).being, whoIs(employee).name, whoIs(employee).to], ['ai', 'Reem', '/workforce/employees/245']);
    assert.deepEqual(withNamed([{ key: 'a', ready: true }], [{ key: 'a', name: 'A' }, { key: 'b', name: 'B' }]).map(({ key, ready, isGone }) => [key, ready, isGone ?? false]), [['a', true, false], ['b', false, true]]);
});

test('the department somebody stands in is chosen by its number, though it has a key as well', () => {
    const { fields, values, held } = asked('where', { departments: [{ key: 'direction', value: 31, name: 'Executive Office' }, { key: 'finance', value: 32, name: 'Finance' }] });
    assert.deepEqual(fields.find(({ key }) => key === 'department_id').options.map(({ value }) => value), [31, 32]);
    assert.equal(saidIn('where', fields, { ...values, department_id: '32' }, held).place.department_id, 32);
});
