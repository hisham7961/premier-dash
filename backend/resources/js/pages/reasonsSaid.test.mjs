/*
 * A figure nobody knows says why, on the pages of the business as on those of the law: the word stands in the place of the
 * figure, and the server's reason in reach of it, once. Where the figure that leads gives the same reason, it is not repeated.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { money, unavailable } from '../testing/legal.mjs';

const NOT_MINE = { otherwise: { data: [], meta: {} } };
const because = (what) => unavailable('data_not_available', `Nobody kept ${what}.`, `لم يُحفظ ${what}.`);
const textOf = async (path, answers, locale = 'en', rest = {}) => {
    const page = await openPage(path, { answers, locale, ...NOT_MINE, ...rest });
    const text = page.text().replace(/[\u2066-\u2069]/g, '');
    page.close();

    return text;
};
const times = (text, what) => text.split(what).length - 1;

const finance = (over = {}) => ({
    data: {
        revenue: { net_invoiced_sales: money('1000.000'), credit_notes: because('the credits'), ledger_revenue: because('the ledger') },
        profitability: {
            cost_of_sales: because('the costs'), gross_profit: because('the costs'), gross_margin_percent: because('the costs'), operating_expenses: because('the expenses'),
            operating_profit: because('the costs'), unclassified_expenses: money('0.000'), net_profit: because('the costs'),
        },
        cash: { collections: money('10.000'), cash_position: money('20.000') },
        working_capital: {
            receivables: money('300.000'), payables: money('100.000'),
            receivables_ageing: { current: money('100.000'), overdue_1_30: because('the days'), overdue_31_60: because('the days'), overdue_61_90: money('0.000'), overdue_90_plus: money('0.000'), total: because('the days') },
        },
        comparison: {},
        ...over,
    },
    meta: { range: { start: '2026-12-01', end: '2026-12-22', days: 22, granularity: 'day' }, companies: [1], reporting_currency: 'KWD', reporting_currency_decimals: 3 },
});

test('a line of the statement and a band of the ages say why they are not known, each reason once', async () => {
    const text = await textOf('/finance', { '/finance': finance() });

    for (const what of ['the credits', 'the ledger', 'the expenses', 'the days']) assert.equal(times(text, `Nobody kept ${what}.`), 1, `${what}: ${text}`);
    // What the profit that leads says already is not said of the lines it comes from.
    assert.doesNotMatch(text, /Cost of sales[^.]*: Nobody kept the costs\./);
    assert.match(await textOf('/finance', { '/finance': finance() }, 'ar'), /لم يُحفظ the credits\./);
});

test('a statement in which every figure is known gives no reason', async () => {
    const known = Object.fromEntries(Object.entries(finance().data).map(([part, held]) => [part, JSON.parse(JSON.stringify(held), (key, one) => (one?.state === 'unavailable' ? money('5.000') : one))]));

    assert.doesNotMatch(await textOf('/finance', { '/finance': finance(known) }), /Nobody kept/);
});

test('a plan says why a period of it has no figure', async () => {
    const plan = {
        subject: { company_id: 1, company: 'First Trading', measure: 'total_sales', measure_label: 'Sales', measure_label_ar: 'المبيعات', direction: 'earn', scope: 'company', member_key: '1', period_type: 'month', fiscal_year: 2026, currency: 'KWD' },
        periods: [{
            id: 1, period: { type: 'month', start: '2026-11-01', end: '2026-11-30', days_total: 30, days_elapsed: 30, is_complete: true, is_future: false },
            budget: money('1000.000'), actual: because('the month'), variance: because('the month'), favourable: null, expected_to_date: because('the pace'), status: 'unknown', note: null,
        }],
        year: {
            fiscal_year: 2026, periods_budgeted: 12, days_elapsed: 334, days_total: 365, budget: because('the plan'), actual_to_date: because('the year'),
            remaining: because('the year'), forecast: money('10800.000'), forecast_variance: because('the plan'), forecast_favourable: null,
        },
    };
    const spent = { ...plan, subject: { ...plan.subject, measure: 'operating_expenses', measure_label: 'Expenses', measure_label_ar: 'المصروفات', direction: 'spend' }, year: { ...plan.year, budget: because('the second plan') } };
    const text = await textOf('/budgets', { '/budgets': { data: [plan, spent], meta: {} }, '/budgets/measures': { data: [], meta: {} } });

    for (const what of ['the month', 'the pace', 'the plan', 'the year', 'the second plan']) assert.ok(times(text, `Nobody kept ${what}.`) >= 1, `${what}: ${text}`);
});

test('the value of the stock at the costs of today says why it is not known', async () => {
    const text = await textOf('/inventory', {
        '/inventory': {
            data: {
                position: { quantity_on_hand: because('the units'), stock_value: money('500.000'), estimated_stock_value: because('the costs of today'), products_in_stock: { state: 'ok', value: '3' } },
                attention: { low_stock: [], expiring_lots: [], thresholds_not_set: { count: 0, covered: 0, products: [] } },
            },
            meta: finance().meta,
        },
    });

    assert.equal(times(text, 'Nobody kept the costs of today.'), 1, text);
});

test('what a class or the largest customer brought says why it is not known', async () => {
    const known = { count: 1, share: '80.00', contribution: money('800.000'), label: 'A', label_ar: 'أ' };
    const text = await textOf('/abc', {
        '/analytics/abc/options': { data: { metrics: [{ id: 'revenue', label: 'Revenue', label_ar: 'الإيراد', dimensions: ['customer'] }], entities: [{ id: 'customer', label: 'Customer', label_ar: 'العميل' }] }, meta: {} },
        '/analytics/abc': {
            data: {
                available: true, ranked_entities: 2, entities: 2, net_total: because('the whole'),
                classes: { a: known, b: { ...known, share: '20.00', label: 'B', contribution: because('the second class') } }, class_catalogue: [], thresholds: {},
                entries: [{ id: 1, label: 'Northline', rank: 1, class: 'a', share: '80.00', contribution: because('the sales of the first') }],
            },
            meta: {},
        },
    });

    for (const what of ['the whole', 'the second class', 'the sales of the first']) assert.equal(times(text, `Nobody kept ${what}.`), 1, `${what}: ${text}`);
});

test('a report of a group says why what belongs to other owners is not known', async () => {
    const named = (code) => ({ code, en: code, ar: code });
    const total = (code, amount) => ({ what: named(code), all: money(amount), companies: money(amount), adjustments: money('0.000'), eliminations: money('0.000') });
    const text = await textOf('/finance/consolidation/1/reports/1', {
        '/finance/consolidation/groups/1/reports/1': {
            data: {
                id: 1, kind: named('formal'), reach: named('group'), period: { from: '2026-04-01', to: '2026-06-30' }, currency: 'KWD', state: named('completed'),
                is_over: true, is_complete: true, is_reconciled: true, asked_by: 'Owner', asked_at: '2026-12-20T09:00:00Z', finished_at: '2026-12-20T09:00:00Z',
                group: { id: 1, name: 'First group', name_ar: 'المجموعة الأولى' }, chosen: [], chosen_ids: [], failure: null, withheld: [], rests_on: { structure: null, policy: null, chart: null },
                totals: [total('income', '900.000'), total('gross_profit', '500.000'), total('expenses', '200.000'), total('result', '300.000'), total('net_worth', '700.000')],
                owners: { result: { group: because('the parts'), outside: because('the parts') }, net_worth: { group: money('600.000'), outside: money('100.000') } },
                lines: [], reconciliation: null, coverage: { is_complete: true, accounts: null, pairs: 0, notes: [] }, companies: [], rates: [], digest: 'x',
            },
            meta: {},
        },
    });

    assert.match(text, /Other owners[^:]*: Nobody kept the parts\./i);
});

test('the dashboard says why there is nothing to hold what was sold against', async () => {
    const against = (current) => ({ '/dashboard': { data: { headline: { confirmed_orders: { current, previous: because('the time before'), percent: null, points: null, direction: null, favourable: null } }, position: {}, meta: finance().meta } } });

    assert.equal(times(await textOf('/', against(money('900.000'))), 'Nobody kept the time before.'), 1);
    assert.equal(times(await textOf('/', against(because('the orders'))), 'Nobody kept the time before.'), 1);
    // Where neither is known for one reason it stands in the place of the figure, and not a second time under it.
    assert.equal(times(await textOf('/', against(because('the time before'))), 'Nobody kept the time before.'), 1);
});

test('a product says why it is not known how much of it moved, where no day sold is drawn to say it under', async () => {
    const says = (id, type) => ({ id, label: id, label_ar: id, value_type: type, unit: null });
    const text = await textOf('/products/1', {
        '/products/1': {
            data: {
                id: 1, name: 'Invented scale', sku: 'X-1', type: 'consu', unit: 'Units', list_price: '1.000', currency: 'KWD', currency_decimals: 3, active: true, source: { companies: [] }, selling_companies: [],
                performance: {
                    state: 'ok', reason: null, metrics: ['revenue'], definitions: [says('revenue', 'money'), says('qty_delivered', 'quantity'), says('order_count', 'count')],
                    period: { revenue: because('the sales'), qty_delivered: because('the deliveries'), order_count: because('the sales') }, previous: {}, change: {},
                    comparison: { mode: 'previous_period', mode_label: { en: 'Previous period', ar: 'الفترة السابقة' }, range: null, comparable_length: true }, trend: { grain: 'day', metrics: ['revenue'], points: [] },
                },
            },
            meta: finance().meta,
        },
    }, 'en', { permissions: ['dashboard.view', 'products.view', 'sales.view', 'inventory.view'] });

    for (const what of ['the sales', 'the deliveries']) assert.equal(times(text, `Nobody kept ${what}.`), 1, `${what}: ${text}`);
});

test('what an estimate of the statement rests on is said when it is one alone, and when two of them rest on different things', async () => {
    const guess = (value, basis) => ({ state: 'estimated', value, currency: 'KWD', decimals: 3, basis, basis_ar: basis });
    const all = { ...finance().data.profitability, unclassified_expenses: money('0.000') };
    const one = await textOf('/finance', { '/finance': finance({ profitability: { ...all, cost_of_sales: guess('4.000', 'Two costs are not dated.') } }) });

    assert.match(one, /Cost of sales \(books\): Two costs are not dated\./);
    const two = await textOf('/finance', { '/finance': finance({ profitability: { ...all, cost_of_sales: guess('4.000', 'Two costs are not dated.'), operating_expenses: guess('5.000', 'One account has no kind.') } }) });
    assert.match(two, /Cost of sales \(books\): Two costs are not dated\./);
    assert.match(two, /Operating expenses[^:]*: One account has no kind\./);
});

test('who sees what was sold and nothing else is told by name that the books are withheld as well', async () => {
    const no = unavailable('not_permitted', 'You may not see this.', 'لا يحق لك.');
    const data = finance().data;
    const shut = (band) => Object.fromEntries(Object.entries(band).map(([key, one]) => [key, one.state ? no : one]));
    const text = await textOf('/finance', { '/finance': finance({ revenue: { net_invoiced_sales: money('1000.000'), credit_notes: money('1.000'), ledger_revenue: no }, profitability: shut(data.profitability), cash: { collections: money('10.000'), cash_position: no }, working_capital: shut(data.working_capital) }) });

    assert.match(text, /You may not see this\.\s*Revenue per (the )?ledger/i);
});

test('a stock that was not read for every company says so beside its value, and not only behind a mark', async () => {
    const unread = 'At least one of the accounts has never been read.';
    const part = (value, over = {}) => ({ state: 'estimated', value, basis: unread, basis_ar: unread, ...over });
    const text = await textOf('/inventory', { '/inventory': { data: { position: { stock_value: part('9.000', { currency: 'KWD', decimals: 3 }), estimated_stock_value: part('8.000', { currency: 'KWD', decimals: 3, basis: 'current_standard_cost', basis_ar: null }), quantity_on_hand: part('3'), products_in_stock: { state: 'ok', value: 2 } }, attention: {} }, meta: {} } });

    assert.match(text, /Stock value, Quantity on hand: At least one of the accounts has never been read\./);
    assert.equal(times(text, unread), 1);
});

const unread = 'At least one of the accounts has never been read.';
const partly = (value) => ({ state: 'estimated', value, currency: 'KWD', decimals: 3, basis: unread, basis_ar: unread });
const noRate = { state: 'unavailable', value: null, reason: 'no_rate', detail: 'No rate is known for the euro.', detail_ar: 'لا سعر معروف لليورو.' };
const party = (over) => ({ data: { id: 7, name: 'Northline', contacts: 1, recent_orders: [], recent_invoices: [], recent_bills: [], recent_payments: [], ...over }, meta: { currency: 'KWD', range: { start: '2026-12-01', end: '2026-12-31' } } });
const AGES = ['current', 'overdue_1_30', 'overdue_31_60', 'overdue_61_90', 'overdue_90_plus'];

test('a customer and a supplier say what their estimates rest on and why another figure is not known', async () => {
    const customer = await textOf('/customers/7', { '/customers/7': party({ open_balance: partly('9.000'), lifetime: { revenue: partly('80.000'), orders: 3 }, window: { revenue: partly('8.000'), invoiced: noRate, collected: partly('5.000') }, aging: null, payments_unavailable_reason: null }) });

    assert.equal(times(customer, unread), 1, customer);
    assert.equal(times(customer, 'No rate is known for the euro.'), 1, customer);
    const supplier = await textOf('/suppliers/7', { '/suppliers/7': party({ open_payable: partly('9.000'), lifetime: { committed: partly('80.000'), orders: 3 }, window: { committed: noRate, billed: partly('8.000'), paid: partly('5.000') }, open_commitments: {}, aging: null, payables_unavailable_reason: null }) });

    assert.equal(times(supplier, unread), 1, supplier);
    assert.equal(times(supplier, 'No rate is known for the euro.'), 1, supplier);
});

test('that nothing of a customer or a supplier is late is said by nobody who may not see what is owed', async () => {
    const no = { state: 'unavailable', value: null, reason: 'not_permitted' };
    const nought = Object.fromEntries(AGES.map((key) => [key, money('0.000')]));
    const standing = { segment: { state: 'ok', segment_label: 'Loyal', rule: 'Often', scores: { recency: 5, frequency: 5, monetary: 5 }, evidence: { days_since_order: 2, orders: 3, revenue: '80.000', currency: 'KWD' }, window: { start: '2026-01-01', end: '2026-12-31' } } };
    const lifetime = { revenue: money('80.000'), committed: money('80.000'), orders: 3 };
    const customer = (over) => textOf('/customers/7', { '/customers/7': party({ lifetime, window: {}, ...standing, payments_unavailable_reason: null, ...over }) });
    const supplier = (over) => textOf('/suppliers/7', { '/suppliers/7': party({ lifetime, window: {}, open_commitments: {}, ...over }) });

    assert.match(await customer({ open_balance: money('0.000'), aging: nought }), /No invoice is late/);
    assert.doesNotMatch(await customer({ open_balance: no, aging: null }), /No invoice is late/);
    assert.match(await supplier({ open_payable: money('0.000'), aging: nought, payables_unavailable_reason: null }), /none of their bills is late/);
    const shut = await supplier({ open_payable: no, aging: null, payables_unavailable_reason: 'not_permitted' });
    assert.doesNotMatch(shut, /none of their bills is late/);
    assert.match(shut, /No order waits to arrive\./);
});

test('the figure at the head of a register says what it rests on where it is an estimate', async () => {
    const points = ['2026-10-01', '2026-11-01'].map((bucket) => ({ bucket, count: 2, value: money('4.000') }));
    const text = await textOf('/orders', { '/orders': { data: [], meta: { total: 4 } }, '/sales': { data: { totals: { excluding_tax: partly('8.000') }, trend: { points } }, meta: {} } });

    assert.equal(times(text, unread), 1, text);
});

test('a purchase order that came or was billed otherwise than its word says shows by how much, and an unknown standing is named', async () => {
    const line = { id: 1, description: 'Gauze', quantity: '10', received: '12', billed: '7', unit_price: '1.000', subtotal: '10.000', currency: 'KWD' };
    const open = (over) => textOf('/purchase-orders/5', { '/purchase-orders/5': { data: { id: 5, number: 'P00005', state: 'purchase', currency: 'KWD', currency_decimals: 3, amount_untaxed: '10.000', amount_tax: '0.000', amount_total: '10.000', items: [line], ...over }, meta: {} } });
    const apart = await open({ receipt_status: 'full', invoice_status: 'invoiced' });

    assert.match(apart, /Received/);
    assert.match(apart, /Billed/);
    const unknown = await open({ receipt_status: null, invoice_status: null });
    assert.match(unknown, /Receipt —/);
    assert.match(unknown, /Billing —/);
});

test('a product without a course says in which units it was sold, and one place alone says what its count rests on', async () => {
    const define = (id, type) => ({ id, label: id, label_ar: id, value_type: type });
    const count = { state: 'estimated', value: '4', basis: unread, basis_ar: unread };
    const text = await textOf('/products/3', { '/products/3': { data: {
        id: 3, name: 'Gauze', sku: 'G-3', active: true, currency: 'KWD', quantity_on_hand: '4', is_storable: true,
        performance: {
            state: 'ok', definitions: [define('revenue', 'money'), define('qty_delivered', 'quantity')],
            period: { revenue: noRate, qty_delivered: { state: 'ok', value: '9', meta: { units: ['box', 'kg'] } } },
            trend: { grain: 'month', points: [] }, warehouses: { available: true, rows: [{ keys: { warehouse: 1 }, labels: { warehouse: 'Main' }, metrics: { stock_quantity: count, available_quantity: count } }], totals: null },
        },
    }, meta: { currency: 'KWD' } } }, 'en', { permissions: ['products.view', 'sales.view', 'inventory.view'] });

    assert.match(text, /box، kg/);
    assert.match(text, new RegExp(unread));
});
