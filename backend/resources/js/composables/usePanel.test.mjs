/* Which stretches a panel measured by the day asks for in days, how a bucket is named, and when a panel is asked for. */
import assert from 'node:assert/strict';
import test from 'node:test';
import { NOT_YET, openPage } from '../testing/openPage.mjs';

const { isWithinDays, nameOf, shortOf } = await import('./usePanel.js');

test('a payment has no hour, so a day of payments is asked for as a day', () => {
    const now = '2026-10-02';
    for (const range of ['today', 'yesterday', 'last_7_days', 'last_60_days', 'this_week', 'month_to_date', 'last_month', 'this_quarter']) assert.equal(isWithinDays({ range }, now), true, range);
    for (const range of ['last_90_days', 'last_365_days', 'last_quarter', 'last_year', 'this_year', 'year_to_date']) assert.equal(isWithinDays({ range }, now), false, range);
    assert.equal(isWithinDays({ range: 'year_to_date' }, '2027-01-01'), true);
    assert.equal(isWithinDays({ range: 'custom', start: '2026-12-29', end: '2026-12-29' }, now), true);
    assert.equal(isWithinDays({ range: 'custom', start: '2026-01-01', end: '2026-12-29' }, now), false);
});

test('an hour is named as a clock says it, a day by its date', () => {
    assert.deepEqual([nameOf('2026-12-29 14:00:00', 'hour', 'ar'), shortOf('2026-12-29 14:00:00', 'hour', 'en')], ['14:00', '14:00']);
    assert.equal(shortOf('2026-12-29 00:00:00', 'day', 'en'), '29 Dec');
});

test('what stands under the first screen is asked for right behind what leads it, and does not wait for its answer', async () => {
    const all = ['category_ranking', 'collection_trend', 'company_comparison', 'company_trend', 'customer_activity', 'revenue_by_country', 'sales_by_salesperson'];
    const refuses = () => new Response('{}', { status: 500 });
    for (const answer of [NOT_YET, refuses]) {
        const page = await openPage('/', { answers: { '/dashboard': answer }, otherwise: refuses });
        const paths = page.asked.map(({ path }) => path).filter((path) => path !== '/auth/me');
        page.close();
        assert.equal(paths[0], '/dashboard');
        assert.deepEqual(paths.filter((path) => path.startsWith('/statistics/panels/')).map((path) => path.split('/').pop()).sort(), all);
    }
});

test('the figure that leads a page is the first thing the page asks for, and a question of what stands under it comes behind it as a panel does', async () => {
    const refuses = () => new Response('{}', { status: 500 });
    const asks = async (path, answers) => {
        const page = await openPage(path, { answers, otherwise: refuses });
        const all = page.asked.map(({ method, path: at }) => `${method} ${at}`).filter((one) => one !== 'GET /auth/me');
        page.close();

        return all;
    };

    assert.equal((await asks('/finance', { '/finance': NOT_YET }))[0], 'GET /finance');
    const behind = await asks('/', { '/dashboard': NOT_YET });
    assert.deepEqual(behind.slice(0, 2), ['GET /dashboard', 'GET /insights']);
    assert.ok(behind.indexOf('POST /analytics/query') > 1);
});

test('a question the reader may not have answered is not put to the server, and its place is as after a refusal', async () => {
    const refuses = () => new Response('{}', { status: 500 });
    const asks = async (path, permissions) => {
        const page = await openPage(path, { permissions, otherwise: refuses });
        const all = page.asked.map(({ path: at }) => at);
        const said = page.text();
        page.close();

        return { panels: all.filter((at) => at.startsWith('/statistics/panels/')).map((at) => at.split('/').pop()).sort(), questions: all.filter((at) => at === '/analytics/query').length, said };
    };

    const seller = await asks('/', ['dashboard.view', 'sales.view']);
    assert.deepEqual([seller.panels, seller.questions], [['company_trend'], 0]);
    const chief = await asks('/', ['dashboard.view', 'sales.view', 'sales.view_customers', 'finance.view', 'finance.view_profit', 'products.view']);
    assert.deepEqual([chief.panels.length, chief.questions], [7, 1]);
    const bookkeeper = await asks('/finance', ['dashboard.view', 'finance.view']);
    assert.deepEqual([bookkeeper.panels, bookkeeper.questions], [['collection_trend', 'invoicing_trend'], 1]);
    // The engine itself has a door: who may see the money and may not open the engine is not sent to it.
    const accountant = await asks('/finance', ['finance.view', 'finance.view_expenses', 'finance.view_profit']);
    assert.deepEqual([accountant.panels, accountant.questions], [[], 0]);
    const lawyer = await asks('/finance', ['dashboard.view', 'legal.view']);
    assert.deepEqual([lawyer.panels, lawyer.questions], [[], 0]);
});
