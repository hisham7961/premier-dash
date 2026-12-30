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

test('what stands under the first screen is asked for once that has its answer, whatever the answer is', async () => {
    const first = ['collection_trend', 'company_trend'];
    const under = ['category_ranking', 'company_comparison', 'customer_activity', 'revenue_by_country', 'sales_by_salesperson'];
    const refuses = () => new Response('{}', { status: 500 });
    const panelsAsked = async (answer) => {
        const page = await openPage('/', { answers: { '/dashboard': answer }, otherwise: refuses });
        const names = page.asked.filter(({ path }) => path.startsWith('/statistics/panels/')).map(({ path }) => path.split('/').pop()).sort();
        page.close();

        return names;
    };

    assert.deepEqual(await panelsAsked(NOT_YET), first);
    assert.deepEqual(await panelsAsked(refuses), [...first, ...under].sort());
});

test('the figure that leads a page is the first thing the page asks for, and a question of what stands under it waits as a panel does', async () => {
    const refuses = () => new Response('{}', { status: 500 });
    const asks = async (path, answers) => {
        const page = await openPage(path, { answers, otherwise: refuses });
        const all = page.asked.map(({ method, path: at }) => `${method} ${at}`).filter((one) => one !== 'GET /auth/me');
        page.close();

        return all;
    };

    assert.equal((await asks('/finance', { '/finance': NOT_YET }))[0], 'GET /finance');
    const waits = await asks('/', { '/dashboard': NOT_YET });
    assert.deepEqual(waits.slice(0, 2), ['GET /dashboard', 'GET /insights']);
    assert.ok(!waits.includes('POST /analytics/query'));
    assert.ok((await asks('/', { '/dashboard': refuses })).includes('POST /analytics/query'));
});
