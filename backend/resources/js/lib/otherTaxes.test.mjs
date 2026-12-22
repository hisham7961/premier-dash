import test from 'node:test';
import assert from 'node:assert/strict';
import { OTHER_TAXES, excludedSuppliers, leadRow, taxRows } from './otherTaxes.js';
import { estimate, unavailable } from '../testing/legal.mjs';

const rule = (key, rate) => ({ key, rule_version_id: Number(rate), rate, applies: 'yes' });
const notMirrored = unavailable('base_not_mirrored', 'This platform mirrors no such records.');
const tax = (over) => ({ base: notMirrored, estimated: notMirrored, rules_in_force: [], ...over });

const payload = (over = {}) => ({
    currency: 'KWD',
    taxes: {
        withholding: tax({ base: estimate('1000.000'), estimated: estimate('100.000'), rules_in_force: [rule('withholding.services', '10')] }),
        payroll: tax({ rules_in_force: [rule('payroll.social', '5')] }),
        customs: tax(),
        corporate_income: tax(),
        ...over,
    },
});

const rowOf = (answer, name) => taxRows(answer).find((row) => row.tax === name);

test('every tax has a row, whatever the payload says about it', () => {
    assert.deepEqual(OTHER_TAXES, ['withholding', 'payroll', 'customs', 'corporate_income']);
    assert.deepEqual(taxRows(payload()).map((row) => row.tax), OTHER_TAXES);
    assert.deepEqual(taxRows(payload()).map((row) => row.state), ['estimated', 'rules_only', 'nothing', 'nothing']);
});

test('a tax the payload left out is a row that says so, and never a nought', () => {
    for (const silent of [null, undefined, {}, { taxes: null }, payload({ customs: undefined })]) {
        const row = rowOf(silent, 'customs');

        assert.equal(row.missing, true);
        assert.equal(row.state, 'nothing');
        assert.equal(row.base.value, null);
        assert.equal(row.estimated.state, 'unavailable');
    }

    assert.equal(rowOf(payload(), 'customs').missing, false, 'a refusal is not a silence');
});

test('a base with no settled rate is not an estimate, and keeps the rules that disagree', () => {
    const row = rowOf(payload({
        withholding: tax({
            base: estimate('1000.000'),
            estimated: unavailable('rate_not_settled'),
            rules_in_force: [rule('withholding.services', '10'), rule('withholding.goods', '5')],
        }),
    }), 'withholding');

    assert.equal(row.state, 'base_only');
    assert.equal(row.rules.length, 2);
});

test('a figure this reader may not see is told apart from one nobody can work out', () => {
    const withheld = unavailable('not_permitted', 'This figure needs another permission.');

    assert.equal(rowOf(payload({ withholding: tax({ base: withheld, estimated: withheld }) }), 'withholding').state, 'withheld');
});

test('two bounds are not a figure', () => {
    const range = { state: 'range', value: null, low: '90.000', high: '110.000', currency: 'KWD' };

    assert.equal(rowOf(payload({ withholding: tax({ base: range, estimated: range }) }), 'withholding').state, 'nothing');
});

test('the suppliers left out carry the currency their block does not name', () => {
    const block = { documents: 3, amount: '400.000', reason: 'Their country is not recorded.', reason_ar: 'دولتهم غير مسجَّلة.' };
    const { excluded } = rowOf(payload({ withholding: tax({ excluded_for_unknown_residence: block }) }), 'withholding');

    assert.deepEqual(excluded, { documents: 3, amount: '400.000', currency: 'KWD', reason: block.reason, reasonAr: block.reason_ar });
    assert.equal(excludedSuppliers({ excluded_for_unknown_residence: { documents: 2, amount: null } }, 'KWD').amount, null);
    assert.equal(rowOf(payload(), 'withholding').excluded, null, 'nobody left out is not an exclusion of nought');
});

test('the page leads with the tax that gets furthest', () => {
    const baseOnly = tax({ base: estimate('500.000'), estimated: unavailable('rate_not_settled') });

    assert.equal(leadRow(taxRows(payload())).tax, 'withholding');
    assert.equal(leadRow(taxRows(payload({ withholding: tax(), payroll: baseOnly }))).tax, 'payroll');
    assert.equal(leadRow(taxRows(null)).tax, 'withholding', 'with nothing known the first one still leads');
});
