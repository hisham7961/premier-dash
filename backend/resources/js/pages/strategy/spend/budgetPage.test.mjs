/* Research budget and use: what the page says of money that is not allowed, and what each reader can press. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const research = (over = {}) => ({ data: { ...fixture('center-research').data, ...over } });
const page = (change = (data) => data) => ({ data: change(fixture('budget').data) });
const open = (answers = {}, over = {}) => openPage('/strategy/budget?entity=7', {
    companies, selected: [1],
    answers: {
        '/strategy/center/companies': strategyCompanies(), '/strategy/companies/7/budget': page(), '/strategy/center/research': research(),
        '/ai/profiles/advice': { data: [] }, ...answers,
    },
    ...over,
});
const sent = (view, end) => view.asked.filter(({ path, method }) => method !== 'GET' && path.endsWith(end));

test('it says what is left, what was reported and what is our estimate', async () => {
    const view = await open();
    const text = view.text();

    assert.match(text, /Left to spend this month/);
    assert.match(text, /31\.74/);
    assert.match(text, /9\.766/, 'beside it in the currency of the company');
    assert.match(text, /Reported by providers/);
    assert.match(text, /Estimated by us/);
    assert.match(text, /The budget for .*Watchlists.* is used up/);
    view.close();
});

test('without an approved budget it says that nothing is paid and shows no amount', async () => {
    const view = await open({
        '/strategy/companies/7/budget': page((data) => ({
            ...data, money: { ...data.money, is_allowed: false, limit: null, left: null, spent: { state: 'ok', value: '0.00', currency: 'USD', decimals: 2 } },
            budgets: { in_force: [], waiting: [], earlier: [] }, may: { manage: false, at_once: false, administer: false },
        })),
        '/strategy/center/research': research({ ceilings: [], may: { administer: false, set_ceilings: false, reach_all: false } }),
    });
    const text = view.text();

    assert.match(text, /Nothing is paid\. Free sources only\./);
    assert.doesNotMatch(text, /Estimated by us|Ask for a budget|Pause research|For every company/);
    view.close();
});

test('a budget is approved by the fingerprint of what was read', async () => {
    const view = await open({ 'POST /strategy/companies/7/budgets/5/approve': { data: {} } });
    await view.click('Approve');
    await view.click('Approve');

    assert.equal(sent(view, '/budgets/5/approve')[0].body.digest, 'a'.repeat(64));
    view.close();
});

test('limits typed in pages are sent as the server reads them, and money only with a source that is paid', async () => {
    const view = await open({ 'POST /strategy/companies/7/budgets/now': { data: {} } });
    await view.click('Set a research budget');
    await view.fill('Pages in a month', '300');
    await view.fill('Why it is needed', 'A look at one market');
    await view.click('Approve it now');

    const [{ body }] = sent(view, '/budgets/now');
    assert.deepEqual([body.limits, body.paid_sources, body.month_money, body.when_used_up], [{ pages: { month: 300 } }, [], undefined, 'free']);
    view.close();
});

test('a budget for one watchlist is chosen by its name, and is then for no single source', async () => {
    const view = await open({ 'POST /strategy/companies/7/budgets/now': { data: {} } });
    await view.click('Set a research budget');
    assert.doesNotMatch(view.text(), /Only for this watchlist/, 'asked only where the work is the lists');
    await view.fill('For which work', 'watchlists');
    await view.fill('Only for this watchlist', '2');
    await view.fill('Pages in a month', '40');
    await view.fill('Why it is needed', 'Four shops beside us');
    await view.click('Approve it now');

    const [{ body }] = sent(view, '/budgets/now');
    assert.deepEqual([body.module, body.watchlist_id, body.limits], ['watchlists', 2, { pages: { month: 40 } }]);
    view.close();
});

test('a list that is used up is named, and so is the list a budget is for', async () => {
    const list = { id: 2, name: 'Shops beside us', name_ar: null };
    const view = await open({ '/strategy/companies/7/budget': page((data) => ({
        ...data, budgets: { ...data.budgets, waiting: data.budgets.waiting.map((one) => ({ ...one, watchlist_id: 2, watchlist: list })) },
        pauses: { ...data.pauses, used_up: data.pauses.used_up.map((one) => ({ ...one, watchlist: list })) },
    })) });

    assert.equal(view.text().match(/Shops beside us/g).length, 2);
    assert.match(view.text(), /ways to search work now/);
    view.close();
});

test('a model the benchmark proposes is shown with its figures, and nothing is sent before a person says so', async () => {
    const model = (id, name, share) => ({ id, name, name_ar: name, answers: 40, quality: { share }, measured_on: '2027-01-12' });
    const view = await open({
        '/ai/profiles/advice': { data: [{ profile: { id: 3, name: 'Chat', name_ar: 'Chat' }, state: 'proposes', now: model(1, 'Model One', '72.5'), proposed: model(2, 'Model Two', '95.0'), better_in: ['quality'], said: 'x', said_ar: 'x' }] },
        'POST /ai/profiles/3/advice': { data: {} },
    });

    assert.match(view.text(), /Model Two/);
    assert.match(view.text(), /72\.5/);
    assert.match(view.text(), /Measured on .*12/, 'and since when that is known');
    assert.equal(sent(view, '/advice').length, 0);
    await view.click('Ask it first');
    assert.match(view.text(), /Ask .*Model Two.* first\?/);
    assert.equal(sent(view, '/advice').length, 0, 'the first press only asks');
    view.close();
});

test('a figure of the month that is not known says why', async () => {
    const view = await open({ '/strategy/companies/7/budget': page((data) => ({ ...data, money: { ...data.money, expected: { state: 'unavailable', reason: 'x', detail: 'Too few days of the month have passed to say.', detail_ar: 'x' } } })) });

    assert.match(view.text(), /Too few days of the month have passed to say/);
    view.close();
});

test('a work without a proposal still says which model it asks now, how often that was right and since when that is known', async () => {
    const view = await open({
        '/ai/profiles/advice': { data: [{ profile: { id: 3, name: 'Chat', name_ar: 'Chat' }, state: 'keeps', now: { id: 1, name: 'Model One', name_ar: 'Model One', answers: 40, quality: { share: '72.5' }, measured_on: '2027-01-12' }, proposed: null, better_in: [], said: 'Nothing better was measured.', said_ar: 'x' }] },
    });

    assert.match(view.text(), /Nothing better was measured/);
    assert.match(view.text(), /Model One/);
    assert.match(view.text(), /72\.5/);
    assert.match(view.text(), /Measured on .*12/);
    view.close();
});

test('what was taken today is said of a unit without a limit for the day as well', async () => {
    const opened = await open({ '/strategy/companies/7/budget': page((data) => ({ ...data, units: data.units.map((one, n) => (n === 0 ? { ...one, day: { taken: one.day.taken, most: null } } : one)) })) });
    if (!/with no limit for the day/.test(opened.text())) await opened.click('By the day and by the run');
    assert.match(opened.text().replace(/[\u2066-\u2069]/g, ''), /Today .*, with no limit for the day\./);
    opened.close();
});
