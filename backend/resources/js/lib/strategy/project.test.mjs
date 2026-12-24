/* A project written in the form and read back is the same project, and a month nobody knows stays unknown. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openWith, sendable } from '../formFields.js';
import { projectFields, projectHeld, projectOf } from './project.js';

const fields = projectFields({ t: (key) => key });
const project = {
    currency: 'KWD', starts_on: '2027-01-01', months: 12, rates_on: null,
    lines: [
        { key: 'fit-out', name: 'Fitting out', kind: 'outlay', basis: 'quoted', source: 'Offer of the builder', currency: 'KWD', cash_after_months: 0, useful_life_months: 36, amounts: { 0: '9000' } },
        { key: 'sales', name: 'Sales', kind: 'revenue', basis: 'assumed', currency: 'KWD', cash_after_months: 0, amounts: { 3: '2500', 4: '2500', 5: '2500' } },
        { key: 'gifts', name: 'Gifts', kind: 'revenue', basis: 'assumed', currency: 'BHD', cash_after_months: 1, amounts: { 3: '100', 4: null } },
    ],
    cases: { worst: { changes: { revenue: '-30' }, sales_later_months: 3, why: 'The permit takes longer' } },
    discount_rate: { percent: '8', source: 'What the owner asks', on: '2027-01-01' },
};

test('a project goes through the form and comes out as it was', () => {
    const back = projectOf(sendable(fields, openWith(fields, projectHeld(project)), {}), project);
    assert.deepEqual(back.lines.map(({ key }) => key), ['fit-out', 'sales', 'gifts']);
    assert.deepEqual(back.lines[1], { key: 'sales', name: 'Sales', kind: 'revenue', basis: 'assumed', currency: 'KWD', amount: '2500', from: '3', to: '5' });
    assert.deepEqual(back.lines[2].amounts, { 3: '100', 4: null });
    assert.equal(back.lines[2].currency, 'BHD');
    assert.deepEqual(back.cases, { worst: { changes: { revenue: '-30' }, sales_later_months: '3', why: 'The permit takes longer' } });
    assert.deepEqual(back.discount_rate, { percent: '8', source: 'What the owner asks', on: '2027-01-01' });
});

test('a line written anew is given a key nobody has', () => {
    const made = projectOf({ currency: 'kwd', starts_on: '2027-01-01', months: '3', lines: [{ key: 'line-1', name: 'A', kind: 'revenue' }, { name: 'B', kind: 'revenue' }] });
    assert.deepEqual(made.lines.map(({ key, currency, from, to }) => [key, currency, from, to]), [['line-1', 'KWD', '0', '0'], ['line-2', 'KWD', '0', '0']]);
    assert.ok(!('cases' in made) && !('discount_rate' in made));
});
