/*
 * How an answer becomes a table.
 *
 * The engine sends figures keyed by identifier and describes them separately, in
 * `meta.definitions`. Everything a reader sees above a column — its name in their language,
 * whether it is money, how many decimals, whether it can be sorted — comes from that
 * description. When the two were passed around separately and only one of them reached this
 * module, every analytical table in the product silently fell back to printing `revenue` and
 * `margin_percent` as headings, with money as a bare integer. These tests hold that join.
 */
import test from 'node:test';
import assert from 'node:assert/strict';

globalThis.window = {};

const { metricColumns, metricKind, decimalsFor, totalIsASum } = await import('./analysis.js');

const meta = {
    currency: 'KWD',
    currency_decimals: 3,
    definitions: [
        {
            id: 'revenue',
            label: 'Revenue',
            label_ar: 'الإيراد',
            value_type: 'money',
            sortable: true,
            totals_by_sum: true,
        },
        {
            id: 'margin_percent',
            label: 'Gross margin',
            label_ar: 'هامش الربح',
            value_type: 'percent',
            sortable: true,
            totals_by_sum: false,
        },
    ],
};

const result = { metrics: ['revenue', 'margin_percent'], rows: [], totals: {} };

test('a column is named by the definition the engine sent with the answer', () => {
    const [revenue, margin] = metricColumns(result, meta, 'en');

    assert.equal(revenue.label, 'Revenue');
    assert.equal(margin.label, 'Gross margin');
});

test('the reader gets their own language', () => {
    const [revenue] = metricColumns(result, meta, 'ar');

    assert.equal(revenue.label, 'الإيراد');
});

test('a metric the server did not describe falls back to its identifier, not to nothing', () => {
    const [column] = metricColumns({ metrics: ['unknown_metric'] }, meta, 'en');

    assert.equal(column.label, 'unknown_metric');
    assert.equal(column.kind, 'count');
});

test('money and percent are told apart, because they are rendered differently', () => {
    const [revenue, margin] = metricColumns(result, meta, 'en');

    assert.equal(revenue.kind, 'money');
    assert.equal(margin.kind, 'percent');
    assert.equal(decimalsFor({ value: '1.000' }, meta.definitions[0], 3), 3);
    assert.equal(decimalsFor({ value: '40.17' }, meta.definitions[1], 3), 2);
});

test('a ratio says it was not added up', () => {
    assert.equal(totalIsASum(meta.definitions[0]), true);
    assert.equal(totalIsASum(meta.definitions[1]), false);
});

test('definitions are read from meta even when the answer carries none of its own', () => {
    assert.equal(metricKind({ value_type: 'quantity' }), 'quantity');
    // The answer envelope has no `meta` of its own: this is exactly the shape every page
    // passes, and the one that used to lose the definitions.
    assert.equal(metricColumns(result, meta, 'en')[0].definition.id, 'revenue');
});
