/*
 * What the pages one asks with say in the states a tour does not meet: a figure of a simulation that is not known, statistics
 * whose answers do not come, subscriptions whose days ahead do not answer, and dashboards that are not there yet.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../testing/openPage.mjs';
import { enterpriseCenter } from '../testing/enterprise.mjs';
import { money, unavailable } from '../testing/legal.mjs';

const wrong = () => { throw new Error('this does not answer'); };
const plain = (page) => page.text().replace(/[\u2066-\u2069]/g, '').replace(/\s+/g, ' ');
const read = (name) => JSON.parse(readFileSync(new URL(`../../../../tools/screens/fixtures/${name}.json`, import.meta.url)));

test('a simulation says why a figure it could not work out is not known, and which way the cash goes', async () => {
    const supposed = (value, also = '') => ({ ...money(value), state: 'estimated', basis: `Supposed from the levers.${also}`, basis_ar: 'مفترض.' });
    const unread = 'One account was never read.';
    const answer = { data: {
        baseline: { revenue: money('100.000'), cost_of_sales: { ...money('40.000'), state: 'estimated', basis: unread, basis_ar: unread }, operating_expenses: unavailable('no_account_mapping', 'No account is called an expense.') },
        scenario: { revenue: supposed('110.000'), cost_of_sales: supposed('44.000', ` ${unread}`), operating_expenses: null },
        impact: { revenue: { change: supposed('10.000'), change_percent: { state: 'estimated', value: '10.00', basis: 'x y' } } },
        cash_flow_impact: { eventual_cash_change: supposed('8.000'), is_dated: false, why: 'Nobody knows the day.', why_ar: '' },
        break_even: { revenue: unavailable('missing_cost', 'The margin is nought, so no revenue covers the costs.'), distance: unavailable('missing_cost', 'The margin is nought, so no revenue covers the costs.'), assumes: 'The mix stays.', assumes_ar: '' },
    } };
    const page = await openPage('/what-if', { answers: {
        '/analytics/what-if/levers': { data: [{ lever: 'sales_volume', modelled: true, en: 'Sales volume', ar: 'حجم المبيعات' }], meta: { limit_percent: 500, requires_volume: [] } },
        '/enterprise/center': { data: { on: false, companies: [], areas: [] } }, 'POST /analytics/what-if': answer,
    } });
    try {
        await page.click('Sales volume, +10%');
        const text = plain(page);
        assert.match(text, /The margin is nought, so no revenue covers the costs\./);
        assert.match(text, /No account is called an expense\./);
        assert.match(text, /\+8\.000/);
        assert.equal(text.split(unread).length - 1, 1, 'what a line rests on beyond the levers is read, once');
        assert.match(text, /Cost of sales: One account was never read\./i);
    } finally {
        page.close();
    }
});

test('how far back the statistics reach is said where none of their answers has come', async () => {
    const sections = { data: [{ id: 'sales', label: 'Sales', label_ar: 'المبيعات', description: 'What was sold.', description_ar: '', panels: [{ id: 'one', label: 'One', label_ar: '', visualisation: 'table' }] }], meta: { coverage: { earliest: '2023-02-03', latest: '2026-12-01', full_range: { start: '2023-02-03', end: '2026-12-01' } } } };
    const page = await openPage('/statistics', { answers: { '/statistics': sections, '/statistics/panels/one': wrong }, otherwise: { data: [], meta: {} } });
    const text = plain(page);
    page.close();

    assert.match(text, /Data available from Feb 3, 2023/);
});

const range = (over) => ({ state: 'covered', days_observed: 29, gap_days: 2, detail: null, detail_ar: null, ...over });
const coverage = (over) => ({ data: { for_range: range(over), connections: [] }, meta: { periods: [] } });

test('how many days the subscriptions were looked at is said on every view, and how many are missing where nothing can be compared', async () => {
    const open = (over) => openPage('/subscriptions', { answers: { '/analytics/subscriptions/coverage': coverage(over), '/analytics/subscriptions/movement': { data: { available: false, basis: 'Two days are needed.' } } }, otherwise: { data: {}, meta: {} } });
    const page = await open({});
    try {
        assert.match(plain(page), /2 days missing/);
        await page.click('Cohorts');
        assert.match(plain(page), /29 days observed/);
    } finally {
        page.close();
    }
});

test('the days ahead can be changed where the renewals of one choice do not answer', async () => {
    const asked = [];
    const page = await openPage('/subscriptions', { answers: { '/analytics/subscriptions/coverage': coverage({}), '/analytics/subscriptions/renewals': (request) => { asked.push(String(request.url ?? request.path)); return wrong(); } }, otherwise: { data: {}, meta: {} } });
    try {
        await page.click('Renewals');
        assert.match(plain(page), /Try again|Retry/i);
        const before = asked.length;
        await page.click('90 days');
        assert.equal(asked.length, before + 1);
    } finally {
        page.close();
    }
});

const [list, one, render, catalogue, metrics] = ['dashboards', 'dashboard-show', 'dashboard-render', 'dashboard-catalogue', 'analytics-metrics'].map(read);
const dashboards = (answers) => openPage('/dashboards', {
    companies: [{ id: 1, name: 'First Trading' }],
    answers: { '/dashboards': list, '/dashboards/1': one, '/dashboards/2': one, '/dashboards/1/render': render, '/dashboards/2/render': render, '/dashboards/catalogue': catalogue, '/analytics/metrics': metrics, 'POST /analytics/query': { data: { rows: [], totals: {} }, meta: { definitions: [] } }, ...answers },
    otherwise: { data: [], meta: {} },
});

test('a dashboard can be begun while the list of them does not answer, and where no template has come', async () => {
    for (const answers of [{ '/dashboards': wrong }, { '/dashboards': { data: [] }, '/dashboards/catalogue': wrong }]) {
        const page = await dashboards(answers);
        try {
            await page.click('New dashboard');
            assert.match(plain(page), /Start with it/);
        } finally {
            page.close();
        }
    }
});

test('a dashboard whose figures do not come can be arranged, saved and left as it was', async () => {
    const page = await dashboards({ '/dashboards/1/render': wrong });
    try {
        await page.click('Arrange');
        assert.match(plain(page), /Discard/);
        await page.click('Discard');
        assert.match(plain(page), /Try again|Retry/i);
    } finally {
        page.close();
    }
});

test('a part that is closed to a reader says what it is as well', async () => {
    const shut = structuredClone(catalogue);
    const kind = shut.data.widgets.find(({ shape }) => shape === 'query');
    Object.assign(kind, { permitted: false, description: 'What this part would draw.' });
    const page = await dashboards({ '/dashboards/catalogue': shut });
    try {
        await page.click('Arrange');
        assert.match(plain(page), /Closed to you ?What this part would draw\./);
    } finally {
        page.close();
    }
});

test('a panel that was carried into the Explorer and did not come is asked for again', async () => {
    let asked = 0;
    const page = await openPage('/explorer?panel=one', { answers: { '/statistics/panels/one': () => { asked += 1; return wrong(); }, '/saved-analyses': { data: [] }, '/analytics/metrics': metrics, '/analytics/dimensions': { data: [], meta: { grains: [] } } }, otherwise: { data: [], meta: {} } });
    try {
        assert.equal(asked, 1);
        await page.click('Try again');
        assert.equal(asked, 2);
    } finally {
        page.close();
    }
});

test('the company of a question can be changed where the question does not come for the one that is chosen', async () => {
    const at = '/enterprise/views/what-if';
    const model = { key: 'marketing_budget', version: 1, title: { key: 'x', text: 'What does another budget bring?', text_ar: 'x' }, takes_several: true };
    const page = await openPage('/what-if?model=marketing_budget&companies=7', { answers: {
        '/enterprise/center': enterpriseCenter(), '/analytics/what-if/levers': { data: [], meta: {} },
        [at]: { data: { models: [model], scenarios: [], companies: [], left_out: [] } }, [`${at}/models/marketing_budget`]: wrong,
    }, otherwise: { data: [], meta: {} } });
    try {
        const text = plain(page);
        assert.match(text, /Try again|Retry/i);
        assert.match(text, /Rosalie Trading ?Gulf Harbour/);
    } finally {
        page.close();
    }
});
