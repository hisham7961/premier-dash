/*
 * Several companies on screen: no sum over them, whoever is not in an answer named with the reason, each company led
 * into by itself, an order of options that is told as a proposal, and nothing offered that a reader may not do.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { daysIn, laidIn, laidOut, newKey, pageOf, wholeMonths } from '../../../lib/strategy/group.js';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const RIGHTS = ['strategy.view', 'strategy.view_portfolio', 'reports.view_combined', 'strategy.view_finance', 'strategy.prepare', 'strategy.export', 'reports.export', 'finance.view_consolidation'];
const ONE = '/strategy/companies/7';
const GROUP = '/strategy/group';
const answersOf = (over = {}) => ({
    '/strategy/center/companies': fixture('center-companies'), '/finance/groups': { data: [] },
    [`${ONE}/capital-options`]: fixture('capital-options'), [`${ONE}/profile/choices`]: fixture('profile-choices'), [`${ONE}/evidence`]: { data: [], meta: {} },
    ...Object.fromEntries([1, 2, 3].map((id) => [`${ONE}/capital-options/${id}`, fixture(`capital-options-${id}`)])),
    ...Object.fromEntries(['overview', 'performance', 'ahead', 'regions', 'ground', 'reports', 'capital', 'records'].map((path) => [`${GROUP}/${path}`, fixture(`group-${path}`)])),
    [`POST ${GROUP}/capital/laid`]: fixture('group-capital-laid'),
    ...Object.fromEntries([1, 2, 3, 4].flatMap((id) => [[`${GROUP}/records/${id}`, fixture(`group-records-${id}`)], [`${GROUP}/records/${id}/versions`, fixture('group-records-one-versions')]])),
    ...over,
});
const open = (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}${path.startsWith('capital') ? 'entity=7' : 'entities=7,9,11,12'}`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path, body]);
const has = (text, words) => words.forEach((one) => assert.ok(text.includes(one), `${one} is not in ${text.slice(0, 3000)}`));
const refusal = (status, body) => () => new Response(JSON.stringify(body), { status });
const LAID = 'portfolio/capital?laid=KWD&available=25000';
const PAGES = ['capital-options', 'capital-options?state=draft', ...[1, 2, 3].map((id) => `capital-options/${id}`), 'portfolio', 'portfolio/compare', 'portfolio/compare?span=own', 'portfolio/capital', LAID, 'portfolio/records', ...[1, 2, 3, 4].map((id) => `portfolio/records/${id}`)];

test('every page is whole in both languages, and no figure drifts in an Arabic sentence', async () => {
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale });
            const text = page.text();
            assert.ok(!/strategy(?:_\w+)?\.(?:group|parts|shell|center|frame)\.|undefined|\[object|\bNaN\b|\{\w+\}/.test(text), `${locale} ${path}: ${text.match(/.{0,40}(?:strategy(?:_\w+)?\.\w+\.\S+|undefined|\[object|NaN|\{\w+\})/)?.[0]}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], path);
            // What the center says itself comes in the language of its reader, wherever in an answer it stands.
            if (locale === 'ar') assert.ok(!/\b(?:is|was|were|are) (?:not|no|only|confirmed|on)\b/.test(text), `${path}: ${text.match(/.{0,60}\b(?:is|was|were|are) (?:not|no|only|confirmed|on)\b/)?.[0]}`);
        }
    }
});

test('companies stand beside one another, each led into by itself, and whoever is not in it is named with the reason', async () => {
    const page = await open('portfolio');
    const { scope, data } = fixture('group-overview');
    has(page.text(), ['Rosalie Trading', 'Quiet Studio', 'Harbour Distribution', 'Muscat Distribution', 'planned, not founded yet', scope.left_out[0].said.text, ...scope.said.map(({ text }) => text), data.lines[0].title.text]);
    assert.ok(page.all('a').some((one) => String(one.props.href).includes('/strategy/knowledge?entity=9')), 'a company is opened as itself');
    for (const link of page.all('a').map((one) => String(one.props.href))) assert.ok(!link.startsWith('/strategy/knowledge') || /entity=\d+$/.test(link), link);
    // Where they meet is a question, and what nobody wrote down is not told as nothing in common.
    has(page.text(), ['May be a chance', 'What is not in this', fixture('group-ground').data.not_known[0].said.text]);
});

test('a company alone in its view is told how to choose several, and nobody without the right gets there', async () => {
    const alone = await openPage('/strategy/portfolio', { permissions: RIGHTS, answers: answersOf() });
    assert.ok(!alone.asked.some(({ path }) => path.startsWith(GROUP)), 'nothing about several companies is asked before they are chosen');
    const kept = await open('portfolio', { permissions: ['strategy.view'] });
    assert.ok(!kept.asked.some(({ path }) => path.startsWith(GROUP)));
});

test('who may only read is offered nothing to write or take away', async () => {
    const reads = RIGHTS.filter((one) => !['strategy.prepare', 'strategy.export', 'reports.export'].includes(one));
    for (const [path, words] of [['portfolio', ['Download', 'Keep this choice', 'Write down working together']], [LAID, ['Keep this order', 'Add', 'Remove']], ['portfolio/records', ['Try a what if']], ['portfolio/records/2', ['Change', 'Set aside']], ['capital-options', ['New use of capital']], ['capital-options/1', ['Change', 'Turn down']]]) {
        const page = await open(path, { permissions: reads });
        const buttons = page.all('button').map((one) => one.text());
        for (const word of words) assert.ok(!buttons.includes(word), `${path} offers ${word}`);
    }
});

test('figures stand in the currency of each company, two books apart, and no sum of all is made up', async () => {
    const text = (await open('portfolio/compare')).text();
    has(text, ['KWD', 'AED', 'SAR', 'Each company\'s own. There is none of all together.', 'Added up, from finished reports']);
    const quarter = await open('portfolio/compare?span=quarter');
    const asked = quarter.asked.filter(({ path }) => path === `${GROUP}/performance`).at(-1);
    assert.deepEqual([asked.query.get('from'), asked.query.get('to')], Object.values(wholeMonths(3)));
    assert.equal(asked.query.get('entities'), '7,9,11,12');
});

test('figures are read by what companies earn with, and stand without it where no profile says', async () => {
    const page = await open('portfolio/compare');
    const [model] = fixture('group-ground').data.groups.model;
    has(page.text(), [model.name]);
    // What it earned is told company by company, each under its own name.
    const heads = () => page.all('article').map((one) => one.text());
    await page.fill('Companies that earn with', model.key);
    for (const { company_id: id } of fixture('group-performance').data) {
        const { name } = fixture('group-performance').scope.companies.find((one) => one.id === id);
        assert.equal(heads().some((head) => head.trim().startsWith(name)), model.company_ids.includes(id), name);
    }
    has((await open('portfolio/compare', { answers: { [`${GROUP}/ground`]: refusal(500, { message: 'x' }) } })).text(), ['Revenue']);
});

test('days that are not over are refused with their sentence, and the rest of the page stays', async () => {
    const no = refusal(422, { message: 'These days are not over yet for every company.', message_ar: 'لم تنته هذه الأيام بعد.', problems: ['days_not_over'] });
    const text = (await open('portfolio/compare?span=own&from=2099-01-01&to=2099-02-01', { answers: { [`${GROUP}/performance`]: no, [`${GROUP}/regions`]: no } })).text();
    has(text, ['These days are not over yet for every company.', 'What they expect']);
    assert.ok(!text.includes('Try again'));
});

test('an order that cannot be laid says why, and the page stays', async () => {
    const text = (await open(LAID, { answers: { [`POST ${GROUP}/capital/laid`]: refusal(422, { message: 'KWD is not in use here.', errors: { currency: ['KWD is not in use here.'] } }) } })).text();
    has(text, ['KWD is not in use here.', 'Weigh differently']);
    assert.ok(!text.includes('Try again'));
});

test('the newest report of a group is read on the page, and what older ones came to is behind a line', async () => {
    const reports = fixture('group-reports');
    const [newest] = reports.data.reports;
    const page = await open('portfolio/compare', { answers: { [`${GROUP}/reports`]: { ...reports, data: { ...reports.data, reports: [newest, { ...newest, id: newest.id + 1 }] } } } });
    const results = page.all('dl').filter((one) => one.text().includes(newest.totals.at(-1).what.en));
    const folds = page.all('details').filter((one) => one.text().includes(newest.totals.at(-1).what.en));
    assert.deepEqual([results.length, folds.length], [2, 1], 'the newest stands open on the page, and the older one alone is folded');
    assert.ok(!(folds[0].props.open === true || folds[0].props.open === ''));
});

test('a group report that somebody may not see is told as that, and none at all as none', async () => {
    const { scope } = fixture('group-reports');
    const closed = await open('portfolio/compare', { answers: { [`${GROUP}/reports`]: { scope, data: { state: 'not_permitted', needs: { en: 'Seeing consolidated accounts', ar: 'رؤية الحسابات الموحدة' }, reports: [] } } } });
    has(closed.text(), ['Seeing consolidated accounts']);
    const none = await open('portfolio/compare', { answers: { [`${GROUP}/reports`]: { scope, data: { state: 'no_report', said: { text: 'No finished report holds these companies.', text_ar: 'لا تقرير.' }, reports: [] } } } });
    has(none.text(), ['No finished report holds these companies.', 'Go to the groups']);
});

test('an order says why each stands where it does, is asked for as the address says, and is written down only when it is kept', async () => {
    const page = await open(`${LAID}&weights=30,25,20,15,10`, { answers: { [`POST ${GROUP}/records/comparison`]: fixture('group-records-2') } });
    const laid = fixture('group-capital-laid').data;
    assert.deepEqual(sent(page), [['POST', `${GROUP}/capital/laid`, { currency: 'KWD', available: '25000', weights: { worth: '30', worst_case: '25', payback: '20', certainty: '15', law: '10' } }]]);
    has(page.text(), [...laid.rows.map(({ option }) => option.title), ...laid.rows.map(({ said }) => said?.text).filter(Boolean), ...laid.may_be.map(({ said }) => said.text), 'Where the money would go', 'Why each stands where it does']);
    await page.click('Keep this order');
    await page.fill('Name', 'Second half');
    await page.click('Keep');
    const [, path, body] = sent(page).at(-1);
    assert.equal(path, `${GROUP}/records/comparison`);
    assert.deepEqual([body.name, body.currency, body.available, body.option_ids, [...body.company_ids].sort((a, b) => a - b)], ['Second half', 'KWD', '25000', laid.rows.map(({ option }) => option.id), [7, 9, 11, 12]]);
    assert.match(body.request_key, /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab]/);
    assert.equal(page.where().path, '/strategy/portfolio/records/2');
});

test('how two uses of capital belong together is written from the order they were laid in', async () => {
    const page = await open(LAID);
    await page.click('Add');
    assert.match(page.text(), /How do these two belong together\?/);
    page.close();
});

test('how two options belong together is written and removed with a reason', async () => {
    const [tie] = fixture('group-capital-laid').data.ties;
    const page = await open(LAID, { answers: { [`DELETE ${GROUP}/capital/ties/${tie.id}`]: { data: {} } } });
    await page.click('Remove');
    await page.click('Remove');
    assert.ok(!sent(page).some(([method]) => method === 'DELETE'), 'it is not removed without a reason');
    await page.fill('Why', 'It was a mistake');
    await page.click('Remove');
    assert.deepEqual(sent(page).filter(([method]) => method === 'DELETE'), [['DELETE', `${GROUP}/capital/ties/${tie.id}`, { because: 'It was a mistake' }]]);
});

test('a use of capital is written with an amount and where it is from, and nothing of the way that was not chosen', async () => {
    const page = await open('capital-options', { answers: { [`POST ${ONE}/capital-options`]: fixture('capital-options-2') } });
    await page.click('New use of capital');
    for (const [label, value] of [['What it is', 'A second van'], ['What would be done', 'grow'], ['With what', 'equipment'], ['Why', 'Deliveries take two days'], ['Amount', '4200'], ['Currency', 'kwd'], ['How it is known', 'quoted'], ['Where the amount is from', 'Offer of the dealer']]) await page.fill(label, value);
    await page.click('Save as a draft');
    const [, path, body] = sent(page)[0];
    assert.equal(path, `${ONE}/capital-options`);
    assert.deepEqual([body.title, body.act, body.subject, body.amount, body.currency, body.amount_basis, body.amount_source, body.language], ['A second van', 'grow', 'equipment', '4200', 'KWD', 'quoted', 'Offer of the dealer', 'en']);
    assert.ok(!('plan' in body));
});

test('noting that an option went ahead says that no money moves, and asks for the reason', async () => {
    const page = await open('capital-options/2', { answers: { [`POST ${ONE}/capital-options/2/state`]: fixture('capital-options-2') } });
    has(page.text(), ['It takes', '9,000', 'Asked for']);
    await page.click('Note that it went ahead');
    has(page.text(), ['It pays nothing, reserves nothing and moves no money.']);
});

test('a shared undertaking shows what the law says between each two, and the step beyond a law that is not settled takes a reason', async () => {
    const { data } = fixture('group-records-4');
    const page = await open('portfolio/records/4', { answers: { [`POST ${GROUP}/records/4/state`]: { data, scope: fixture('group-records-4').scope } } });
    has(page.text(), [data.content.purpose, 'Rosalie Trading and Harbour Distribution', ...data.between.flatMap(({ standing }) => standing.conditions.map(({ text }) => text)), 'Owned by the same people is not the same as one company.']);
    await page.click('Note that it is agreed');
    has(page.text(), ['It signs nothing and moves no money.']);
    await page.fill('Why it goes on although', 'Counsel looks at it in January');
    await page.click('Note that it is agreed');
    assert.deepEqual(sent(page), [['POST', `${GROUP}/records/4/state`, { to: 'agreed', version: data.version, despite: 'Counsel looks at it in January' }]]);
});

test('a proposal stays as it was made, and a record with a company out of sight is told as not here', async () => {
    const told = fixture('group-records-2');
    told.data.proposal.since = [{ option_id: told.data.proposal.order[0].option_id, what: 'changed' }];
    has((await open('portfolio/records/2', { answers: { [`${GROUP}/records/2`]: told } })).text(), ['As it was proposed', 'It stays as it was on that day.', 'was changed.', 'As it comes out now']);
    has((await open('portfolio/records/9', { answers: { [`${GROUP}/records/9`]: refusal(404, { message: 'Not found' }) } })).text(), ['This is not here', 'It may hold a company you may not see']);
});

test('what stands otherwise since a proposal, and what was asked for after it, is named', async () => {
    const told = fixture('group-records-2');
    const [first] = told.data.proposal.order;
    const later = { ...told.data.worked.rows[0], option: { ...told.data.worked.rows[0].option, id: 99, title: 'A later wish' } };
    told.data.worked.rows.push(later);
    told.data.proposal.since = [{ option_id: first.option_id, what: 'stands_otherwise' }, { option_id: 99, what: 'new' }];
    const text = (await open('portfolio/records/2', { answers: { [`${GROUP}/records/2`]: told } })).text();
    has(text, ['No longer so since', 'stands otherwise in the order now.', 'was not in it then.', 'A later wish']);
});

test('a what if names what is not in its sum with the reason, the state of what is over and the day of the cash', async () => {
    const { data } = fixture('group-records-3');
    const text = (await open('portfolio/records/3')).text();
    has(text, ['What is not in this sum', ...data.companies_then.flatMap((one) => one.left_out_because.map(({ said }) => said.text)), 'Went ahead', 'Cash at the end of']);
    assert.ok(!text.includes('Cash today'));
    data.companies_then[1].together = [];
    data.companies_then[1].together_none = { key: 'x', text: 'These two do not go together.', text_ar: 'لا يجتمعان.' };
    has((await open('portfolio/records/3', { answers: { [`${GROUP}/records/3`]: { ...fixture('group-records-3'), data } } })).text(), ['These two do not go together.']);
});

test('without a sum nothing is said to fit, nor how much is left after it', async () => {
    const laid = fixture('group-capital-laid');
    const page = await open('portfolio/capital?laid=KWD', { answers: { [`POST ${GROUP}/capital/laid`]: { ...laid, data: { ...laid.data, available: null, rows: laid.data.rows.map((one) => ({ ...one, left: null, left_at_worst: null })) } } } });
    has(page.text(), ['No sum given', 'Nothing in its way', 'What these come to']);
    assert.ok(!/Taken by what fits|Left after it|Not counted/.test(page.text()));
    has((await open(LAID)).text(), ['Taken by what fits', 'Left after it']);
});

test('a choice that was kept is shown with its own companies', async () => {
    const page = await open('portfolio/records/1');
    await page.click('Show these companies');
    assert.equal(page.where().path, '/strategy/portfolio');
    const ids = fixture('group-records-1').data.companies.map(({ id }) => id).sort((a, b) => a - b).join();
    assert.equal(page.asked.filter(({ path }) => path === `${GROUP}/overview`).at(-1).query.get('entities'), ids);
});

test('an empty list, one part that failed and the rest that stands', async () => {
    const none = await open('capital-options', { answers: { [`${ONE}/capital-options`]: { ...fixture('capital-options'), data: [], meta: { current_page: 1, last_page: 1, per_page: 50, total: 0 } } } });
    has(none.text(), ['Nothing is written down yet.']);
    const half = await open('portfolio', { answers: { [`${GROUP}/ground`]: refusal(500, { message: 'x' }) } });
    has(half.text(), ['Rosalie Trading', 'Try again']);
});

test('days hold no day of this month, an order survives its address, and a page of one company names it', () => {
    const now = new Date('2026-09-24T10:00:00Z');
    assert.deepEqual(wholeMonths(12, now), { from: '2025-09-01', to: '2026-08-31' });
    assert.deepEqual(daysIn({ span: 'own', from: '2026-01-01', to: 'soon' }, now), {});
    const said = { currency: 'KWD', available: '100.5', weights: { worth: '40', worst_case: '30', payback: '10', certainty: '10', law: '10' } };
    assert.deepEqual(laidIn(laidOut(said)), said);
    assert.equal(laidIn({ laid: 'dinars' }), null);
    assert.deepEqual(pageOf('/strategy/plans/3?tab=goals', 9), { path: '/strategy/plans/3', query: { tab: 'goals', entity: '9' } });
    assert.notEqual(newKey(), newKey());
});

test('an order that does not come, or has nothing in it, can still be closed or weighed again', async () => {
    const laid = fixture('group-capital-laid');
    const failed = await open(LAID, { answers: { [`POST ${GROUP}/capital/laid`]: refusal(500, { message: 'x' }) } });
    has(failed.text(), ['Try again', 'Weigh differently', 'Close the order']);
    await failed.click('Close the order');
    assert.equal(failed.where().query.laid, undefined);
    has((await open(LAID, { answers: { [`POST ${GROUP}/capital/laid`]: { ...laid, data: { ...laid.data, rows: [] } } } })).text(), ['There is nothing to lay in an order yet.', 'Weigh differently', 'Close the order']);
});

test('who was left out is named where no line came, where the first half fails and where the days are refused', async () => {
    const told = fixture('group-overview');
    const left = told.scope.left_out[0].said.text;
    has((await open('portfolio', { answers: { [`${GROUP}/overview`]: { ...told, data: { ...told.data, lines: [] } } } })).text(), [left]);
    has((await open('portfolio', { answers: { [`${GROUP}/overview`]: refusal(500, { message: 'x' }), [`${GROUP}/ground`]: { ...fixture('group-ground'), scope: told.scope } } })).text(), ['Try again', left]);
    const no = refusal(422, { message: 'These days are not over yet.', message_ar: 'x', problems: ['days_not_over'] });
    has((await open('portfolio/compare', { answers: { [`${GROUP}/performance`]: no, [`${GROUP}/regions`]: no, [`${GROUP}/ahead`]: { ...fixture('group-ahead'), scope: told.scope } } })).text(), ['These days are not over yet.', left]);
});

test('a company whose capital is not told says why beside the others, and each figure its day and what has to be known with it', async () => {
    const told = fixture('group-overview');
    const line = (key) => told.data.lines.find((one) => one.key === key);
    const say = (text) => ({ key: 'x', text, text_ar: text });
    Object.assign(line('group.capital_asked').of[1].fact, { figure: null, why_none: say('It asks in several currencies.') });
    line('group.capital_asked').of[0].fact.why_none = say('One investment is counted once.');
    Object.assign(line('guard.incidents').of[1], { why_none: null, fact: { ...line('guard.incidents').of[0].fact, value: '1', why_none: null, as_of: '2026-06-30' } });
    Object.assign(line('look.changes_30').of[1].fact, { why_none: say('It was turned off.') });
    const text = (await open('portfolio', { answers: { [`${GROUP}/overview`]: told } })).text();
    has(text, ['Harbour Distribution: It asks in several currencies.', 'One investment is counted once.', 'as of Jun 30, 2026', 'as of Jul 10, 2026', 'Harbour Distribution: It was turned off.']);
});

test('what is kept from a reader of a profile is not known, and a plan nobody looked at is not ready', async () => {
    const told = fixture('group-overview');
    const [first] = told.data.companies;
    Object.assign(first.places, { activities: [], models: [], withheld: ['business'] });
    const text = (await open('portfolio', { answers: { [`${GROUP}/overview`]: told } })).text();
    assert.equal(text.match(/Not known here/g)?.length, 3);
    told.data.companies.find((one) => one.is_planned).planning = null;
    assert.ok(!(await open('portfolio', { answers: { [`${GROUP}/overview`]: told } })).text().includes('Everything planning needs is written down.'));
});

test('of a country outside the largest of a book it is not said that nothing was sold there', async () => {
    const told = fixture('group-regions');
    const books = told.data.flatMap((one) => one.books ?? []);
    assert.ok(books.length > 0);
    const [book] = books;
    const other = { ...structuredClone(book), name: 'Second book', rows: [{ ...structuredClone(book.rows[0]), keys: { country: 'JP' } }], countries_in_all: 1 };
    told.data.find((one) => one.books?.length > 0).books = [{ ...book, countries_in_all: 40 }, other];
    const text = (await open('portfolio/compare', { answers: { [`${GROUP}/regions`]: told } })).text();
    has(text, ['Not among its largest.', 'No sales in these days.']);
});

test('why a company has no figures names the figures where the reasons differ', async () => {
    const told = fixture('group-performance');
    const one = told.data.find(({ state }) => state === 'told');
    const none = (detail) => ({ state: 'unavailable', value: null, reason: 'data_not_available', detail, detail_ar: detail });
    for (const key of Object.keys(one.figures)) one.figures[key] = { figure: { ...one.figures[key].figure, parts: [], metric: none(key === 'cash' ? 'No bank was read.' : 'No entry was read.') }, before: null, change: null };
    one.net_margin = none('No entry was read.');
    has((await open('portfolio/compare', { answers: { [`${GROUP}/performance`]: told } })).text(), ['Cash: No bank was read.', 'Revenue, Profit, Owed to them']);
});

test('that nothing waits for a decision is said of a whole list and of no part of it', async () => {
    const told = fixture('capital-options');
    const settled = { ...told, data: told.data.map((one) => ({ ...one, state: 'turned_down' })) };
    const text = async (path, meta = {}) => (await open(path, { answers: { [`${ONE}/capital-options`]: { ...settled, meta: { ...told.meta, ...meta } } } })).text();
    assert.ok(!(await text('capital-options?state=turned_down')).includes('Nothing here waits for a decision.'));
    assert.ok(!(await text('capital-options', { last_page: 2, total: 90 })).includes('Nothing here waits for a decision.'));
    has(await text('capital-options'), ['Nothing here waits for a decision.']);
});

test('a use of capital whose plan no longer holds says that, and not that nobody said what it takes', async () => {
    const need = { state: 'unavailable', value: null, reason: 'worked_out_from_an_unknown', detail: 'The plan begins before it ends.', detail_ar: 'x' };
    const told = fixture('capital-options-1');
    const text = (await open('capital-options/1', { answers: { [`${ONE}/capital-options/1`]: { ...told, data: { ...told.data, need, need_at_worst: null, stated: null, worked_out: null } } } })).text();
    has(text, ['The plan begins before it ends.']);
    assert.ok(!text.includes('Nobody has said yet what it takes'));
    const list = fixture('capital-options');
    list.data[0].need = need;
    has((await open('capital-options', { answers: { [`${ONE}/capital-options`]: list } })).text(), ['The plan begins before it ends.']);
});

test('the order as it comes out now says the day of its rates, and a book without a sum stands with its reason', async () => {
    const told = fixture('group-records-2');
    has((await open('portfolio/records/2')).text(), ['Rates of', new Date(`${told.data.worked.rates_on.slice(0, 10)}T12:00:00Z`).toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' })]);
    const then = fixture('group-records-3');
    const { figure } = then.data.companies_then[0].cash_now;
    figure.parts = [{ name: 'First book', metric: figure.metric }, { name: 'Second book', metric: { state: 'unavailable', value: null, reason: 'data_not_available', detail: 'This book was not read.', detail_ar: 'x' } }];
    has((await open('portfolio/records/3', { answers: { [`${GROUP}/records/3`]: then } })).text(), ['First book', 'Second book', 'This book was not read.']);
});

test('only the first page of the records is called what changed last', async () => {
    const told = fixture('group-records');
    const many = [...Array(6)].map((_, index) => ({ ...told.data[0], id: 100 + index }));
    const text = async (page) => (await open(`portfolio/records?page=${page}`, { answers: { [`${GROUP}/records`]: { ...told, data: many, meta: { ...told.meta, current_page: page, last_page: 2, per_page: 6, total: 12 } } } })).text();
    assert.notEqual((await text(1)).includes('Changed last'), (await text(2)).includes('Changed last'));
});
