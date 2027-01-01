/*
 * What waits, every question and what became of it, the meetings of the board, requests for a yes, and what came
 * of what was decided: an answer that rests on something withheld says so and is not guessed at, a yes is given to
 * exactly what was read, nothing handed in is written over, and each reader is shown the acts that are theirs.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { NOT_YET, openPage } from '../../../testing/openPage.mjs';
import { strategyCompanies } from '../../../testing/strategy.mjs';

const fixture = (name) => JSON.parse(readFileSync(new URL(`../../../../../../tools/screens/fixtures/strategy/${name}.json`, import.meta.url)));
const changed = (name, change) => { const it = fixture(name); change(it.data, it); return it; };
const RIGHTS = ['strategy.view', 'strategy.view_finance', 'strategy.view_sources', 'strategy.prepare', 'strategy.approve', 'strategy.review', 'strategy.use_ai', 'strategy.administer', 'strategy.export', 'reports.export', 'legal.view'];
const READER = ['strategy.view', 'strategy.view_finance'];
const AT = '/strategy/companies/7';
const nameOf = (path) => path.slice(1).replace(/\/1(?=\/|$)/g, '/one').replaceAll('/', '-');
const RECORDS = [
    '/inbox', '/decisions', '/requests', '/board-sessions', '/board-material', '/accountability', '/decisions/people', ...[1, 2, 3, 4, 5, 6].map((id) => `/decisions/${id}`), ...[1, 2, 5, 6].map((id) => `/board-sessions/${id}`),
    ...[1, 2, 3].map((id) => `/requests/${id}`), '/decisions/1/changes', '/decisions/1/evidence', '/decisions/1/versions/1',
];
const under = (path) => path.replace(/^(?:(\w+) )?\//, (all, method) => `${method ? `${method} ` : ''}${AT}/`);
const answersOf = (over) => ({
    '/strategy/center/companies': strategyCompanies(),
    ...Object.fromEntries(RECORDS.map((path) => [`${AT}${path}`, fixture(nameOf(path))])),
    [`${AT}/board-sessions/3`]: fixture('board-sessions-one'), [`${AT}/board-sessions/4`]: fixture('board-sessions-one'),
    ...Object.fromEntries([1, 2, 3, 4, 5, 6].flatMap((id) => [[`${AT}/decisions/${id}/differences`, fixture('decisions-one-differences')], [`${AT}/decisions/${id}/evidence`, fixture('decisions-one-evidence')]])),
    ...Object.fromEntries(Object.entries(over).map(([path, answer]) => [path.startsWith('/exports/') ? path : under(path), answer])),
});
const open = (path, { answers = {}, permissions = RIGHTS, ...over } = {}) => openPage(`/strategy/${path}${path.includes('?') ? '&' : '?'}entity=7`, {
    companies: [{ id: 1, name: 'First Trading' }], selected: [1], permissions, answers: answersOf(answers), ...over,
});
const sent = (page) => page.asked.filter(({ method }) => method !== 'GET').map(({ method, path, body }) => [method, path.replace(AT, ''), body]);
const askedOf = (page, path) => page.asked.filter((one) => one.path === `${AT}${path}`).at(-1)?.query;
const refused = (status, code, en, errors) => () => new Response(JSON.stringify({ message: en, message_ar: en, problems: [code], details: [{ code, en, ar: en }], ...(errors ? { errors, errors_ar: errors } : {}) }), { status, headers: { 'Content-Type': 'application/json' } });
const buttons = (page) => page.all('button').map((one) => one.text());
const PAGES = [
    'decisions', 'decisions?view=decisions', 'decisions?view=requests', 'war-room', 'accountability', ...[1, 2, 3].map((id) => `decisions/requests/${id}`),
    ...[1, 2, 3, 4, 5, 6].flatMap((id) => ['', '?tab=board', '?tab=work', '?tab=versions', '?tab=history'].map((tab) => `decisions/${id}${tab}`)),
    ...['', '?tab=voices', '?tab=facts', '?tab=open', '?tab=question'].map((tab) => `war-room/1${tab}`), 'war-room/2', 'war-room/5', 'war-room/6',
];

test('every page is whole in both languages, and no figure drifts in an Arabic sentence', async () => {
    const wrong = [];
    for (const locale of ['en', 'ar']) {
        for (const path of PAGES) {
            const page = await open(path, { locale });
            const text = page.text();
            const raw = /(?:strategy|legal)\.(?:board|parts|pages|approval)\.\S+|undefined|\[object|\bNaN\b|\{\w+\}|\bnull\b/;
            if (text.length < 200) wrong.push(`${locale} ${path}: short: ${text}`);
            if (raw.test(text)) wrong.push(`${locale} ${path}: ${text.match(raw)[0]}`);
            if (/Try again|إعادة المحاولة/.test(text)) wrong.push(`${locale} ${path}: failed`);
            if (locale === 'ar' && page.driftingFigures().length > 0) wrong.push(`${path}: ${JSON.stringify(page.driftingFigures()).slice(0, 200)}`);
            page.close();
        }
    }
    assert.deepEqual(wrong, []);
});

test('a list that cannot hold all that waits says so, and a part that only had more is not called one that failed', async () => {
    const { data, meta } = fixture('inbox');
    const more = { key: 'strategy_board.inbox.more', text: 'More waits than is listed here.', text_ar: 'ينتظر أكثر مما هو مدرج هنا.' };
    const [first, ...others] = meta.counts.by_kind;
    const page = await open('decisions', { answers: { '/inbox': { data, meta: { ...meta, is_whole: false, could_not_say: null, more, counts: { ...meta.counts, by_kind: [{ ...first, has_more: true }, ...others] } } } } });
    assert.match(page.text(), /More waits than is listed here\./);
    assert.match(page.text(), new RegExp(`\\(more than ${first.count}\\)`));
    page.close();
    const failed = await open('decisions', { answers: { '/inbox': { data, meta: { ...meta, is_whole: false, could_not_say: { key: 'x', text: 'Alerts could not be asked.', text_ar: 'تعذر سؤال التنبيهات.' }, more: null } } } });
    assert.match(failed.text(), /Alerts could not be asked\./);
    assert.doesNotMatch(failed.text(), /More waits/);
    failed.close();

    // Nothing in a list that was cut is neither nothing at all nor a part that failed.
    const chosen = await open('decisions', { answers: { '/inbox': { data: [], meta: { ...meta, total: 0, is_whole: false, could_not_say: null, more } } } });
    assert.match(chosen.text(), /More waits than is listed here\.[\s\S]*None is among what was gathered\./);
    assert.doesNotMatch(chosen.text(), /not every part could be asked|Nothing waits now/);
    chosen.close();
});

test('what waits stands the gravest first; it can be seen, put off, or made a question', async () => {
    const page = await open('decisions', { answers: { 'PUT /inbox/marks': { data: {} }, 'POST /inbox/decisions': fixture('decisions-2') } });
    assert.equal(askedOf(page, '/inbox').get('whose'), 'all');
    assert.ok(page.text().indexOf('Sales are 34% under') < page.text().indexOf('A lesson waits for approval'));
    // The matter is read beside the list, and what can be done with it stands with it.
    await page.fire(page.all('button').find((one) => 'data-row' in one.props && /Sales are 34% under/.test(one.text())), 'click');
    await page.click('Acknowledge: Nobody has taken this yet: Sales are 34% under the usual of these weeks');
    await page.click('Put off: Nobody has taken this yet: Sales are 34% under the usual of these weeks');
    await page.fill('Until', '2027-03-01');
    await page.click('Put it off');
    await page.click('Make it a question: Nobody has taken this yet: Sales are 34% under the usual of these weeks');
    await page.fill('Kind of question', 'pricing');
    await page.click('Open the question');
    const [seen, off, asked] = sent(page);
    assert.deepEqual([seen[0], seen[1], seen[2].kind, seen[2].record_id, seen[2].put_off_until], ['PUT', '/inbox/marks', 'guard.incident_nobody_took', 3, null]);
    assert.deepEqual([off[2].kind, off[2].put_off_until], ['guard.incident_nobody_took', '2027-03-01']);
    assert.deepEqual([asked[1], asked[2].as, asked[2].kind, asked[2].record_id], ['/inbox/decisions', 'pricing', 'guard.incident_nobody_took', 3]);
    assert.equal(page.where().path, '/strategy/decisions/2');
    page.close();
});

test('the list of questions is narrowed on the server, and a question is asked with nothing else asked for', async () => {
    const page = await open('decisions?view=decisions&severity=high', { answers: { 'POST /decisions': fixture('decisions-2') } });
    assert.equal(askedOf(page, '/decisions').get('severity'), 'high');
    await page.click('Ask a question');
    await page.fill('What has to be decided', 'Do we raise the prices of the summer line?');
    await page.fill('Kind of question', 'pricing');
    await page.click('Open the question');
    const [[method, path, body]] = sent(page);
    assert.deepEqual([method, path, body.question, body.kind, body.severity], ['POST', '/decisions', 'Do we raise the prices of the summer line?', 'pricing', 'medium']);
    assert.equal(page.where().path, '/strategy/decisions/2');
    page.close();
});

test('an option is written beside the ones that are there, on the revision that was read', async () => {
    const three = changed('decisions-3', (one) => { one.state = 'draft'; });
    const page = await open('decisions/3', { answers: { '/decisions/3': three, 'PUT /decisions/3/version': three } });
    await page.click('Add an option');
    assert.ok(!page.text().includes('How likely *'), 'no risk is asked for');
    await page.fill('Name', 'Sell through a partner');
    await page.fill('What would be done', 'One partner in Manama for a year');
    await page.click('Save');
    const [[, path, body]] = sent(page);
    assert.equal(path, '/decisions/3/version');
    assert.equal(body.revision, three.data.version.revision);
    assert.deepEqual(body.options.map(({ name }) => name).slice(-2), ['A shop in Manama', 'Sell through a partner']);
    assert.ok(!body.options.some((one) => 'worth' in one && one.key === undefined));
    page.close();
});

test('what the server refuses stays in the form with its reason', async () => {
    const three = changed('decisions-3', (one) => { one.state = 'draft'; });
    const page = await open('decisions/3', { answers: { '/decisions/3': three, 'PUT /decisions/3/version': refused(422, 'somebody_wrote_meanwhile', 'Somebody wrote on it in the meantime. Read it again.') } });
    await page.click('Add an option');
    await page.fill('Name', 'Sell through a partner');
    await page.fill('What would be done', 'One partner in Manama for a year');
    await page.click('Save');
    assert.match(page.text(), /Somebody wrote on it in the meantime/);
    assert.ok(buttons(page).includes('Save'));
    page.close();
});

test('a choice says who carries it out, until when it holds and by what it is judged', async () => {
    const five = changed('decisions-one', (one) => { one.state = 'under_review'; one.version.state = 'draft'; one.may_become = ['draft', 'awaiting_approval', 'deferred', 'closed']; });
    const page = await open('decisions/1', { answers: { '/decisions/1': five, 'PUT /decisions/1/version': five, 'POST /decisions/1/submit': fixture('decisions-one') } });
    await page.click('Change: The choice');
    await page.fill('Why this one', 'It pays for itself within the year');
    await page.click('Save');
    await page.click('Send for approval');
    await page.fill('Note', 'The offer ends on Sunday');
    await page.click('Send for approval');
    const [[, , body], [, path, words]] = sent(page);
    assert.deepEqual([body.chosen, body.because], ['north', 'It pays for itself within the year']);
    for (const key of ['metric', 'expected', 'from', 'to', 'tolerance']) assert.ok(body.measure[key], key);
    assert.ok(body.responsible_id && body.holds_until);
    assert.deepEqual([path, words.note], ['/decisions/1/submit', 'The offer ends on Sunday']);
    page.close();
});

test('while the board hears a question nothing is written on it, and a meeting that failed can be called again', async () => {
    const sitting = await open('decisions/5');
    assert.match(sitting.text(), /The board is hearing this question/);
    for (const act of ['Call the board', 'Call the board again', 'Add an option', 'Choose: The choice', 'Send for approval']) assert.ok(!buttons(sitting).includes(act), act);
    sitting.close();
    const held = await open('war-room/5');
    assert.match(held.text(), /The board is hearing this now/);
    held.close();
    const failed = await open('war-room/6', { answers: { 'POST /decisions/6/sessions': fixture('board-sessions-5') } });
    assert.match(failed.text(), /The meeting could not be held/);
    await failed.click('Call the board again');
    assert.deepEqual(sent(failed)[0].slice(0, 2), ['POST', '/decisions/6/sessions']);
    assert.equal(failed.where().path, '/strategy/war-room/5');
    failed.close();
});

test('the board says what it recommends, how sure it is, what is not known, and that its voices do not agree', async () => {
    const answer = await open('war-room/1', { answers: { '/board-sessions/1': changed('board-sessions-one', (one) => { one.decision.state = 'under_review'; }) } });
    assert.match(answer.text(), /Recommended\s*A shop in the north/);
    assert.match(answer.text(), /Could come to/);
    assert.match(answer.text(), /Leave things as they are/);
    assert.match(answer.text(), /Nothing happens by itself/);
    answer.close();
    const voices = await open('war-room/1?tab=voices');
    assert.match(voices.text(), /They do not agree/);
    assert.equal(voices.all('article').length, 8);
    voices.close();
    const none = await open('war-room/2');
    assert.match(none.text(), /No option can be recommended yet/);
    none.close();
});

test('an open point is given to somebody with its own words, and research begins where it is searched', async () => {
    const page = await open('war-room/2?tab=open', { answers: { 'POST /board-sessions/2/tasks': { data: { id: 9 } } } });
    await page.click('Give it to somebody: The law is not settled for: BH.');
    await page.click('Give it out');
    assert.deepEqual([sent(page)[0][1], sent(page)[0][2].title], ['/board-sessions/2/tasks', 'The law is not settled for: BH.']);
    assert.ok(page.all('a').some((one) => one.props.href?.startsWith('/strategy/research')));
    page.close();
});

test('a model is asked for words only by a person who may, and a mark is changed and taken back', async () => {
    const page = await open('war-room/1', { locale: 'ar', answers: { 'POST /board-sessions/1/words': { data: {} }, 'DELETE /board-sessions/1/mark': { data: {} } } });
    await page.click('كتابته بالعربية أيضاً');
    assert.deepEqual(sent(page)[0], ['POST', '/board-sessions/1/words', { voice: null, language: 'ar' }]);
    page.close();
    const other = await open('war-room/1', { permissions: READER, answers: { 'PUT /board-sessions/1/mark': { data: {} } } });
    assert.ok(!buttons(other).some((one) => /words|as well/.test(one)));
    await other.click('Change your mark');
    await other.fill('It was', 'wrong');
    await other.fill('Why', 'The rent was not in it');
    await other.click('Change your mark');
    assert.deepEqual(sent(other)[0], ['PUT', '/board-sessions/1/mark', { mark: 'wrong', because: 'The rent was not in it' }]);
    other.close();
});

test('a yes is given to exactly what was read, and what changed since is said before the answer', async () => {
    const page = await open('decisions/requests/1', { answers: { 'POST /requests/1/approve': fixture('requests-one') } });
    assert.match(page.text(), /Everything it rests on says the same/);
    await page.click('Approve');
    await page.click('Approve');
    assert.deepEqual([sent(page)[0][1], sent(page)[0][2].seen_digest], ['/requests/1/approve', fixture('requests-one').data.digest]);
    page.close();
    const moved = await open('decisions/requests/1', { answers: { '/requests/1': changed('requests-one', (one) => { Object.assign(one, { may_answer: false, changed_since: { is_the_same: false, changed: [{ key: 'x', text: 'The books: sales of the last twelve months', text_ar: 'الدفاتر' }], cannot_be_checked: [], withheld: false } }); }) } });
    assert.match(moved.text(), /What it rests on has changed since it was asked/);
    assert.match(moved.text(), /The books: sales of the last twelve months/);
    assert.ok(!buttons(moved).includes('Approve'));
    moved.close();
});

test('whoever may not read all that a request rests on is told so, and neither that it moved nor that it is the same', async () => {
    const page = await open('decisions/requests/1', { answers: { '/requests/1': changed('requests-one', (one) => { Object.assign(one, { changed_since: { is_the_same: null, changed: [], cannot_be_checked: [], withheld: true } }); }) } });
    assert.match(page.text(), /may have changed that you may not see/);
    assert.doesNotMatch(page.text(), /says the same|has changed since it was asked/);
    page.close();
});

test('versions stand beside one another, and whether it still holds is read only when somebody asks', async () => {
    const two = await open('decisions/4?tab=versions');
    assert.deepEqual([askedOf(two, '/decisions/4/differences').get('from'), askedOf(two, '/decisions/4/differences').get('to')], ['1', '2']);
    two.close();
    const page = await open('decisions/1?tab=versions');
    assert.equal(askedOf(page, '/decisions/1/changes'), undefined);
    await page.click('Check now');
    assert.ok(askedOf(page, '/decisions/1/changes') !== undefined);
    page.close();
});

test('an outcome stands beside what was expected with what else happened, and is called no proof', async () => {
    const page = await open('accountability', { answers: { 'PUT /calibrations/1': { data: {} } } });
    assert.match(page.text(), /Difference/);
    assert.match(page.text(), /proof|prove/i);
    await page.click('Tell them as less sure');
    await page.fill('Note', 'Three of four were wrong');
    await page.click('Tell them as less sure');
    assert.deepEqual(sent(page)[0], ['PUT', '/calibrations/1', { note: 'Three of four were wrong', is_taken: true }]);
    page.close();
});

test('money, law and an answer that rest on what is not open are said to be withheld and not shown', async () => {
    const answers = { '/board-sessions/1': fixture('board-sessions-one-blind'), '/decisions/1': fixture('decisions-one-blind') };
    for (const tab of ['', '?tab=voices', '?tab=facts', '?tab=open']) {
        const page = await open(`war-room/1${tab}`, { answers, permissions: ['strategy.view'] });
        assert.match(page.text(), /not see|not open|withheld/i, tab);
        assert.ok(!/KWD/.test(page.text()), tab);
        // Of voices that are not heard here, it is not told that they agree.
        if (tab === '?tab=voices') assert.ok(/whether they agree cannot be told/.test(page.text()) && !/None speaks against/.test(page.text()));
        page.close();
    }
    const page = await open('decisions/1', { answers, permissions: ['strategy.view', 'strategy.prepare'] });
    assert.ok(!/KWD/.test(page.text()));
    assert.ok(!buttons(page).includes('Add an option'));
    page.close();
});

test('what the research found leaves as a file, and only with whoever may take it along', async () => {
    const answers = { '/research': fixture('research'), '/research/runs': fixture('research-runs'), '/research/searches': fixture('research-searches'), '/research/plan': fixture('research-plan'), '/finds': fixture('finds') };
    const page = await open('research', { answers: {
        ...answers, 'POST /research-report': { data: { id: 3, status: 'completed', row_count: 4, some_are_withheld: true, download_url: 'https://fixtures.test/api/v1/exports/download/fixture-token' } },
        '/exports/download/fixture-token': () => new Response('fixture'),
    } });
    await page.click('Findings as a file');
    await page.fill('From', '2027-01-01');
    await page.fill('To', '2027-01-31');
    const saved = [];
    const { createElement } = document;
    document.createElement = (tag) => (tag === 'a' ? { click() { saved.push(this.download); }, remove() {} } : createElement(tag));
    try { await page.click('Make the file'); } finally { document.createElement = createElement; }
    assert.deepEqual(sent(page)[0], ['POST', '/research-report', { from: '2027-01-01', to: '2027-01-31', format: 'xlsx' }]);
    assert.deepEqual(saved, ['research-2027-01-01-2027-01-31.xlsx']);
    page.close();
    const reader = await open('research', { answers, permissions: READER });
    assert.ok(!buttons(reader).includes('Findings as a file'));
    reader.close();
});

test('somebody who may only look is shown no act', async () => {
    const page = await open('decisions/1', { permissions: READER });
    for (const act of ['Take the request back', 'Change: The choice', 'Put off']) assert.ok(!buttons(page).includes(act), act);
    page.close();
    const list = await open('decisions?view=decisions', { permissions: READER });
    assert.ok(!buttons(list).includes('Ask a question'));
    list.close();
    const account = await open('accountability', { permissions: READER });
    for (const act of ['Tell them as less sure', 'Approve', 'Retire']) assert.ok(!buttons(account).includes(act), act);
    account.close();
});

test('nothing on record, one that is gone, a server that fails and one that has not answered each say so', async () => {
    const none = (name) => changed(name, (rows, it) => { it.data = []; });
    const page = await open('decisions', { answers: { '/inbox': none('inbox') } });
    assert.match(page.text(), /Nothing waits now|Nothing is known to wait/);
    page.close();
    const room = await open('war-room', { answers: { '/board-sessions': none('board-sessions') } });
    assert.match(room.text(), /The board has not met yet/);
    room.close();
    const gone = await open('decisions/1', { answers: { '/decisions/1': refused(404, 'not_found', 'Not found') } });
    assert.match(gone.text(), /This question is not here/);
    gone.close();
    const down = await open('accountability', { answers: { '/accountability': refused(500, 'failed', 'Server error') } });
    assert.match(down.text(), /Try again/);
    down.close();
    const waiting = await open('war-room/1', { answers: { '/board-sessions/1': NOT_YET } });
    assert.ok(waiting.all('[aria-busy="true"]').length > 0 || waiting.text().length > 0);
    waiting.close();
});

test('a meeting whose answer is not open to the reader can still be called again, and one that came to nothing can still be marked', async () => {
    const without = (more) => changed('board-sessions-one', (one) => { Object.assign(one, { result: null, asks_the_same_still: false, state: 'heard', ...more }); one.decision.state = 'under_review'; });
    const withheld = await open('war-room/1', { answers: { '/board-sessions/1': without({ result_withheld: true }) } });
    assert.ok(buttons(withheld).includes('Call the board again'), buttons(withheld).join(', '));
    assert.doesNotMatch(withheld.text(), /Was it useful\?/);
    withheld.close();
    const bare = await open('war-room/1', { answers: { '/board-sessions/1': without({ result_withheld: false }) } });
    assert.match(bare.text(), /Was it useful\?/);
    bare.close();
});

test('where the voices stand together beside the answer, it is said that this proves nothing', async () => {
    const page = await open('war-room/1');
    assert.match(page.text(), /That they agree proves nothing/);
    page.close();
});

test('a question that was put off says until when beside the list, also where no day was set for it', async () => {
    const page = await open('decisions?view=decisions', { answers: { '/decisions': changed('decisions', (rows, it) => { it.data = [{ ...rows[0], state: 'deferred', deferred_until: '2027-03-09', decide_by: null }]; Object.assign(it.meta, { total: 1, last_page: 1, current_page: 1 }); }) } });
    assert.match(page.text(), /Put off until [^\n]*9[^\n]*\n+Open the question/);
    page.close();
});

test('the first of a later page is not called the gravest of all, and a window names the matter it is about', async () => {
    const later = (at) => changed('inbox', (rows, it) => { it.data = rows.map((one) => ({ ...one, is_overdue: false })); Object.assign(it.meta, { total: 40, last_page: 4, current_page: at }); });
    const first = await open('decisions', { answers: { '/inbox': later(1) } });
    assert.match(first.text(), /The gravest/);
    first.close();
    const second = await open('decisions?page=2', { answers: { '/inbox': later(2) } });
    assert.doesNotMatch(second.text(), /The gravest/);
    second.close();
    const page = await open('decisions');
    await page.fire(page.all('button').find((one) => 'data-row' in one.props && /Sales are 34% under/.test(one.text())), 'click');
    const times = () => page.text().split('Sales are 34% under the usual of these weeks').length;
    const before = times();
    await page.click('Put off: Nobody has taken this yet: Sales are 34% under the usual of these weeks');
    assert.equal(times(), before + 1);
    page.close();
});

test('of decisions that are not open to the reader it is neither said that none was approved nor that nothing waits', async () => {
    const page = (isWithheld) => open('accountability', { answers: { '/accountability': changed('accountability', (one) => {
        Object.assign(one, { lessons: [], calibrations: [] });
        Object.assign(one.decisions, { some_are_withheld: isWithheld, carried_out: one.decisions.carried_out.map((its) => ({ ...its, count: 0 })) });
    }) } });
    const open_ = await page(false);
    assert.match(open_.text(), /No decision was approved yet/);
    assert.match(open_.text(), /No lesson and no advice waits for a word/);
    open_.close();
    const shut = await page(true);
    assert.doesNotMatch(shut.text(), /No decision was approved yet|No lesson and no advice waits for a word/);
    shut.close();
});
