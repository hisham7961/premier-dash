/* Budgets in versions: what waits, holds and has none yet, how one is written in two steps, revised, asked for and thrown away, and who may. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { periodsFrom, toWrite } from '../../../lib/enterprise/planning.js';

const said = (text) => ({ key: 'x', text, text_ar: `ع ${text}` });
const word = (value, title) => ({ value, title: said(title) });
const names = (en) => ({ en, ar: `ع ${en}` });
const budgets = '/enterprise/companies/7/budgets';
const about = { measure: 'ad_spend', scope: 'company', books: 1, member: null, period_type: 'quarter', starts_on: '2026-04-01', currency: 'KWD' };
const budget = (id, over = {}) => ({
    id, number: 1, measure: 'ad_spend', figure: names('Ad spend'), direction: 'spend', scope: word('company', 'The whole company'), member: '1', label: names('Invented Trading'), books: 1, period_type: word('quarter', 'Quarters'), starts_on: '2026-04-01', ends_on: '2027-03-31',
    spread: word('even', 'Spread evenly'), currency: 'KWD', decimals: 3, basis: word('recognised', 'Recognised'), tax: said('Whether tax is in it is not said by its source'), total: '4000.000000', alert_at_percent: 80, minds_the_pace: true, why: 'The plan of the year', state: word('approved', 'Approved'),
    was_there: false, written_by: 'First Person', asked_by: 'First Person', asked_at: '2026-04-02T08:00:00Z', decided_by: 'Second Person', decided_at: '2026-04-03T08:00:00Z', last_answer: null, holds_from: '2026-04-01', replaced_at: null, approval_id: null, lock_version: 2, versions: 1, holds: null, ...over,
});
const draft = { state: word('draft', 'Draft'), asked_by: null, asked_at: null, decided_by: null, decided_at: null, holds_from: null };
const periods = (amounts, holds) => amounts.map((amount, at) => ({ start: ['2026-04-01', '2026-07-01', '2026-10-01', '2027-01-01'][at], end: ['2026-06-30', '2026-09-30', '2026-12-31', '2027-03-31'][at], amount, pieces: null, holds: holds ? { amount: holds[at], version: at === 0 ? 1 : 2 } : null }));
const full = (one, its, over = {}) => ({ ...one, covers: null, about, ground: null, rates: { USD: '0.307' }, counts: null, may_count: null, periods: its, versions: [{ ...one, periods: its }], ...over });
const choices = {
    measures: [{ value: 'ad_spend', title: names('Ad spend'), direction: 'spend', basis: said('Recognised'), tax: said('Not said'), pieces: null, scopes: ['company', 'department'], dimensions: ['campaign'] }],
    scopes: [{ ...word('company', 'The whole company'), is_made_of_members: false }, { ...word('department', 'Department'), is_made_of_members: true }], dimensions: [word('campaign', 'Campaigns')], members: [{ value: '1/c-1', title: names('Spring') }, { value: '1/c-2', title: names('Autumn') }],
    books: [{ value: 1, title: 'Invented Trading' }], period_types: [word('month', 'Months'), word('quarter', 'Quarters')], spreads: [word('even', 'Spread evenly'), word('by_hand', 'Written by hand')], starts_on: '2026-04-01', currency: 'KWD',
};
const open = (address, answers, rest = {}) => openPage(`/enterprise/budgets${address}?entity=7`, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());
const says = (page, ...words) => { for (const one of words) assert.ok(read(page).includes(one), `${one} in ${read(page).slice(-1200)}`); };

test('a year is cut into its periods, over the turn of a year too', () => {
    assert.deepEqual(periodsFrom('2026-04-01', 'quarter'), [['2026-04', '2026-06'], ['2026-07', '2026-09'], ['2026-10', '2026-12'], ['2027-01', '2027-03']]);
    assert.equal(periodsFrom('2026-11-01', 'month')[3][0], '2027-02');
    assert.deepEqual(toWrite({ periods: [1, 2], typed: { spread: 'by_hand', total: '9', amount_0: '1', amount_1: '2', pieces_0: '5', pieces_1: '6', why: 'w', currency: 'KWD', alert_at_percent: '90', minds_the_pace: 'no' } }), { spread: 'by_hand', currency: 'KWD', why: 'w', amounts: ['1', '2'], alert_at_percent: 90, minds_the_pace: false });
});

test('what waits, what holds and what has no version yet stand apart', async () => {
    const page = await open('', { [budgets]: { data: [budget(1, { number: 2, state: word('asked', 'Waits for approval'), decided_by: null, approval_id: 5, holds: { id: 9, number: 1, total: '3000.000000' } }), budget(2)], meta: { may_plan: false, not_yours: 2, by_hand: [
        { key: 'h', figure: names('Rent'), scope: word('company', 'The whole company'), label: names('Invented Trading'), period_type: word('month', 'Months'), starts_on: '2026-01-01', currency: 'KWD', decimals: 3, total: '1200.000', about },
    ] } } });
    says(page, 'Waits for approval', 'Version 1 holds: 3,000.000 KWD', 'Approved by Second Person', '4,000.000', 'Without versions', 'Rent', 'you have no right to see: 2');
    assert.ok(!read(page).includes('Write a revision'));
    page.close();
});

test('budgets on figures a reader may not see are told as such, and never as if nobody had written one', async () => {
    const page = await open('', { [budgets]: { data: [], meta: { may_plan: false, not_yours: 2, by_hand: [] } } });
    says(page, 'Budgets on figures you have no right to see: 2.');
    assert.doesNotMatch(read(page), /No budget yet|With an approved budget/);
    assert.equal(read(page).match(/Budgets on figures you have no right to see/g).length, 1);
    page.close();
});

test('a department is written in two steps: what it is made of, and then its amounts', async () => {
    const sent = [];
    const page = await open('', { [budgets]: { data: [], meta: { may_plan: true, not_yours: 0, by_hand: [] } }, [`${budgets}/choices`]: { data: choices }, [`POST ${budgets}`]: ({ body }) => { sent.push(body); return { data: budget(4, draft) }; }, [`${budgets}/4`]: { data: full(budget(4, draft), periods(['1', '1', '1', '1'])), meta: { may_plan: true } } });
    says(page, 'No budget yet');
    await page.click('Write a budget');
    await page.fill('Figure', 'ad_spend');
    await page.fill('What it covers', 'department');
    await page.fill('Made up of', 'campaign');
    await page.fill('Periods', 'quarter');
    await page.click('Next');
    says(page, 'It is a draft until you ask');
    // What it is made of is asked for as it was answered, beside whose budget it is.
    const again = page.asked.filter(({ path }) => path === `${budgets}/choices`).at(-1).query;
    assert.deepEqual(['measure', 'scope', 'dimension'].map((key) => again.get(key)), ['ad_spend', 'department', 'campaign']);
    await page.fill('Name', 'Online');
    await page.fill('Spring', true);
    await page.fill('How it is spread', 'by_hand');
    says(page, 'Amount, Apr – Jun 2026');
    for (const [at, span] of ['Apr – Jun 2026', 'Jul – Sep 2026', 'Oct – Dec 2026', 'Jan – Mar 2027'].entries()) await page.fill(`Amount, ${span}`, String(at + 1));
    // What the four come to stands under them before anything is saved.
    says(page, 'Amount of the year: 10 KWD');
    await page.fill('Why', 'What was agreed');
    await page.click('Save the draft');
    page.close();
    assert.equal(sent.length, 1);
    assert.deepEqual([sent[0].measure, sent[0].scope, sent[0].dimension, sent[0].member, sent[0].members, sent[0].amounts, sent[0].starts_on], ['ad_spend', 'department', 'campaign', 'Online', ['1/c-1'], ['1', '2', '3', '4'], '2026-04-01']);
});

test('of a company with several books they are asked for only where the figure is read from them', async () => {
    const several = {
        ...choices, books: [{ value: 1, title: 'Invented Gulf' }, { value: 2, title: 'Invented Riyadh' }],
        measures: [{ ...choices.measures[0], asks_which_books: false }, { ...choices.measures[0], value: 'operating_expenses', title: names('Operating expenses'), asks_which_books: true }],
    };
    const page = await open('', { [budgets]: { data: [], meta: { may_plan: true, not_yours: 0, by_hand: [] } }, [`${budgets}/choices`]: { data: several } });
    await page.click('Write a budget');
    await page.fill('Figure', 'ad_spend');
    assert.ok(!read(page).includes('Invented Riyadh'));
    await page.fill('Figure', 'operating_expenses');
    says(page, 'Invented Riyadh');
    page.close();
});

test('a revision stands beside what it replaced, and says for each period which one it is measured against', async () => {
    const [first, second] = [budget(1, { state: word('replaced', 'Replaced by a later version') }), budget(2, { number: 2, total: '6000.000000', holds_from: '2026-07-01' })];
    const table = { key: 'periods', kind: 'table', title: said('Period by period'), says: null, columns: [{ key: 'begins', title: said('Begins'), type: 'day', is_main: true, sort: null }, { key: 'seen', title: said('Seen to come to'), type: 'figure', is_main: false, sort: null }], rows: [{ key: 'a', cells: { begins: '2026-04-01', seen: { state: 'estimated', value: '1250.000', currency: 'KWD', decimals: 3, basis: 'x', basis_ar: 'x' } }, link: null, tone: null }], page: 1, pages: 1, all: 1, sums: {} };
    const kept = [];
    const page = await open('/2', { [`${budgets}/2/outlooks`]: { data: { blocks: [table], open: [{ start: '2026-07-01', end: '2026-09-30' }] }, meta: { may_keep: true } }, [`POST ${budgets}/2/outlooks`]: ({ body }) => { kept.push(body); return { data: { id: 1 } }; }, [`${budgets}/2`]: { data: full(second, periods(['1500', '1500', '1500', '1500'], ['1000', '1500', '1500', '1500']), { versions: [{ ...first, periods: periods(['1000', '1000', '1000', '1000']) }, { ...second, periods: [] }] }), meta: { may_plan: true } } });
    says(page, 'Ad spend', '6,000.000 KWD', '1,000.000 KWD (1)', '1,500.000 KWD (2)', '1 USD = 0.307 KWD', 'All versions', 'Replaced by a later version', 'Holds from Jul 1, 2026', 'Write a revision', 'Where it is going', 'Seen to come to', '1,250.000');
    await page.click('Keep this outlook');
    await page.fill('Seen for Jul – Sep 2026', '1700');
    await page.click('Keep this outlook', 1);
    page.close();
    assert.deepEqual(kept, [{ why: null, amounts: [{ start: '2026-07-01', amount: '1700' }] }]);
});

test('a draft is changed, asked for or thrown away, and a reader who may not plan sees none of it', async () => {
    const sent = [];
    const its = { [`${budgets}/3`]: { data: full(budget(3, { ...draft, last_answer: word('refused', 'The last request was refused') }), periods(['1000', '1000', '1000', '1000'])), meta: { may_plan: true } }, [`POST ${budgets}/3/ask`]: ({ body }) => { sent.push(['ask', body]); return { data: budget(3) }; }, [`DELETE ${budgets}/3`]: ({ body }) => { sent.push(['gone', body]); return { data: { id: 3 } }; }, [budgets]: { data: [], meta: {} } };
    const page = await open('/3', its);
    says(page, 'The last request was refused', 'No version of it holds yet');
    await page.click('Ask for approval');
    await page.click('Ask for approval', 1);
    await page.click('More: Ad spend');
    await page.click('Throw away');
    await page.click('Throw away');
    page.close();
    assert.deepEqual(sent, [['ask', { lock_version: 2 }], ['gone', { lock_version: 2 }]]);

    const other = await open('/3', { [`${budgets}/3`]: { ...its[`${budgets}/3`], meta: { may_plan: false } } });
    assert.ok(!read(other).includes('Throw away'));
    other.close();
});

test('the page of budgets names the version behind an amount, and leads to all of them', async () => {
    const money = (value) => ({ state: 'ok', value, currency: 'KWD', decimals: 3 });
    const period = (id, version) => ({ id, period: { type: 'month', start: '2026-11-01', end: '2026-11-30', days_total: 30, days_elapsed: 30, is_complete: true, is_future: false }, budget: money('1000.000'), actual: money('900.000'), variance: money('-100.000'), favourable: true, expected_to_date: null, status: 'met', note: null, version });
    const page = await openPage('/budgets', { answers: { '/enterprise/center': enterpriseCenter(), '/budgets': { meta: {}, data: [{ year: null, subject: { company_id: 1, company: 'Invented Trading', measure: 'ad_spend', measure_label: 'Ad spend', direction: 'spend', scope: 'company', member_key: '1', period_type: 'month', currency: 'KWD' }, periods: [
        period(1, { id: 4, number: 2, legal_entity_id: 7, approved_at: '2026-06-20T08:00:00Z' }), period(2, { id: 3, number: 1, legal_entity_id: 7, approved_at: null }), period(3, null),
    ] }] } } });
    says(page, 'Version 2, approved on Jun 20, 2026', 'Version 1, set before versions were kept');
    assert.equal(page.all('a').filter(({ props }) => /\/enterprise\/budgets\/4\?entity=7/.test(props.href ?? '')).length, 1);
    page.close();
});

test('a period of a budget nobody can say anything of says why, unless the figures over it do', async () => {
    const because = (what) => ({ state: 'unavailable', value: null, reason: 'data_not_available', detail: `Nobody kept ${what}.`, detail_ar: `لم يُحفظ ${what}.` });
    const course = { key: 'course', kind: 'course', title: said('Course'), says: null, days: [], lines: [{ key: 'seen', title: said('Seen to come to'), values: [{ state: 'ok', value: '1000', currency: 'KWD', decimals: 3 }, because('the summer'), because('the autumn'), because('the year')] }] };
    const glance = { key: 'at_a_glance', kind: 'figures', title: said('At a glance'), says: null, tiles: [{ key: 'actual', title: said('What happened'), value: because('the year'), course: [] }] };
    const page = await open('/2', { [`${budgets}/2/outlooks`]: { data: { blocks: [glance, course], open: [] }, meta: { may_keep: false } }, [`${budgets}/2`]: { data: full(budget(2), periods(['1500', '1500', '1500', '1500'])), meta: { may_plan: true } } });
    const text = read(page);
    page.close();

    for (const what of ['the summer', 'the autumn', 'the year']) assert.equal(text.split(`Nobody kept ${what}.`).length, 2, `${what}: ${text}`);
});

test('what an approved budget comes to is said where its outlook does not answer, and what a version came to that holds no longer stays in its row', async () => {
    const one = budget(1);
    const page = await open('/1', { '/enterprise/companies/7/budgets/1': { data: full(one, periods(['1000', '1000', '1000', '1000'])), meta: { may_plan: true } }, '/enterprise/companies/7/budgets/1/outlooks': () => { throw new Error('this does not answer'); } });
    try {
        says(page, 'Amount of the year', '4,000', 'Try again');
    } finally {
        page.close();
    }
    const list = await open('', { '/enterprise/companies/7/budgets': { data: [budget(1, { total: '3500.000000', state: word('replaced', 'Replaced by a later version') })], meta: { may_plan: true, by_hand: [], not_yours: 0 } } });
    try {
        says(list, '3,500');
    } finally {
        list.close();
    }
});
