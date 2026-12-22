/*
 * Reading the other-taxes payload without quietly turning a refusal into a figure.
 *
 * The endpoint's whole point is that payroll and customs arrive PRESENT and unavailable, because
 * a tax missing from a payload reads as a tax with nothing owed. Every test here is the client
 * half of that: a reading that dropped the row, or flattened two different silences into one,
 * would undo on the screen what the server went to some trouble to say.
 *
 * The fixtures are the real shape, captured from this application's own controller over a seeded
 * ledger — three taxes, one estimable, one rate rule the platform cannot apply — with the figures
 * reduced to what each assertion needs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

import {
    OTHER_TAXES,
    excludedSuppliers,
    leadRow,
    taxRows,
    unmeasuredCount,
} from './otherTaxes.js';

const estimated = (value) => ({
    state: 'estimated',
    value,
    currency: 'KWD',
    decimals: 3,
    basis: 'Suppliers whose recorded country differs from this entity\u2019s.',
    basis_ar: '\u0627\u0644\u0645\u0648\u0631\u0651\u062f\u0648\u0646',
    meta: { home_country: 'AE' },
});

const notMirrored = (tax) => ({
    state: 'unavailable',
    value: null,
    reason: 'base_not_mirrored',
    detail: 'This platform mirrors no employee or payroll records.',
    detail_ar: '\u0644\u0627 \u062a\u0639\u0643\u0633 \u0647\u0630\u0647 \u0627\u0644\u0645\u0646\u0635\u0629',
    meta: { tax },
});

const withheld = (permission) => ({
    state: 'unavailable',
    value: null,
    reason: 'not_permitted',
    detail: `This figure needs the ${permission} permission.`,
    detail_ar: null,
    meta: { permission },
});

const rule = (key, version, rate) => ({ key, rule_version_id: version, rate });

function payload({ withholding, payroll, customs, currency = 'KWD' } = {}) {
    const taxes = {};

    if (withholding !== null) {
        taxes.withholding = withholding ?? {
            tax: 'withholding',
            base: estimated('1000.000'),
            estimated: estimated('100.000'),
            rules_in_force: [rule('withholding.services', 1, '10')],
            excluded_for_unknown_residence: null,
        };
    }

    if (payroll !== null) {
        taxes.payroll = payroll ?? {
            tax: 'payroll',
            base: notMirrored('payroll'),
            estimated: notMirrored('payroll'),
            rules_in_force: [rule('payroll.social', 2, '5')],
            excluded_for_unknown_residence: null,
        };
    }

    if (customs !== null) {
        taxes.customs = customs ?? {
            tax: 'customs',
            base: notMirrored('customs'),
            estimated: notMirrored('customs'),
            rules_in_force: [],
            excluded_for_unknown_residence: null,
        };
    }

    return { currency, taxes };
}

test('all three taxes get a row, and the sales tax gets none', () => {
    const rows = taxRows(payload());

    assert.deepEqual(rows.map((row) => row.tax), ['withholding', 'payroll', 'customs']);
    assert.deepEqual(OTHER_TAXES, ['withholding', 'payroll', 'customs']);
    assert.ok(!rows.some((row) => row.tax === 'vat'), 'the sales tax has its own screen');
});

test('a tax the payload omits is a row saying so, not a missing row and not a nought', () => {
    /*
     * The contract says all three arrive. If the server ever regresses, the reader has to see
     * that this tax was not answered — a row quietly absent is indistinguishable from a tax that
     * does not exist, and a row of dashes is indistinguishable from an honest refusal.
     */
    const rows = taxRows(payload({ customs: null }));

    assert.equal(rows.length, 3);

    const customs = rows.find((row) => row.tax === 'customs');

    assert.equal(customs.missing, true);
    assert.equal(customs.state, 'nothing');
    assert.equal(customs.base.state, 'unavailable');
    assert.equal(customs.base.value, null, 'a silent tax must never carry a value');
    assert.equal(customs.rules.length, 0);
});

test('an unmeasurable tax keeps its figure unavailable and its rules visible', () => {
    const rows = taxRows(payload());
    const payrollRow = rows.find((row) => row.tax === 'payroll');

    // "A rule is in force and its base is not mirrored" — the law exists, the records do not.
    assert.equal(payrollRow.state, 'rules_only');
    assert.equal(payrollRow.base.reason, 'base_not_mirrored');
    assert.equal(payrollRow.estimated.value, null);
    assert.equal(payrollRow.rules.length, 1);
    assert.equal(payrollRow.rules[0].key, 'payroll.social');
});

test('no rule in force is a different answer from a rule that cannot be applied', () => {
    const rows = taxRows(payload());

    assert.equal(rows.find((row) => row.tax === 'payroll').state, 'rules_only');
    assert.equal(rows.find((row) => row.tax === 'customs').state, 'nothing');
});

test('a base with no settled rate is base_only, not an estimate and not nothing', () => {
    const rows = taxRows(payload({
        withholding: {
            tax: 'withholding',
            base: estimated('1000.000'),
            estimated: {
                state: 'unavailable',
                value: null,
                reason: 'rate_not_settled',
                detail: 'Several approved rules state a rate and nothing decides between them.',
                detail_ar: null,
                meta: { rates: 2 },
            },
            rules_in_force: [rule('withholding.services', 1, '10'), rule('withholding.goods', 2, '5')],
            excluded_for_unknown_residence: null,
        },
    }));

    const row = rows.find((r) => r.tax === 'withholding');

    assert.equal(row.state, 'base_only');
    assert.equal(row.estimated.reason, 'rate_not_settled');

    // Two rates in force and no estimate: the rules are still listed, because which two
    // disagreed is the half a reader can act on.
    assert.equal(row.rules.length, 2);
});

test('a withheld figure is told apart from an unmeasurable one, and is not counted as either', () => {
    /*
     * The two read alike on the wire — `unavailable` with a sentence — and they are opposite
     * facts. Conflating them tells an under-privileged reader that the product cannot measure
     * withholding at all, which is a claim about the platform made from a claim about them.
     */
    const rows = taxRows(payload({
        withholding: {
            tax: 'withholding',
            base: withheld('finance.view_tax'),
            estimated: withheld('legal.view_financial_exposure'),
            rules_in_force: [rule('withholding.services', 1, '10')],
            excluded_for_unknown_residence: null,
        },
    }));

    const row = rows.find((r) => r.tax === 'withholding');

    assert.equal(row.state, 'withheld');
    assert.equal(unmeasuredCount(rows), 2, 'only payroll and customs are unmeasurable');
});

test('unmeasuredCount counts what the platform cannot derive and nothing else', () => {
    assert.equal(unmeasuredCount(taxRows(payload())), 2);

    const allEstimable = taxRows(payload({
        payroll: {
            tax: 'payroll',
            base: estimated('500.000'),
            estimated: estimated('25.000'),
            rules_in_force: [rule('payroll.social', 2, '5')],
            excluded_for_unknown_residence: null,
        },
    }));

    assert.equal(unmeasuredCount(allEstimable), 1);
});

test('a range is not read as a figure', () => {
    /*
     * `range` carries `low` and `high` and NO value. A classification that asked only "is there a
     * value" would call this an estimate and the screen would then print `null` in the largest
     * type on the page.
     */
    const rows = taxRows(payload({
        withholding: {
            tax: 'withholding',
            base: { state: 'range', value: null, low: '900.000', high: '1100.000', currency: 'KWD' },
            estimated: { state: 'range', value: null, low: '90.000', high: '110.000', currency: 'KWD' },
            rules_in_force: [],
            excluded_for_unknown_residence: null,
        },
    }));

    assert.equal(rows.find((r) => r.tax === 'withholding').state, 'nothing');
});

test('the excluded suppliers carry the payload currency, which the block itself does not', () => {
    const rows = taxRows(payload({
        withholding: {
            tax: 'withholding',
            base: estimated('1000.000'),
            estimated: estimated('100.000'),
            rules_in_force: [rule('withholding.services', 1, '10')],
            excluded_for_unknown_residence: {
                supplier_document_groups: 3,
                amount: '400.000',
                reason: 'These supplier documents name a partner whose country is not recorded.',
                reason_ar: '\u0647\u0630\u0647 \u0645\u0633\u062a\u0646\u062f\u0627\u062a',
            },
        },
    }));

    const excluded = rows.find((r) => r.tax === 'withholding').excluded;

    assert.equal(excluded.groups, 3);
    assert.equal(excluded.amount, '400.000');
    // Without this the screen prints 400.000 beside a dirham figure with no code to tell them
    // apart, which in a mixed-currency product is a guess waiting to be made.
    assert.equal(excluded.currency, 'KWD');
    assert.match(excluded.reason, /country is not recorded/);
    assert.ok(excluded.reasonAr);
});

test('no exclusion is null, and is never an exclusion of nought', () => {
    const rows = taxRows(payload());

    for (const row of rows) assert.equal(row.excluded, null, row.tax);
    assert.equal(excludedSuppliers(null, 'KWD'), null);
    assert.equal(excludedSuppliers({ excluded_for_unknown_residence: null }, 'KWD'), null);
});

test('an excluded amount that could not be added keeps its count', () => {
    // The excluded documents were in currencies with no rate between them. The count is still the
    // honest half, and dropping the whole block would hide that a base is short of suppliers.
    const excluded = excludedSuppliers({
        excluded_for_unknown_residence: {
            supplier_document_groups: 2,
            amount: null,
            reason: 'Excluded rather than assumed either way.',
            reason_ar: null,
        },
    }, 'KWD');

    assert.equal(excluded.groups, 2);
    assert.equal(excluded.amount, null);
    assert.equal(excluded.reasonAr, null);
});

test('the lead is the most specific thing the payload holds', () => {
    assert.equal(leadRow(taxRows(payload())).tax, 'withholding');

    // Nothing estimable at all: the lead is still a row, so the hero region does not vanish and
    // leave a gap a reader fills with nought.
    const nothingKnown = taxRows(payload({
        withholding: {
            tax: 'withholding',
            base: notMirrored('withholding'),
            estimated: notMirrored('withholding'),
            rules_in_force: [],
            excluded_for_unknown_residence: null,
        },
    }));

    assert.equal(leadRow(nothingKnown).tax, 'withholding');
    assert.equal(leadRow(nothingKnown).state, 'nothing');

    // A base with no settled rate still leads over a tax with nothing at all.
    const baseOnlyOnPayroll = taxRows(payload({
        withholding: {
            tax: 'withholding',
            base: notMirrored('withholding'),
            estimated: notMirrored('withholding'),
            rules_in_force: [],
            excluded_for_unknown_residence: null,
        },
        payroll: {
            tax: 'payroll',
            base: estimated('500.000'),
            estimated: { state: 'unavailable', value: null, reason: 'rate_not_settled', detail: null, detail_ar: null, meta: {} },
            rules_in_force: [rule('payroll.social', 2, '5'), rule('payroll.other', 3, '7')],
            excluded_for_unknown_residence: null,
        },
    }));

    assert.equal(leadRow(baseOnlyOnPayroll).tax, 'payroll');
});

test('an empty payload is three refusals, not an empty screen', () => {
    for (const empty of [null, undefined, {}, { taxes: null }]) {
        const rows = taxRows(empty);

        assert.equal(rows.length, 3);
        assert.ok(rows.every((row) => row.missing), 'every row says the payload was silent');
        assert.ok(rows.every((row) => row.base.value === null), 'and none of them carries a value');
        assert.equal(unmeasuredCount(rows), 3);
    }
});
