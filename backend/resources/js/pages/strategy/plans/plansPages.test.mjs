/*
 * The plans of a company on screen: a target is never read as a forecast, sums in two currencies stand apart, a
 * yes goes to what was read, a line that is changed goes back with the whole of its part, and what a reader may
 * not see is said and not passed over.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { PARTS } from '../../../lib/strategy/plans.js';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const file = (name) => new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url);
const fixture = (name) => JSON.parse(readFileSync(file(name)));
const RIGHTS = ['strategy.view', 'strategy.prepare', 'strategy.approve', 'strategy.use_ai', 'strategy.view_finance'];
const AT = '/strategy/companies/7';
const LISTS = ['plans', 'plan-material', 'plan-comparison', 'plan-evidence', 'objectives', 'initiatives', 'strategic-health', 'analyses'];
const PARTS_OF_A_PLAN = ['scorecard', 'roadmap', 'evidence', 'tasks', 'reviews', 'links', 'difference'];
const answersOf = (over = {}) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(LISTS.map((path) => [`${AT}/${path}`, fixture(path)])),
    ...Object.fromEntries([1, 2, 3].flatMap((id) => [[`${AT}/plans/${id}`, fixture(`plans-${id}`)], ...PARTS_OF_A_PLAN.map((part) => [`${AT}/plans/${id}/${part}`, fixture(`plans-one-${part}`)])])),
    ...Object.fromEntries([1, 2, 3, 4, 5, 6, 7].flatMap((id) => [[`${AT}/analyses/${id}`, fixture(`analyses-${id}`)], [`${AT}/analyses/${id}/history`, fixture('analyses-one-history')]])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [path.replace(' /', ` ${AT}/`).replace(/^\//, `${AT}/`), answer])),
});
const open = (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(AT, ''), body]);
const has = (text, words) => words.forEach((one) => assert.ok(text.includes(one), `${one} is not in ${text.slice(0, 2600)}`));
const TABS = ['', '?tab=goals', '?tab=work', '?tab=doubts', '?tab=reviews', '?tab=links', '?tab=versions'];
const PAGES = ['health', 'plans', 'plans?compare=1,2', ...TABS.map((tab) => `plans/1${tab}`), ...TABS.map((tab) => `plans/2${tab}`), 'plans/3', 'objectives', 'initiatives', 'analyses', ...[1, 2, 3, 4, 5, 6, 7].map((id) => `analyses/${id}`)];

/** The first key result, opened under its line. */
const moreAbout = (page) => page.all('button').map((one) => one.props['aria-label']).find((said) => said?.startsWith('More about: '));

test('every page is whole in both languages, and no figure drifts in an Arabic sentence', async () => {
    assert.ok(existsSync(file('plans-one-waiting')));
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale });
            const text = page.text();
            assert.ok(!/strategy(?:_\w+)?\.(?:plans|parts|health|matrix)\.|undefined|\[object|\bNaN\b|\{\w+\}/.test(text), `${locale} ${path}: ${text.match(/.{0,40}(?:strategy(?:_\w+)?\.\w+\.\S+|undefined|\[object|NaN|\{\w+\})/)?.[0]}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], path);
        }
    }
});

test('where a goal began, what is wanted and where it is heading are three things, and sums of two currencies stay apart', async () => {
    const goals = await open('plans/1?tab=goals');
    has(goals.text(), ['Now', 'Target', 'Still to go', '12,000 KWD']);
    await goals.click(moreAbout(goals));
    has(goals.text(), ['Where it began', 'Target', 'Where it is heading', '12,000 KWD', 'by Jun 30, 2027']);
    const list = (await open('plans')).text();
    has(list, ['12,000.000 BHD', '4,500.000 KWD', 'Version 2 waits for approval']);
    assert.ok(!list.includes('16,500'));
    has((await open('plans/1')).text(), ['Different currencies are not added together.', 'What the law says in these places']);
});

test('work that is late says so with its day, and its calculation shows the worse case beside the plan', async () => {
    const page = await open('plans/1?tab=work');
    has(page.text(), ['A shop in Bahrain', 'Late. It was due on Aug 31, 2026.', 'As planned', 'If it goes worse', 'Lowest cash', 'What would change it most']);
    const late = (await open('initiatives?which=late')).text();
    has(late, ['A club for customers']);
    assert.ok(!late.includes('Autumn campaign'), 'nothing of work that is done is late');
});

test('the work that wants a hand first is read beside the months, and any other in its place once it is pressed', async () => {
    const page = await open('initiatives');
    has(page.text(), ['Two countries in a year', 'Late', 'Due', 'Aug 31, 2026', 'A thread leads from a piece of work to the one that waits for it.']);
    assert.ok(!page.text().includes('Waits for: '), 'what is read first waits for nothing');
    await page.click(page.all('button').map((one) => one.text().trim()).find((said) => said.includes('A shop in Bahrain')).replace(/[\u2060\u2066-\u2069]/g, ''));
    has(page.text(), ['Mar 31, 2027', 'Waits for: ', '12,000 BHD', 'What it brings and costs']);

    const none = structuredClone(fixture('initiatives'));
    none.data[0].roadmap.lines = none.data[0].roadmap.lines.filter(({ is_late: late }) => !late);
    const empty = await open('initiatives?which=late', { answers: { '/initiatives': none } });
    has(empty.text(), ['None of its work is like this.']);
    await empty.click('Show all');
    has(empty.text(), ['Autumn campaign', 'A shop in Bahrain']);
});

test('a version that waits is approved as it was read, with the target it makes easier said first', async () => {
    const waiting = fixture('plans-one-waiting');
    const page = await open('plans/1?version=2', { answers: { '/plans/1': waiting, 'POST /plans/1/versions/2/approve': fixture('plans-1') } });
    has(page.text(), ['This version makes a target easier to reach', '12,000 KWD by Jun 30, 2027', '10,000 KWD by Jun 30, 2027']);
    await page.click('Approve');
    has(page.text(), ['It makes these targets easier to reach']);
    await page.click('Approve');
    assert.deepEqual(sent(page), [['POST', '/plans/1/versions/2/approve', { digest: waiting.data.version.digest }]]);
});

test('what a version changes and what it takes for granted say in which currency they are', async () => {
    const answers = { '/plans/1': fixture('plans-one-waiting') };
    has((await open('plans/1?version=2&tab=versions', { answers })).text(), ['it was 12,000 KWD and is now 10,000 KWD', 'it was 9,000 KWD and is now 7,600 KWD']);
    has((await open('plans/1?version=2&tab=doubts', { answers })).text(), ['expected 7,600 KWD', 'When it was written: 9,000 KWD']);
    assert.deepEqual((await open('plans/1?version=2&tab=versions', { answers, locale: 'ar' })).driftingFigures(), []);
});

test('a goal measured in another way is told before the yes, beside the targets that became easier', async () => {
    const told = structuredClone(fixture('plans-one-difference'));
    told.data.measured_otherwise = [{ key: 'sales', name: 'Sales in a month', fields: ['metric', 'baseline'] }];
    const page = await open('plans/1?version=2', { answers: { '/plans/1': fixture('plans-one-waiting'), '/plans/1/difference': told } });
    has(page.text(), ['This version measures a goal in another way', 'Changed: Figure']);
    await page.click('Approve');
    has(page.text(), ['It makes these targets easier to reach', 'These goals are measured in another way from then on: Sales in a month.']);
});

test('an assumption that watches another figure now tells what was expected in the currency it was counted in', async () => {
    const told = structuredClone(fixture('plans-one-difference'));
    Object.assign(told.data.changes.find(({ part }) => part === 'assumptions'), {
        fields: [{ field: 'metric', was: { key: 'x', text: 'Sales', text_ar: 'x' }, now: { key: 'x', text: 'Margin', text_ar: 'x' } }, { field: 'expected', was: '9000', now: '40' }],
        counted_in: { was: { unit: 'money', currency: 'KWD' }, now: { unit: 'percent', currency: null } },
    });
    const page = await open('plans/1?version=2&tab=versions', { answers: { '/plans/1': fixture('plans-one-waiting'), '/plans/1/difference': told } });
    has(page.text(), ['9,000 KWD', '40%']);
});

test('a goal whose day has passed shows how it stood then and what came later, and a milestone its even way', async () => {
    const told = structuredClone(fixture('plans-one-scorecard'));
    const line = told.data.lines[0];
    line.later = { metric: { ...line.actual, value: '8200.000' }, days: { start: '2026-11-01', end: '2026-11-30' } };
    line.why_not_known = { key: 'x', text: 'Last looked at on Jul 14, 2026.', text_ar: 'x' };
    const goals = await open('plans/1?tab=goals', { answers: { '/plans/1/scorecard': told } });
    await goals.click(moreAbout(goals));
    has(goals.text(), ['After its day: 8,200 KWD', 'Last looked at on Jul 14, 2026.']);
    const work = structuredClone(fixture('plans-one-roadmap'));
    work.data.lines[0].milestones[0].even_way = { of: 'Sales in a month', value: { state: 'estimated', value: '9100.000', currency: 'KWD', decimals: 3, basis: 'x', basis_ar: 'x' } };
    has((await open('plans/1?tab=work', { answers: { '/plans/1/roadmap': work } })).text(), ['On an even way: 9,100 KWD (Sales in a month)']);
});

test('whoever wrote on a version does not approve it, and whoever may only look has nothing to press', async () => {
    const own = structuredClone(fixture('plans-one-waiting'));
    own.data.version.may.is_among_its_writers = true;
    const page = await open('plans/1', { answers: { '/plans/1': own } });
    has(page.text(), ['You wrote on this version, so somebody else approves it.', 'Refuse']);
    assert.ok(!page.text().split('\n').includes('Approve'));

    for (const path of ['plans/1', 'plans/1?tab=work', 'plans/1?tab=links', 'plans', 'analyses', 'analyses/1']) {
        const text = (await open(path, { permissions: ['strategy.view'] })).text().split('\n');
        for (const act of ['Write a new version', 'End the plan', 'Say how far it is', 'Give a task', 'New plan', 'New analysis', 'Keep', 'Add a point', 'Link something']) assert.ok(!text.includes(act), `${path}: ${act}`);
    }
});

test('a version goes back as it was read, and a changed line takes the whole of its part with it', async () => {
    const { version } = fixture('plans-2').data;
    for (const part of Object.keys(PARTS)) assert.deepEqual(PARTS[part](version).map(({ key }) => key), version[part].map(({ key }) => key), part);
    assert.ok(PARTS.objectives(version).every((one) => one.key_results.every((result) => (result.measure === 'metric' ? !('baseline' in result) : 'unit' in result))));

    const saved = fixture('plans-2');
    const page = await open('plans/2?tab=doubts', { answers: { [`PATCH /plans/2/versions/${version.version}`]: saved } });
    await page.click('Add a risk');
    await page.fill('What could happen', 'The landlord leaves');
    await page.click('Save');
    const [[method, , body]] = sent(page);
    assert.equal(method, 'PATCH');
    assert.equal(body.revision, version.revision);
    assert.deepEqual(body.risks, [...PARTS.risks(version), { text: 'The landlord leaves' }]);
    assert.deepEqual(Object.keys(body).sort(), ['revision', 'risks'], 'no other part is touched');
});

test('a plan that was refused a save keeps what was typed and says why', async () => {
    const refusal = () => new Response(JSON.stringify({ message: 'x', message_ar: 'x', problems: ['changed_since'], details: [{ code: 'changed_since', en: 'Somebody changed it since you opened it.', ar: 'تغيرت' }] }), { status: 409, headers: { 'Content-Type': 'application/json' } });
    const page = await open('plans/2', { answers: { 'POST /plans/2/versions/1/submit': refusal } });
    await page.click('Hand in for approval');
    await page.click('Hand in for approval');
    has(page.text(), ['Somebody changed it since you opened it.']);
});

test('a review shows what was assumed beside what is so, what it touches and the way to the draft', async () => {
    const page = await open('plans/1?tab=reviews', { answers: { 'POST /plans/1/reviews/1/set-aside': { data: {} } } });
    has(page.text(), ['What could be done', 'Open the suggested version', 'Needs approval']);
    await page.click('Set aside');
    await page.fill('Reason', 'We know this');
    await page.click('Set aside');
    assert.equal(sent(page)[0][2].because, 'We know this');
});

test('a question makes a draft and opens it', async () => {
    const page = await open('plans', { answers: { 'POST /plans/from-question': fixture('plans-3') } });
    await page.click('Draft from a question');
    has(page.text(), ['It says what it could not find and decides nothing.']);
    has((await open('plans/3')).text(), ['What went into the draft', 'The question behind it']);
});

test('ways beside one another are not ranked, and the choice stands in the address', async () => {
    const page = await open('plans?compare=1,2');
    has(page.text(), ['Side by side', 'Nothing here is ranked.', 'Each currency by itself', 'At worst:']);
    assert.deepEqual(page.asked.find(({ path }) => path.endsWith('/plan-comparison')).query.getAll('plans[]'), ['1', '2']);
    await page.click('Close the comparison');
    assert.equal(page.where().query.compare, undefined);
});

test('to compare keeps nothing, and nothing says that it was saved', async () => {
    const page = await open('plans?compare=1,2');
    await page.click('Compare plans');
    has(page.text(), ['Lay plans side by side']);
    await page.click('Compare plans');
    assert.doesNotMatch(page.text(), /Lay plans side by side/);
    assert.deepEqual(page.toasts(), []);
});

test('a share nobody published is drawn as standing in for one, and without any share it says why', async () => {
    has((await open('analyses/4')).text(), ['Published share', 'Stands in for a share', 'This is no market share. It stands in for one:', 'What our own books say']);
    const none = structuredClone(fixture('analyses-4'));
    Object.assign(none.data.drawn, { drawn: [], refusal: { key: 'x', text: 'Market shares are not known, so the picture is not drawn.', text_ar: 'x' } });
    const text = (await open('analyses/4', { answers: { '/analyses/4': none } })).text();
    has(text, ['Growth and share\nMarket shares are not known, so the picture is not drawn.']);
    assert.ok(!text.includes('Published share\n'));
});

test('without any share our own sales tell their growth and their part, and what a product takes stands once, beside the act', async () => {
    const none = structuredClone(fixture('analyses-4'));
    const said = (text) => ({ key: 'x', text, text_ar: text });
    Object.assign(none.data, { items: [], suggestions: [] });
    Object.assign(none.data.drawn, { drawn: [], refusal: said('The picture is not drawn.'), missing: [said('The growth of the market.')] });
    const sold = (category, value, growth, share) => ({ labels: { category }, sales: { state: 'ok', value, currency: 'KWD', decimals: 3 }, margin: { state: 'unavailable', value: null }, growth, share_of_our_sales: share });
    Object.assign(none.data.drawn.instead, { why_none: null, rows: [sold('Care', '300.000', '-25.0', '75.0'), sold('Soap', '100.000', null, '25.0')] });
    const page = await open('analyses/4', { answers: { '/analyses/4': none } });
    const text = page.text();
    assert.match(text, /25\.0+%/);
    assert.match(text, /75\.0+%/);
    // What has no growth and no margin says so, and nothing else does.
    assert.equal(text.match(/Not available/g).length, 3);
    assert.equal(text.match(/The growth of the market\./g).length, 1);
});

test('the law of the places a reader may not see is told once for all of them', async () => {
    const closed = structuredClone(fixture('analyses-1'));
    const standing = { state: 'not_permitted', said: { key: 'x', text: 'What is held about this is not open to you.', text_ar: 'x' }, blockers: [], conditions: [], costs: [], references: [], as_of: null };
    closed.data.drawn.law = ['BH', 'KW'].map((country) => ({ country, standing }));
    const text = (await open('analyses/1', { answers: { '/analyses/1': closed } })).text();
    assert.match(text, /Bahrain, Kuwait\s+What is held about this is not open to you/);
    assert.equal(text.match(/is not open to you/g).length, 1);
});

test('suggestions stand apart until somebody keeps one, and a point left out takes a reason', async () => {
    const page = await open('analyses/1', { answers: { 'POST /analyses/1/items/3/decision': { data: {} }, 'POST /analyses/1/look': fixture('analyses-one-look') } });
    const { suggestions } = fixture('analyses-1').data;
    has(page.text(), ['Suggested from the figures', 'Nothing here is part of the analysis until somebody keeps it.', suggestions[0]?.said?.text ?? 'Nothing is suggested.']);
    await page.click('Look at the figures');
    has(page.text(), ['What the figures could not say']);
});

test('a new point says where it belongs and what it rests on', async () => {
    const page = await open('analyses/6', { answers: { 'POST /analyses/6/items': fixture('analyses-6') } });
    await page.click('Add a point');
    await page.fill('What the scenario is called', 'Cheaper');
    await page.click('Add a change');
    await page.fill('Which one', 'selling_price');
    await page.fill('By how much', '-5');
    await page.click('Add');
    assert.deepEqual(sent(page), [['POST', '/analyses/6/items', { language: 'en', text: 'Cheaper', says: { levers: [{ lever: 'selling_price', percent: '-5' }] }, place: 'case' }]]);
});

test('a line no case can fill is named once with the reason, and every worked-out figure is an estimate', async () => {
    const text = (await open('analyses/6')).text();
    has(text, ['Not known for any case: Cost of sales', 'Estimate', '107,217.000', 'You do not have permission to see this figure.']);
    assert.equal(text.split('Gross margin').length, 2);
});

test('money is compared with the cash there is, and nothing is paid here', async () => {
    has((await open('analyses/7')).text(), ['Nothing is decided or paid here.', 'Whether the cash covers it cannot be said', '12,000 BHD']);
});

test('whether an amount keeps to a ceiling in another currency is said to be not known', async () => {
    const drawn = fixture('analyses-7');
    drawn.data.drawn.options = drawn.data.drawn.options.map((one) => ({ ...one, is_more_than_a_limit: null }));
    const text = (await open('analyses/7', { answers: { '/analyses/7': drawn } })).text();
    has(text, ['Whether it keeps to every ceiling of the company profile cannot be said, because one is in another currency.']);
    assert.ok(!text.includes('It is above a ceiling'));
});

test('health says what it is made of, what is missing, and nothing at all to whoever may not see its parts', async () => {
    has((await open('health')).text(), ['Health of the company', 'What each part is made of', 'never as nought']);
    const hidden = structuredClone(fixture('strategic-health'));
    Object.assign(hidden.data, { is_shown: false, score: null, trend: null, needs: [{ key: 'x', text: 'See financial reports', text_ar: 'x' }] });
    const text = (await open('health', { answers: { '/strategic-health': hidden } })).text();
    has(text, ['It takes: See financial reports.']);
    assert.ok(!text.includes('How it moved'));
});

test('nothing yet, not here, not permitted and failed are told apart', async () => {
    const answer = (status, code) => () => new Response(JSON.stringify({ message: 'x', message_ar: 'x', error: code }), { status, headers: { 'Content-Type': 'application/json' } });
    has((await open('plans', { answers: { '/plans': { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } } })).text(), ['There is no plan yet.']);
    has((await open('plans?words=zzz', { answers: { '/plans': { data: [], meta: { total: 0, page: 1, per_page: 25, last_page: 1 } } } })).text(), ['No plan matches this.']);
    has((await open('objectives', { answers: { '/objectives': { data: [] } } })).text(), ['No plan is in force yet', 'See the plans']);
    has((await open('plans/9', { answers: { '/plans/9': answer(404, 'not_found') } })).text(), ['This plan is not here']);
    has((await open('analyses/9', { answers: { '/analyses/9': answer(404, 'not_found') } })).text(), ['This analysis is not here']);
    for (const path of ['plans', 'objectives', 'initiatives', 'analyses', 'health']) {
        const at = path === 'health' ? '/strategic-health' : `/${path}`;
        const says = [];
        for (const [status, code] of [[500, 'server_error'], [403, 'forbidden'], [403, 'strategy_is_off']]) says.push((await open(path, { answers: { [at]: answer(status, code) } })).text());
        ['The server could not answer that request.', 'Not available to your role', 'Not turned on'].forEach((words, index) => has(says[index], [words]));
    }
});

test('of what belongs to a plan, the part that does not come says which it is', async () => {
    const shown = async (path) => (await open('plans/1?tab=links', { answers: { [path]: () => { throw new Error('this part does not answer'); } } })).text();
    assert.match(await shown('/analyses'), /Analyses of this plan\s+No connection\s+Your browser is offline/);
    assert.match(await shown('/plans/1/tasks'), /Tasks\s+No connection\s+Your browser is offline/);
});
