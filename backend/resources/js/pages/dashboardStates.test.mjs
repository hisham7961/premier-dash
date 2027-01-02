/*
 * What the home page says in the states a tour does not meet: a figure that is an estimate, a target whose progress nobody can
 * measure, a second target, a course that is not there, and a reader who may not see the targets.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { money, unavailable } from '../testing/legal.mjs';

const same = (metric) => ({ current: metric, previous: metric, percent: unavailable('no_previous', 'Nothing before.'), points: unavailable('no_previous', 'Nothing before.'), direction: 'flat', favourable: null });
const estimate = (value, basis, extra = { currency: 'KWD', decimals: 3 }) => ({ state: 'estimated', value, basis, basis_ar: `${basis} (ع)`, ...extra });
const UNKNOWN = 'The kind of 2 postings is not known.';
const count = (value) => ({ state: 'ok', value });
const NONE = unavailable('no_target_set', 'No target has been set.', 'لم يُحدد هدف.');

const target = (over = {}) => ({
    target: money('1000.000'), achieved: money('400.000'), remaining: money('600.000'), percent: { state: 'ok', value: '40.00' }, pace: { state: 'ok', value: '-10.00' },
    period: { type: 'month', start: '2026-12-01', end: '2026-12-31', days_elapsed: 15, days_total: 31 },
    metric_key: 'net_invoiced_sales', metric_label: 'Net invoiced sales', metric_label_ar: 'صافي المبيعات', companies: [{ id: 1, name: 'First' }], without_target: [], ...over,
});
const profit = (over = {}) => target({ metric_key: 'gross_profit', metric_label: 'Gross profit', metric_label_ar: 'الربح الإجمالي', target: money('77.000'), achieved: money('66.000'), percent: { state: 'ok', value: '85.71' }, pace: { state: 'ok', value: '37.30' }, without_target: [{ id: 2, name: 'Second Trading' }], ...over });

const home = (over = {}) => ({
    data: {
        headline: Object.fromEntries(['confirmed_orders', 'average_order_value', 'net_invoiced_sales', 'net_profit', 'collections'].map((key) => [key, same(money('10.000'))]).concat([['order_count', same(count(3))], ['active_customers', same(count(2))], ['gross_profit', same(estimate('5.000', UNKNOWN))]])),
        margin: { gross_margin_percent: estimate('50.00', UNKNOWN, {}) },
        position: { receivables: money('1.000'), payables: money('2.000'), cash: money('3.000'), stock_value: estimate('4.000', 'current_standard_cost') },
        trend: { granularity: 'day', total: money('10.000'), points: [{ bucket: '2026-12-01', value: '10.000', count: 1, state: 'ok' }] },
        customers: { new: count(1), returning: count(1), total: count(2) },
        target: { ...target(), by_metric: [target(), profit()] },
        meta: { range: { preset: 'this_month', start: '2026-12-01', end: '2026-12-31' }, companies: [1], reporting_currency: 'KWD', reporting_currency_decimals: 3, tax_basis: 'excluding_tax' },
        ...over,
    },
});
const textOf = async (over, locale = 'en') => {
    const page = await openPage('/', { answers: { '/dashboard': home(over) }, otherwise: { data: [], meta: {} }, locale });
    const text = page.text().replace(/[\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
    page.close();

    return text;
};
const times = (text, what) => text.split(what).length - 1;

test('what an estimate of the home page rests on is read and not only behind its mark', async () => {
    const text = await textOf();

    assert.equal(times(text, UNKNOWN), 1, text);
    assert.match(text, /Valued at/);
    assert.match(await textOf({}, 'ar'), /The kind of 2 postings is not known\. \(ع\)/);
});

test('a second target says what was reached of what, how it runs and whom it leaves out', async () => {
    const text = await textOf();

    for (const what of ['66.000', '77.000', '85.71', 'Second Trading', '37.3']) assert.ok(text.includes(what), `${what}: ${text}`);
});

test('a target whose progress nobody can measure keeps its days and takes no other target with it', async () => {
    const why = unavailable('missing_exchange_rate', 'There is no rate for the riyal.');
    const first = target({ achieved: why, percent: why, pace: why, remaining: why });
    const text = await textOf({ target: { ...first, by_metric: [first, profit()] } });

    for (const what of ['1,000.000', 'There is no rate for the riyal.', '31', '66.000', '77.000', 'Second Trading']) assert.ok(text.includes(what), `${what}: ${text}`);
    // And the other way round: the second says why.
    assert.match(await textOf({ target: { ...target(), by_metric: [target(), profit({ achieved: why, percent: why, pace: why })] } }), /77\.000.*There is no rate for the riyal\./);
});

test('a course that is not there says why, unless the figure over it has', async () => {
    const why = unavailable('not_synced', 'The orders were not read.');

    assert.match(await textOf({ trend: { points: [], total: why } }), /The orders were not read\./);
    const headline = { ...home().data.headline, confirmed_orders: same(why) };
    assert.equal(times(await textOf({ headline, trend: { points: [], total: why } }), 'The orders were not read.'), 1);
});

test('a reader who may not see the targets is told so, and not that none is set', async () => {
    const may = unavailable('not_permitted', 'You do not have permission to see this figure.');
    const text = await textOf({ target: { ...target({ target: may, achieved: NONE, percent: NONE, pace: NONE, metric_key: null, metric_label: null, metric_label_ar: null, period: [] }), by_metric: [] } });

    assert.match(text, /You do not have permission to see this figure\./);
    assert.doesNotMatch(text, /No target has been set|No sales target/);
});

test('that nothing waits is said of the checks that were made, and of none where none was', async () => {
    const told = async (meta) => {
        const page = await openPage('/', { answers: { '/dashboard': home(), '/insights': { data: [], meta } }, otherwise: { data: [], meta: {} } });
        const text = page.text();
        page.close();

        return text;
    };

    assert.match(await told({ ran: ['a', 'b'], unavailable: {}, withheld: [] }), /Nothing needs you/);
    assert.match(await told({ ran: ['a', 'b'], unavailable: {}, withheld: ['c'] }), /Nothing found in what could be checked/);
    const none = await told({ ran: ['a'], unavailable: { a: { said: { en: 'x', ar: 'x' } } }, withheld: [] });
    assert.match(none, /Not checked/);
    assert.doesNotMatch(none, /Nothing found|Nothing needs you/);
});
