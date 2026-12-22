/*
 * A scenario of the compliance simulator laid beside the bills: asked for in the address, listed
 * with what is counted of it, taken off again, and never left out without a word.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { estimate, money, unavailable } from '../testing/legal.mjs';

const NO_DAY = ['They are paid through the year, and no rule here says on which days.', 'تُدفع خلال السنة، ولا قاعدة هنا تحدّد الأيام.'];
const SUPPOSED = { code: 'a_scenario_is_supposed', en: 'The scenario you added is a supposition.', ar: 'السيناريو الذي أضفته افتراض.' };

const item = (over) => ({
    key: 'duty', label: 'Customs duty', label_ar: 'الرسوم الجمركية', amount: estimate('9250.00'), counted: estimate('757.026'),
    counted_at_the_top_of_its_range: false, on: '2027-02-05', placement: 'in_window', why_undated: null, why_undated_ar: null, ...over,
});

const inDirhams = (value) => ({ ...estimate(value), currency: 'AED', decimals: 2 });

const plan = (over = {}) => ({
    id: 3, name: 'A container through Jebel Ali', scenario_type: 'import', expected_out: estimate('1551.902'), undated: 1, outside: 0, converted_on: '2026-12-22', stratum: 'assumed',
    items: [
        item({ amount: inDirhams('9250.00') }),
        item({ key: 'import_tax', label: 'Tax on importing', label_ar: 'ضريبة الاستيراد', amount: inDirhams('9712.50'), counted: estimate('794.876') }),
        item({ key: 'employer', label: 'Employer contributions', label_ar: 'اشتراكات صاحب العمل', amount: inDirhams('85560.00'), counted: estimate('7002.281'), on: null, placement: 'undated', why_undated: NO_DAY[0], why_undated_ar: NO_DAY[1] }),
    ],
    ...over,
});

const bucket = { bucket: '2027-01-30', opening: money('900.000'), inflow: money('0.000'), outflow: money('100.000'), closing: money('800.000'), supposed_outflow: estimate('1551.902'), closing_with_assumptions: money('-751.902') };

function statement(scenario = null) {
    return {
        data: {
            horizon: { as_of: '2026-12-22', to: '2027-03-21', days: 90, grain: 'week' }, basis: 'expected', scenario: 'base',
            opening_cash: money('900.000'), closing_cash: money('800.000'), minimum_cash: money('800.000'), minimum_on: '2027-01-30', first_shortfall: null,
            has_assumptions: scenario !== null, closing_cash_with_assumptions: money('-751.902'), minimum_cash_with_assumptions: money('-751.902'), shortfall_only_with_assumptions: scenario !== null,
            buckets: [bucket], inputs: { legal_scenario: scenario },
            warnings: [{ code: 'no_sales_are_forecast', en: 'No sales are forecast.', ar: 'لا توقّع للمبيعات.' }, ...(scenario ? [SUPPOSED] : [])],
        },
        meta: { currency: 'KWD', horizon_presets: [30, 60, 90], bases: ['confirmed', 'expected'], scenarios: ['base'], strata: {} },
    };
}

const answers = (scenario) => ({
    '/analytics/cash-flow': ({ query }) => (query.get('legal_scenario') ? statement(scenario) : statement()),
    '/analytics/cash-flow/assumptions': { data: [], meta: {} },
});
const refused = (status, body) => ({ ...answers(), '/analytics/cash-flow': ({ query }) => (query.get('legal_scenario') ? new Response(JSON.stringify(body), { status }) : statement()) });
const askedOf = (page) => page.asked.filter(({ path }) => path === '/analytics/cash-flow').map(({ query }) => [query.get('legal_scenario'), query.get('horizon')]);

test('a scenario is laid beside the bills with what is counted of it, and can be taken off', async () => {
    const page = await openPage('/cash-flow?scenario=3', { answers: answers(plan()) });
    try {
        const text = page.text();
        assert.match(text, /A container through Jebel Ali/);
        assert.match(text, /Customs duty\n?Feb 05, 2027\n?9,250\.00 ?AED\n?757\.026 ?KWD/);
        assert.match(text, /Employer contributions\n?No date\n?85,560\.00 ?AED\n?Not counted/);
        assert.match(text, /Counted in this statement\n?1,551\.902 ?KWD/);
        assert.match(text, /Employer contributions: They are paid through the year/);
        assert.match(text, /Converted at the exchange rates of Dec 22, 2026\./);
        assert.equal(text.split('The scenario you added is a supposition.').length - 1, 1);
        assert.match(text, /Closing balance\n?Closing with assumptions\n?Jan 30, 2027/);
        assert.match(text, /800\.000 ?KWD\n?−751\.902 ?KWD/);

        await page.click('Take it off');
        assert.doesNotMatch(page.text(), /Jebel Ali|supposition/);
        assert.deepEqual(askedOf(page), [['3', '90'], [null, '90']]);
        assert.equal(page.where().fullPath, '/cash-flow');
    } finally {
        page.close();
    }
});

test('in Arabic its figures stand still and its reasons are in Arabic', async () => {
    const beyond = plan({ items: [item({ placement: 'beyond_the_horizon', on: '2027-05-01' }), item({ key: 'rent', amount: unavailable('not_permitted'), counted: unavailable('not_permitted') })] });
    const page = await openPage('/cash-flow?scenario=3', { locale: 'ar', answers: answers(beyond) });
    try {
        assert.match(page.text(), /بعد نهاية هذا البيان/);
        assert.match(page.text(), /السيناريو الذي أضفته افتراض\./);
        assert.deepEqual(page.driftingFigures(), []);
    } finally {
        page.close();
    }
});

test('a scenario that cannot be laid in is said to be missing, and the statement waits to be asked without it', async () => {
    const why = 'A rule has been replaced since this was worked out: Customs duty.';
    const stopped = { error: 'unprocessable', message: why, message_ar: 'استُبدلت قاعدة.', problems: ['a_pinned_rule_version_is_no_longer_in_force'], details: [{ code: 'a_pinned_rule_version_is_no_longer_in_force', en: why, ar: 'استُبدلت قاعدة.' }] };

    for (const [status, body, reason] of [[422, stopped, why], [404, { error: 'not_found', message: 'That does not exist.' }, 'or it is about a company you are not viewing now.']]) {
        const page = await openPage('/cash-flow?scenario=13', { answers: refused(status, body) });
        try {
            assert.match(page.text(), /This scenario cannot be laid beside your bills/);
            assert.ok(page.text().includes(reason));
            assert.doesNotMatch(page.text(), /Lowest cash balance/);

            await page.click('Show the statement without it');
            assert.match(page.text(), /Lowest cash balance/);
        } finally {
            page.close();
        }
    }
});

test('a statement nobody added a scenario to asks for none', async () => {
    const page = await openPage('/cash-flow', { answers: answers() });
    try {
        assert.deepEqual(askedOf(page), [[null, '30']]);
        assert.doesNotMatch(page.text(), /Closing with assumptions/);
    } finally {
        page.close();
    }
});
