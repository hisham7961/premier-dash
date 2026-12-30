/* The current of the money keeps its place while the countries are asked for, and is drawn where all of it adds up. */
import assert from 'node:assert/strict';
import test from 'node:test';
import { NOT_YET, openPage } from '../testing/openPage.mjs';

const money = (value, meta = {}) => ({ state: 'ok', value, currency: 'KWD', decimals: 3, meta });
const beside = (current) => ({ current, previous: current, percent: { state: 'ok', value: '0.00' }, direction: 'flat', favourable: true });
const home = {
    data: {
        headline: {
            confirmed_orders: beside(money('100.000')),
            net_invoiced_sales: beside(money('100.000')),
            gross_profit: beside(money('60.000', { cost_of_sales: '40.000', revenue: '100.000' })),
            net_profit: beside(money('50.000', { operating_expenses: '10.000', unclassified_expenses: '0.000' })),
        },
        meta: { companies: [1], reporting_currency: 'KWD', reporting_currency_decimals: 3 },
    },
};
const countries = (...rows) => ({ data: { rows: rows.map(([country, value]) => ({ keys: { country }, labels: { country }, metrics: { invoiced_total: money(value) } })), totals: {} } });
const refuses = () => new Response('{}', { status: 500 });

test('the current keeps its place while the countries are asked for, and leaves it where they do not come to the whole', async () => {
    const saysOf = async (answer) => {
        const page = await openPage('/', { answers: { '/dashboard': home, 'POST /analytics/query': answer }, otherwise: refuses });
        const text = page.text();
        page.close();

        return { place: text.includes('The current of money'), drawn: text.includes('Kuwait') };
    };

    assert.deepEqual(await saysOf(NOT_YET), { place: true, drawn: false });
    assert.deepEqual(await saysOf(countries(['KW', '70.000'], ['AE', '30.000'])), { place: true, drawn: true });
    assert.deepEqual(await saysOf(countries(['KW', '70.000'])), { place: false, drawn: false });
    assert.deepEqual(await saysOf(refuses), { place: false, drawn: false });
});
