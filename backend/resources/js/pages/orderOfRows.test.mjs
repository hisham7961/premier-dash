/*
 * A heading of a table is pressed: the server is asked for that order in a word it knows, and the table says which
 * order it stands in.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { visit } from '../testing/visit.mjs';

const REVENUE = { id: 'revenue', label: 'Revenue', label_ar: 'الإيراد', description: 'What was sold.', description_ar: 'ما بيع.', group: 'sales', value_type: 'money', unit: 'money', aggregation: 'additive', totals_by_sum: true, sortable: true, responds_to_tax_switch: true, tax_basis: 'net', dimensions: ['customer'] };
const ORDERS = { ...REVENUE, id: 'order_count', label: 'Orders', label_ar: 'الطلبات', value_type: 'integer', unit: 'count', responds_to_tax_switch: false, tax_basis: null };
const money = (value) => ({ value, state: 'available', currency: 'KWD' });
const named = (name, value) => ({ keys: { customer: name }, labels: { customer: name }, bucket: null, metrics: { revenue: money(value) } });
const answer = (over = {}) => ({
    data: { rows: [named('Example Pharmacy', '12.500'), named('Sample Clinic', '7.250')], totals: { revenue: money('19.750') }, metrics: ['revenue'], total_groups: 2 },
    meta: { kind: 'analysis', available: true, currency: 'KWD', currency_decimals: 3, tax: 'excluding', grain: null, dimensions: ['customer'], definitions: [REVENUE], sources: {}, range: { start: '2026-12-01', end: '2026-12-22' }, total: 2, page: 1, current_page: 1, per_page: 25, last_page: 1, sort: null, direction: 'desc', ...over },
});
const series = { data: { rows: [{ keys: {}, labels: {}, bucket: '2026-11-01', metrics: { revenue: money('12.500') } }, { keys: {}, labels: {}, bucket: '2026-12-01', metrics: { revenue: money('7.250') } }], totals: { revenue: money('19.750') }, metrics: ['revenue'], total_groups: 2 }, meta: { ...answer().meta, grain: 'month', dimensions: [] } };

/** The headings of the table that say which order they stand in. */
const orders = (page) => Object.fromEntries(page.all('th').filter((one) => one.props['aria-sort']).map((one) => [one.text().trim(), one.props['aria-sort']]));
const lastTo = (page, path) => page.asked.findLast((one) => one.path === path);

test('the rows of a report are ordered by what each is, by its name or by its day', async () => {
    const entry = (id) => ({ id, label: id, label_ar: id, description: '', description_ar: '', kind: 'analysis', available: true, formats: ['csv'], columns: [], filters: ['period'], dimensions: ['customer'], optional_dimensions: [], visualisation: 'table' });
    const answers = {
        '/reports': { data: [{ id: 'sales', label: 'Sales', label_ar: 'المبيعات', reports: [entry('by_customer'), entry('by_month')] }], meta: {} }, '/reports/saved': { data: [] }, '/reports/schedules': { data: [] },
        '/reports/by_customer': ({ query }) => answer({ sort: query.get('sort') ?? 'revenue', direction: query.get('direction') ?? 'desc' }),
        '/reports/by_month': ({ query }) => ({ ...series, meta: { ...series.meta, sort: query.get('sort'), direction: query.get('direction') ?? 'desc' } }),
    };

    await visit('/reports?report=by_customer', answers, {}, async (page) => {
        assert.deepEqual(orders(page), { Customer: 'none', 'Revenue (KWD)': 'descending' });
        await page.click('Customer');
        assert.deepEqual([lastTo(page, '/reports/by_customer').query.get('sort'), orders(page)], ['label', { Customer: 'descending', 'Revenue (KWD)': 'none' }]);
        // Pressed once more it turns round, as every other heading does.
        await page.click('Customer');
        assert.deepEqual([lastTo(page, '/reports/by_customer').query.get('direction'), orders(page).Customer], ['asc', 'ascending']);
    });

    await visit('/reports?report=by_month', answers, {}, async (page) => {
        await page.click('Period');
        assert.deepEqual([lastTo(page, '/reports/by_month').query.get('sort'), orders(page).Period], ['time', 'descending']);
    });
});

test('a question of one\'s own says which order it stands in, and asks for the one that is chosen', async () => {
    const answers = {
        '/analytics/metrics': { data: [REVENUE, ORDERS], meta: {} },
        '/analytics/dimensions': { data: [{ id: 'customer', label: 'Customer', label_ar: 'العميل', available: true }], meta: { grains: [{ id: 'month', en: 'Month', ar: 'شهر' }] } },
        '/saved-analyses': { data: [] },
        'POST /statistics/explore': ({ body }) => (body.definition.grain ? series : answer()),
    };
    const asked = (page) => lastTo(page, '/statistics/explore').body.definition;

    await visit('/explorer', answers, {}, async (page) => {
        const sorts = () => page.all('select').map((one) => [one.value, one.options.map((option) => option.text())]).find(([, options]) => options.includes('Revenue') && !options.includes('Highest first'));
        await page.click('Revenue');
        assert.deepEqual(sorts(), ['revenue', ['Revenue']]);
        await page.click('Customer');
        // Nothing was chosen, so it stands by its first figure, and says so.
        assert.deepEqual(sorts(), ['revenue', ['Name', 'Revenue']]);
        await page.click('Run');
        assert.deepEqual([asked(page).sort, orders(page)['Revenue (KWD)']], [null, 'descending']);

        await page.fill('Sort by', 'label');
        await page.click('Run');
        assert.deepEqual([asked(page).sort, orders(page).Customer], ['label', 'descending']);

        await page.fill('Bucket by', 'month');
        assert.deepEqual(sorts(), ['label', ['Period', 'Name', 'Revenue']]);
        await page.click('Run');
        await page.click('Period');
        assert.equal(asked(page).sort, 'time');

        // Without the months there are no days to go by, and it goes back to the first figure.
        await page.fill('Bucket by', '');
        assert.deepEqual(sorts(), ['revenue', ['Name', 'Revenue']]);
        await page.click('Run');
        assert.equal(asked(page).sort, null);
    });
});

test('the batches in stock are ordered by the day each expires', async () => {
    const lot = { id: 4, lot: 'LOT-0004', company_id: 1, product: { id: 9, name: 'Example Hand Gel' }, expiry_date: '2027-03-01', days_remaining: 69, quantity: '12.000' };
    const list = (rows) => ({ query }) => ({ data: rows, meta: { total: rows.length, current_page: 1, last_page: 1, per_page: 25, sort: query.get('sort'), direction: query.get('direction') } });

    const answers = {
        '/inventory': { data: { state: 'unknown' }, meta: {} }, '/inventory/lots': list([lot]), '/inventory/warehouses': { data: [] }, '/inventory/by-item': list([]), '/inventory/balances': list([]),
        '/analytics/metrics': { data: [], meta: {} }, '/kpis/definitions': { data: [], meta: {} },
    };

    await visit('/stock', answers, {}, async (page) => {
        // Each view says how many it holds.
        await page.click('Batches 1');
        assert.match(page.text(), /Mar 1, 2027/);
        assert.deepEqual([lastTo(page, '/inventory/lots').query.get('sort'), orders(page).Expiry], ['expiry', 'ascending']);
        await page.click('Expiry');
        assert.deepEqual([lastTo(page, '/inventory/lots').query.get('sort'), lastTo(page, '/inventory/lots').query.get('direction')], ['expiry', 'desc']);
    });
});
