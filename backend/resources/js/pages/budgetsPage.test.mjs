/*
 * The budgets page: over and under a plan are not good and bad, and the figure, its colour and the word
 * beside it say the same.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { toneOfVariance } from '../lib/metric.js';
import { openPage } from '../testing/openPage.mjs';

const money = (value, state = 'ok') => ({ state, value, currency: 'KWD', decimals: 3 });
const unknown = { state: 'unavailable', value: null, reason: 'data_not_available' };

test('the direction of the plan judges a variance, and its sign never does', () => {
    // Under a plan to spend and over a plan to earn are welcome; the server says which is which.
    assert.equal(toneOfVariance(money('-100.000'), true), 'positive');
    assert.equal(toneOfVariance(money('-100.000'), false), 'danger');
    assert.equal(toneOfVariance(money('100.000'), true), 'positive');
    assert.equal(toneOfVariance(money('100.000'), false), 'danger');
    // What nobody judged, and what nobody knows, is coloured by nothing.
    assert.equal(toneOfVariance(money('-100.000'), null), 'neutral');
    assert.equal(toneOfVariance(unknown, false), 'neutral');
});

/** A month that came 100 under a plan of 1,000, and a year heading 1,200 under its own. */
const under = (measure, direction, welcome) => ({
    subject: { company_id: 1, company: 'First Trading', measure, measure_label: measure, measure_label_ar: measure, direction, scope: 'company', member_key: '1', period_type: 'month', fiscal_year: 2026, currency: 'KWD' },
    periods: [{
        id: 1, period: { type: 'month', start: '2026-11-01', end: '2026-11-30', days_total: 30, days_elapsed: 30, is_complete: true, is_future: false },
        budget: money('1000.000'), actual: money('900.000'), variance: money('-100.000'), favourable: welcome, expected_to_date: null, status: 'met', note: null,
    }],
    year: {
        fiscal_year: 2026, periods_budgeted: 12, days_elapsed: 334, days_total: 365, budget: money('12000.000'), actual_to_date: money('9900.000'),
        remaining: money('2100.000'), forecast: money('10800.000', 'estimated'), forecast_variance: money('-1200.000', 'estimated'), forecast_favourable: welcome,
    },
});

for (const [direction, welcome, tone, word] of [['spend', true, 'positive', 'Favourable'], ['earn', false, 'danger', 'Unfavourable']]) {
    test(`a plan to ${direction} that came short is shown as ${word.toLowerCase()}, figure and word alike`, async () => {
        const page = await openPage('/budgets', {
            answers: { '/budgets': { data: [under('operating_expenses', direction, welcome)], meta: {} }, '/budgets/measures': { data: [], meta: {} } },
        });
        const classed = (start) => page.all('span').filter((span) => new RegExp(`\\b${start}`).test([span.props.class].flat().join(' ')));
        const falls = classed('fig--').filter((span) => /[-−\u2212](100|1,200)\.000/.test(span.text()));

        assert.equal(falls.length, 2, page.text());
        for (const fall of falls) assert.match([fall.props.class].flat().join(' '), new RegExp(`fig--${tone}`));
        const words = classed('verdict--');
        assert.equal(words.length, 2);
        for (const said of words) {
            assert.match([said.props.class].flat().join(' '), new RegExp(`verdict--${tone}`));
            assert.ok(said.text().endsWith(word), said.text());
        }
        page.close();
    });
}

test('each period says how much of its plan is reached, and one that is still to come says nothing of days that passed', async () => {
    const reached = (value) => ({ state: 'ok', value, kind: 'percentage' });
    const [earned, spent] = [under('total_sales', 'earn', false), under('operating_expenses', 'spend', true)];
    earned.periods[0] = { ...earned.periods[0], achievement_percent: reached('90.0'), consumption_percent: unknown };
    spent.periods[0] = { ...spent.periods[0], period: { ...spent.periods[0].period, days_elapsed: 12, is_complete: false }, achievement_percent: unknown, consumption_percent: reached('81.5') };
    spent.periods.push({
        ...spent.periods[0], id: 2, period: { type: 'month', start: '2026-12-01', end: '2026-12-31', days_total: 31, days_elapsed: 0, is_complete: false, is_future: true },
        actual: unknown, variance: unknown, consumption_percent: unknown,
    });
    const page = await openPage('/budgets', { answers: { '/budgets': { data: [earned, spent], meta: {} }, '/budgets/measures': { data: [], meta: {} } } });
    const said = page.text();

    assert.match(said, /90\.0% of the plan/);
    assert.match(said, /81\.5% of the plan/);
    assert.equal(said.match(/% of the plan/g).length, 2, said);
    assert.match(said, /12 of 30 days/);
    assert.doesNotMatch(said, /of 31 days/);
    page.close();
});

test('the company of a plan is named where several are chosen at the top, though one alone has a plan', async () => {
    const textFor = async (companies) => {
        const page = await openPage('/budgets', { companies, answers: { '/budgets': { data: [under('total_sales', 'earn', false)], meta: {} }, '/budgets/measures': { data: [], meta: {} } } });
        const said = page.text();
        page.close();

        return said;
    };

    assert.match(await textFor([{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }]), /total_sales, First Trading/);
});

test('nobody is told that no budget is past its plan where one of them could not be judged', async () => {
    const textFor = async (over) => {
        const plan = under('total_sales', 'earn', false);
        plan.periods[0] = { ...plan.periods[0], ...over };
        const page = await openPage('/budgets', { answers: { '/budgets': { data: [plan], meta: {} }, '/budgets/measures': { data: [], meta: {} } } });
        const said = page.text();
        page.close();

        return said;
    };

    assert.match(await textFor({}), /No budget is past its plan/);
    assert.doesNotMatch(await textFor({ status: 'unknown', actual: unknown, variance: unknown }), /No budget is past its plan/);
});

test('the sign of something done stands only before a sentence that says nothing waits', async () => {
    const signOf = async (over) => {
        const plan = under('total_sales', 'earn', false);
        plan.periods[0] = { ...plan.periods[0], ...over };
        const page = await openPage('/budgets', { answers: { '/budgets': { data: [plan], meta: {} }, '/budgets/measures': { data: [], meta: {} } } });
        const line = page.all('p').find((one) => /needs__nothing|needs__rests/.test(String(one.props.class)));
        const drawn = JSON.stringify((/rests/.test(String(line.props.class)) ? page.all('h2').find((one) => /needs__name/.test(String(one.props.class))) : line).all('path').map(({ props }) => props.d));
        page.close();

        return drawn;
    };

    assert.notEqual(await signOf({ status: 'unknown', actual: unknown, variance: unknown }), await signOf({}));
});
