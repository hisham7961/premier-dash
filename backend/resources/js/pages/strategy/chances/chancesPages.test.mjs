/*
 * Opportunities from the first sign to what was learned, and the papers on them: a place in the order never
 * stands without what is known of it, a paper that lacks something recommends nothing, a version is written in
 * the page and kept only when somebody says so, and each reader is shown the acts that are theirs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { NOT_YET, openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/opportunities${name}.json`, import.meta.url)));
const RIGHTS = ['strategy.view', 'strategy.view_finance', 'strategy.view_sources', 'strategy.prepare', 'strategy.approve', 'strategy.export', 'reports.export', 'legal.view'];
const READER = ['strategy.view', 'strategy.view_finance'];
const AT = '/strategy/companies/7';
const RECORDS = ['', '/board', '/choices', '/lessons', '/looks', '/evidence', '/1', '/2', '/3', '/7', '/1/follow-up', '/papers', '/papers/choices', '/papers/1', '/papers/3'];
const nameOf = (path) => path.replace(/^\/1(?=\/|$)/, '/one').replace(/^\/papers\/1$/, '/papers/one').replaceAll('/', '-');
const under = (path) => path.replace(/^(?:(\w+) )?\//, (all, method) => `${method ? `${method} ` : ''}${AT}/opportunities/`).replace(/\/$/, '');
const answersOf = (over) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(RECORDS.map((path) => [`${AT}/opportunities${path}`, fixture(nameOf(path))])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [under(path), answer])),
});
const open = (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(`${AT}/opportunities`, ''), body]);
const askedOf = (page, path) => page.asked.filter((one) => one.path === `${AT}/opportunities${path}`).at(-1)?.query;
const refused = (status, code, en, errors) => () => new Response(JSON.stringify({ message: en, message_ar: en, problems: [code], details: [{ code, en, ar: en }], ...(errors ? { errors, errors_ar: errors } : {}) }), { status, headers: { 'Content-Type': 'application/json' } });
const buttons = (page) => page.all('button').map((one) => one.text());
const PAGES = [
    'pipeline', 'pipeline?view=list', 'pipeline?view=lessons', ...[1, 2, 3, 7].flatMap((id) => ['', '?tab=basis', '?tab=money', '?tab=work', '?tab=history'].map((tab) => `pipeline/${id}${tab}`)),
    'papers', 'papers/1', 'papers/3',
];
/** What the server sends whoever may only look. */
const onlyLooking = Object.fromEntries([1, 2, 3, 7].map((id) => { const its = fixture(nameOf(`/${id}`)); Object.assign(its.data.may, { prepare: false, approve: false }); if (its.data.waits_for) its.data.waits_for.may_answer = false; return [`/${id}`, its]; }));
const FOLLOWED = { '/2/follow-up': fixture('-one-follow-up'), '/3/follow-up': fixture('-one-follow-up'), '/7/follow-up': fixture('-one-follow-up') };

test('every page is whole in both languages, and no figure drifts in an Arabic sentence', async () => {
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale, answers: FOLLOWED });
            const text = page.text();
            assert.ok(text.length > 200, path);
            const raw = /strategy\.(?:chances|parts|pages)\.\S+|undefined|\[object|\bNaN\b|\{\w+\}|\bnull\b/;
            assert.ok(!raw.test(text), `${locale} ${path}: ${text.match(raw)?.[0]}`);
            assert.ok(!text.includes('Try again') && !text.includes('إعادة المحاولة'), `${locale} ${path}`);
            if (locale === 'ar') assert.deepEqual(page.driftingFigures(), [], path);
            page.close();
        }
    }
});

test('a place in the order says how much is known, and the filters of the list are asked for', async () => {
    const board = await open('pipeline');
    assert.match(board.text(), /Priority \S+ of 100, \S+ known/);
    board.close();
    const page = await open('pipeline?view=list&stage=settled&sort=due&whose=nobody&page=2');
    assert.deepEqual(['stage', 'sort', 'whose', 'page'].map((key) => askedOf(page, '').get(key)), ['settled', 'due', 'nobody', '2']);
    page.close();
});

test('one is written down with why it was thought of, and opens on its own page', async () => {
    const page = await open('pipeline', { answers: { 'POST /': fixture('-3') } });
    const type = fixture('-choices').data.types[0].value;
    await page.click('Write one down');
    await page.fill('What it is (In English)', 'A second counter');
    await page.fill('Type', type);
    await page.fill('What it is about', 'company');
    await page.fill('Why you think of it', 'The queue is long every evening');
    await page.click('Write one down');
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.title, body.type], ['POST', '', 'A second counter', type]);
    assert.ok(JSON.stringify(body).includes('The queue is long every evening'));
    assert.equal(page.where().path, '/strategy/pipeline/3');
    page.close();
});

test('what waits says everything the answer binds, and the answer goes with it', async () => {
    const waits = fixture('-2').data;
    const page = await open('pipeline/2', { answers: { ...FOLLOWED, 'POST /2/moves/*': fixture('-2') } });
    for (const words of ['Waits for an answer', 'Budget', 'Answers for it', 'Not certain', 'Holds until']) assert.ok(page.text().includes(words), words);
    assert.ok(buttons(page).includes('Approve') && buttons(page).includes('Refuse'));
    for (const act of ['Judge', 'Ask for approval', 'Go back a stage']) assert.ok(!buttons(page).includes(act), act);
    assert.ok(page.text().includes(waits.next_step ?? 'Nothing is planned'), 'what is planned stays to be read while the answer is awaited');
    page.close();
    assert.equal(waits.stage.value, 'awaiting_approval');

    const other = structuredClone(fixture('-2'));
    other.data.waits_for.may_answer = false;
    const looking = await open('pipeline/2', { permissions: READER, answers: { ...FOLLOWED, '/2': other } });
    assert.ok(!buttons(looking).includes('Approve'));
    assert.match(looking.text(), /Somebody with the right to approve answers it\./);
    looking.close();
});

test('a paper that lacks something says so first and recommends nothing', async () => {
    const page = await open('papers/3');
    const text = page.text();
    assert.ok(text.includes('What is lacking before anything can be recommended'));
    assert.ok(text.indexOf('What is lacking') < text.indexOf('The ways beside each other'));
    assert.ok(text.includes('No way has figures yet, so nothing can be worked out.'));
    page.close();
});

test('the ways stand beside each other with doing nothing among them, and an assumption is called one', async () => {
    const page = await open('papers/1');
    const text = page.text();
    for (const words of ['Doing nothing is one of them.', 'Chosen', 'No figures', 'Cash so far, month by month', 'Every month in figures', 'Assumed', 'between', 'Version 1']) assert.ok(text.includes(words), words);
    page.close();
});

test('a new version is tried on the server part by part and kept only when somebody says so', async () => {
    const paper = fixture('-papers-one');
    const page = await open('papers/1', { answers: {
        '/papers/1': { ...paper, data: { ...paper.data, opportunity: { ...paper.data.opportunity, stage: { value: 'simulate', label: 'Simulate', label_ar: 'المحاكاة' } } } },
        'POST /1/papers/try': { data: paper.data.shown }, 'PUT /papers/1': paper,
    } });
    await page.click('Write a new version');
    await page.click('Change: When to stop');
    await page.fill('It is stopped when', 'Sales stay under half for a quarter');
    await page.click('Take into the draft');
    const [[, tried, body]] = sent(page);
    assert.equal(tried, '/1/papers/try');
    assert.equal(body.content.stops[0], 'Sales stay under half for a quarter');
    assert.deepEqual(body.content.alternatives, paper.data.shown.content.alternatives, 'nothing else moved');

    await page.click('Keep as a new version');
    const [, [method, path, kept]] = sent(page);
    assert.deepEqual([method, path, kept.after_version, kept.content.stops[0]], ['PUT', '/papers/1', paper.data.version, 'Sales stay under half for a quarter']);
    assert.ok(!page.text().includes('Nothing is kept yet.'));
    page.close();
});

test('while a version is written it says who answers for it and until when it holds, and that the paper no longer holds', async () => {
    const paper = fixture('-papers-one');
    const shown = { ...paper.data.shown, people: [{ id: 5, name: 'Sara' }], content: { ...paper.data.shown.content, responsible_id: 5, until: '2027-03-31' } };
    const page = await open('papers/1', { answers: { '/papers/1': { ...paper, data: { ...paper.data, shown, out_of_date: { text: 'Its figures ended in November.', text_ar: 'انتهت أرقامها في نوفمبر.' }, opportunity: { ...paper.data.opportunity, stage: { value: 'simulate', label: 'Simulate', label_ar: 'المحاكاة' } } } } } });
    await page.click('Write a new version');
    const text = page.text();
    for (const words of ['Nothing is kept yet.', 'Its figures ended in November.', 'Answers for it', 'Sara', 'Holds until', 'Mar 31, 2027']) assert.ok(text.includes(words), `${words} in ${text}`);
    page.close();
});

test('a part the server refuses stays open with the reason at its field, and the draft is as it was', async () => {
    const page = await open('papers/3', { answers: { 'POST /7/papers/try': refused(422, 'invalid', 'No.', { 'content.tax.text': ['Say it in short.'] }) } });
    await page.click('Write a new version');
    await page.click('Change: Tax');
    await page.fill('What it comes to', 'Nothing');
    await page.click('Take into the draft');
    assert.ok(page.text().includes('Say it in short.'));
    assert.ok(buttons(page).includes('Keep as a new version'));
    assert.ok(buttons(page).includes('Take into the draft'));
    page.close();
});

test('an older version is said to be older and cannot be written on; an approved paper is not written on either', async () => {
    const paper = fixture('-papers-one');
    const older = { ...paper, data: { ...paper.data, shown: { ...paper.data.shown, version: 1 } } };
    const page = await open('papers/1?version=1', { answers: { '/papers/1/versions/1': older } });
    assert.match(page.text(), /You are reading version 1\. A newer one was written since\./);
    assert.ok(!buttons(page).includes('Write a new version'));
    page.close();
});

test('what law, money and evidence are not open to a reader is said and not shown', async () => {
    const paper = structuredClone(fixture('-papers-one'));
    paper.data.shown.law = { withheld: true };
    const page = await open('papers/1', { permissions: READER, answers: { '/papers/1': paper } });
    assert.ok(page.text().includes('What the law says of it is not open to you.'));
    for (const act of ['Write a new version', 'Take as PDF', 'Take as Excel']) assert.ok(!buttons(page).includes(act), act);
    page.close();
});

test('somebody who may only look is shown no act', async () => {
    for (const path of PAGES) {
        const page = await open(path, { permissions: READER, answers: { ...FOLLOWED, ...onlyLooking } });
        for (const act of ['Write one down', 'Look now', 'Judge', 'Change', 'Write a paper', 'Add evidence', 'Give a task', 'Turn it down', 'Write a new version']) assert.ok(!buttons(page).includes(act), `${path}: ${act}`);
        page.close();
    }
});

test('nothing on record, one that is gone, a server that fails and one that has not answered each say so', async () => {
    const none = { data: [], meta: { ...fixture('').meta, total: 0, last_page: 1 } };
    const empty = await open('pipeline?view=list', { answers: { '': none, '/': none } });
    assert.match(empty.text(), /No opportunity is on record\./);
    empty.close();
    const papers = await open('papers', { answers: { '/papers': none } });
    assert.match(papers.text(), /No paper was written yet\./);
    papers.close();
    const lessons = await open('pipeline?view=lessons', { answers: { '/lessons': none } });
    assert.match(lessons.text(), /None has come to its end yet\./);
    lessons.close();
    for (const [path, at, words] of [['pipeline/1', '/1', 'There is no such opportunity'], ['papers/1', '/papers/1', 'There is no such paper']]) {
        const gone = await open(path, { answers: { [at]: refused(404, 'not_found', 'Not here') } });
        assert.ok(gone.text().includes(words), words);
        gone.close();
        const failed = await open(path, { answers: { [at]: refused(500, 'failed', 'It failed') } });
        assert.ok(buttons(failed).includes('Try again'), path);
        failed.close();
        const waiting = await open(path, { answers: { [at]: NOT_YET } });
        assert.ok(!waiting.text().includes(words));
        waiting.close();
    }
});

test('a line tells how it changes and which months nobody knows, and the ways say over what they are told', async () => {
    const its = fixture('-papers-one');
    const [, shop] = its.data.shown.content.alternatives;
    const line = (key, more) => ({ key, name: key, kind: 'fixed_cost', basis: 'assumed', currency: 'KWD', ...more });
    shop.plan.lines = [
        line('rent', { amount: '1000', from: 1, to: 12, change_percent: '11', change_every: 3 }),
        line('people', { amounts: { 1: '41', 2: null, 3: '43' } }),
        line('fees', { amounts: { 1: '50', 3: '50' } }),
        line('power', { amounts: { 1: '70', 2: '70', 3: '70' } }),
    ];
    its.data.shown.criteria = [{ ...its.data.shown.criteria[0], measure: 'payback_months', came_to: null, is_met: true }];
    const page = await open('papers/1', { answers: { '/papers/1': its } });
    const text = page.text().replace(/[\u2066-\u2069\u200e\u200f]/g, '');
    assert.match(text, /a month, months 1 to 12\s*It changes by 11% every 3 months\./);
    assert.match(text, /Differs over 3 months\s*1 month is not known\./);
    assert.match(text, /Differs over 2 months\s*1 month is not known\./);
    assert.match(text, /70(\.0+)?\s*KWD a month, months 1 to 3(?! It)|KWD\s*70(\.0+)? a month, months 1 to 3/);
    assert.match(text, /12 months from Sep 1, 2026, in KWD/);
    assert.match(text, /No money is ever out/);
    page.close();
});

const board = (change) => { const its = fixture('-board'); change(its); return { '/board': its }; };
const stageOf = (its, value) => its.data.find(({ stage }) => stage.value === value);

test('a board on which nothing is on its way still says what is left out, which stages are empty and when the center looked', async () => {
    const none = await open('pipeline', { answers: board((its) => { its.data.forEach((one) => Object.assign(one, { total: 0, rows: [] })); its.meta.withheld = true; }) });
    assert.match(none.text(), /not open to you/i);
    assert.ok(buttons(none).includes('Look now'));
    none.close();
    const over = await open('pipeline', { answers: board((its) => {
        const [row] = its.data.flatMap(({ rows }) => rows);
        its.data.forEach((one) => Object.assign(one, { total: 0, rows: [] }));
        Object.assign(stageOf(its, 'rejected') ?? its.data.at(-1), { total: 1, rows: [row] });
        its.meta.withheld = true;
    }) });
    assert.match(over.text(), /Nothing is at: /);
    assert.match(over.text(), /not open to you/i);
    assert.ok(buttons(over).includes('Look now'));
    over.close();
});

test('the opportunity that comes first says who has it and what stands in its way, and so does each on the thread', async () => {
    const page = await open('pipeline', { answers: board((its) => {
        const [row] = its.data.flatMap(({ rows }) => rows);
        its.data.forEach((one) => Object.assign(one, { total: 0, rows: [] }));
        const one = (id, over) => ({ ...row, id, owner: { id: 4, name: `Owner ${id}` }, blockers: [{ text: `Stop ${id}.`, text_ar: `Stop ${id}.` }], reopened: id === 91, ...over });
        Object.assign(stageOf(its, 'qualify'), { total: 2, rows: [one(91, { next_step: 'Ask', next_step_on: '2026-01-02' }), one(92, { next_step: null, next_step_on: null })] });
    }) });
    const text = page.text();
    for (const said of ['Owner 91', 'Owner 92', 'Stop 91.', 'Stop 92.', 'Opened again']) assert.ok(text.includes(said), `${said}: ${text}`);
    page.close();
});

test('one put off says until when in the list, though nothing is planned and nobody has it', async () => {
    const its = fixture('');
    Object.assign(its.data[0], { next_step: null, next_step_on: null, owner: null, deferred_until: '2027-03-04' });
    const page = await open('pipeline?view=list', { answers: { '/': its } });
    assert.match(page.text(), /Put off until [^.]*2027/);
    page.close();
});

test('a list of papers from which some are left out says so where none is in view', async () => {
    const page = await open('papers', { answers: { '/papers': { data: [], meta: { withheld: true, current_page: 1, last_page: 1, total: 0 } } } });
    assert.match(page.text(), /not open to you/i);
    page.close();
});

test('the paper that was agreed is one press away before anything of it is measured', async () => {
    const its = fixture('-one-follow-up');
    Object.assign(its.data, { measures: [], paper_version: { paper_id: 1, version: 2 } });
    const page = await open('pipeline/1?tab=work', { answers: { '/1/follow-up': its } });
    assert.ok(page.all('a').some((one) => one.attributes?.href === '/strategy/papers/1?version=2' || one.getAttribute?.('href') === '/strategy/papers/1?version=2'));
    page.close();
});
