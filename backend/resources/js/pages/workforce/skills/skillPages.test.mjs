/* The library of skills in an office, one skill, and the review of what waits, as their readers meet them. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { STANDS, narrowed, standingOf } from '../../../lib/workforce/skills.js';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { skillHere, skillInLibrary, skillLibrary, skillsHere, skillsWaiting } from '../../../testing/workforceSkills.mjs';

const PAGES = ['workforce.skills', 'workforce.skill', 'workforce.skillReviews'];
const open = (path, answers, { pages = PAGES, locale = 'en', ...held } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf(pages, { locale, ...held }), '/workforce/center/offices': workforceOffices(), ...answers },
});
const HERE = '/workforce/offices/21/skills';
const CENTER = '/workforce/center/skills';
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path, body]);
/** The row of the list that begins with this name, pressed. */
const read = (page, name) => page.fire(page.all('button').find((piece) => piece.text().startsWith(name)), 'click');
const told = (page) => page.all('button').map((piece) => piece.text());

test('the library says of every skill whether it can be used here, and of one that cannot, why', async () => {
    const page = await open('/workforce/skills', { [HERE]: skillsHere() });
    const text = page.text();
    for (const said of [/Finance/, /Strategy and market/, /Everyday work/, /All \(6\)/, /Ready \(1\)/, /Something is missing An office of several companies/, /2 employees/, /Nobody yet/, /Skills that wait to be read\s+2\s+Review 2 waiting skills/]) assert.match(text, said);
    page.close();
});

test('a tab shows what stands so, a search what is called so, and nothing found says that it was narrowed', async () => {
    const page = await open('/workforce/skills?stands=closed', { [HERE]: skillsHere() });
    assert.match(page.text(), /Draft of a decision/);
    assert.doesNotMatch(page.text(), /Financial analysis/);
    page.close();

    const none = await open('/workforce/skills?q=zebra', { [HERE]: skillsHere() });
    assert.match(none.text(), /No skill fits what is chosen above/);
    await none.click('Clear the filters');
    assert.match(none.text(), /Financial analysis/);
    none.close();
});

test('whoever may not review is not led to it, and an empty library says so', async () => {
    const page = await open('/workforce/skills', { [HERE]: skillsHere() }, { pages: ['workforce.skills', 'workforce.skill'], permissions: ['workforce.view'] });
    assert.doesNotMatch(page.text(), /Review 2 waiting/);
    page.close();

    const empty = await open('/workforce/skills', { [HERE]: skillsHere([]) });
    assert.match(empty.text(), /The library holds no skill yet/);
    empty.close();
});

test('one that is not permitted names the right, who gives it and what is ready in its place', async () => {
    const page = await open('/workforce/skills/receivables_review', { [`${HERE}/receivables_review`]: skillHere('receivables_review'), [`${CENTER}/receivables_review`]: skillInLibrary('receivables_review', { governs: false }) }, { permissions: ['workforce.view'] });
    for (const said of [/Not permitted to you/, /You do not have: .?View receivables.?\. Whoever manages users can give it to you/, /What can be used instead\s+.?Financial analysis/]) assert.match(page.text(), said);
    assert.deepEqual(told(page).filter((one) => /Put on|Turn off/.test(one)), [], 'and nobody who does not govern turns it');
    page.close();
});

test('one skill tells in words what it takes, who has it and how it was used, and offers no way to run it', async () => {
    const holders = [{ deployment: 12, state: 'active', version: 1, is_older: false, name: 'Mariam', name_ar: 'مريم', title: 'Analyst', title_ar: 'محللة' }, { deployment: 13, state: 'active', version: 0, is_older: true, name: 'Yusuf', name_ar: 'يوسف', title: 'Analyst', title_ar: 'محلل' }];
    const uses = { of: 'everybody', count: 1, recent: [{ used_at: '2026-12-20T09:00:00Z', version: 1, state: 'nothing_found', why: null, said: null, took_ms: 1400, coverage: 0.5, employee: null }] };
    const page = await open('/workforce/skills/financial_analysis', { [`${HERE}/financial_analysis`]: skillHere('financial_analysis', { holders, uses }), [`${CENTER}/financial_analysis`]: skillInLibrary('financial_analysis') });
    const text = page.text();
    for (const said of [/It can be used here now/, /The question.? \(always\)/, /Figures, as the records have them/, /Mariam/, /may read with it and draft nothing/, /Used 1 time in the last 30 days/, /Nothing found/, /A person, without an employee/, /It holds to its contract/, /No version of it has been looked at yet/]) assert.match(text, said);
    assert.doesNotMatch(text, /"type"|properties/);
    assert.deepEqual(told(page).filter((one) => /\b(Run|Use|Start)\b/.test(one)), []);
    page.close();
});

test('a skill nobody knows is not there, and is no error', async () => {
    const gone = () => new Response(JSON.stringify({ message: 'x' }), { status: 404, headers: { 'content-type': 'application/json' } });
    const page = await open('/workforce/skills/fly_away', { [`${HERE}/fly_away`]: gone, [`${CENTER}/fly_away`]: gone });
    assert.match(page.text(), /There is no such skill/);
    page.close();
});

test('turning one off says that it is off everywhere, takes a reason and reads again what stands', async () => {
    const at = '/workforce/skills/financial_analysis';
    const page = await open(at, { [`${HERE}/financial_analysis`]: skillHere('financial_analysis'), [`${CENTER}/financial_analysis`]: skillInLibrary('financial_analysis'), [`POST ${CENTER}/financial_analysis/off`]: { data: {} } });
    await page.click('Turn off');
    assert.match(page.text(), /It stops at once in every office, also in work under way/);
    await page.fill('Reason', 'Told wrong days');
    const before = page.asked.length;
    await page.click('Turn off');
    assert.deepEqual(sent(page), [['POST', `${CENTER}/financial_analysis/off`, { reason: 'Told wrong days' }]]);
    assert.ok(page.asked.length >= before + 3, 'the office and the library are asked again');
    page.close();
});

test('what waits is ticked once it was opened, and put on together in the versions that were read', async () => {
    const answers = { [`${CENTER}/reviews`]: skillsWaiting(), [`${CENTER}/decision_draft`]: skillInLibrary('decision_draft'), [`${CENTER}/plan_draft`]: skillInLibrary('plan_draft'), [`POST ${CENTER}/reviews`]: skillLibrary({ on: ['decision_draft', 'plan_draft'] }) };
    const page = await open('/workforce/skills/review', answers);
    assert.equal(page.all('input').some((one) => one.props.type === 'checkbox' && one.props.checked), false, 'nothing is ticked before somebody ticks it');
    assert.doesNotMatch(page.text(), /skills? read|Put on/, 'and nothing is offered to be put on');
    assert.doesNotMatch(page.text(), /Financial analysis/, 'what is on does not wait');
    for (const name of ['Draft of a decision', 'Draft of a plan']) {
        await read(page, name);
        const boxes = page.all('input').filter((one) => one.props.type === 'checkbox');
        assert.equal(boxes.length, 1, 'only the one that lies open can be ticked');
        await page.fire(boxes[0], 'change', { target: { checked: true } });
    }
    await page.click('Put on');
    await page.fill('What you looked at', 'Both read');
    await page.click('Put on');
    assert.deepEqual(sent(page), [['POST', `${CENTER}/reviews`, { skills: [{ key: 'decision_draft', version: 1 }, { key: 'plan_draft', version: 1 }], note: 'Both read' }]]);
    page.close();
});

test('a review sends back what the page showed of each, and the list is read again where somebody decided meanwhile', async () => {
    const waiting = skillsWaiting();
    waiting.data.skills = waiting.data.skills.map((one) => (one.key === 'decision_draft' ? { ...one, seen: '0123456789abcdef' } : { ...one, seen: null }));
    const refused = () => new Response(JSON.stringify({ message: 'Refused', message_ar: 'مرفوض', problems: ['another_state:decision_draft'] }), { status: 422 });
    const answers = { [`${CENTER}/reviews`]: waiting, [`${CENTER}/decision_draft`]: skillInLibrary('decision_draft'), [`POST ${CENTER}/reviews`]: refused };
    const page = await open('/workforce/skills/review', answers);
    const reads = () => page.asked.filter(({ method, path }) => method === 'GET' && path.endsWith('/reviews')).length;
    const before = reads();
    await read(page, 'Draft of a decision');
    for (const box of page.all('input').filter((one) => one.props.type === 'checkbox')) await page.fire(box, 'change', { target: { checked: true } });
    await page.click('Put on');
    await page.fill('What you looked at', 'Read');
    await page.click('Put on');
    assert.deepEqual(sent(page), [['POST', `${CENTER}/reviews`, { skills: [{ key: 'decision_draft', version: 1, seen: '0123456789abcdef' }], note: 'Read' }]]);
    assert.ok(reads() > before, 'what stands now is read again');
    page.close();
});

test('whoever governs some of the offices reads what waits, and is told who puts it on', async () => {
    const page = await open('/workforce/skills/review', { [`${CENTER}/reviews`]: skillsWaiting(), [`${CENTER}/decision_draft`]: skillInLibrary('decision_draft', { governs: false }) });
    await read(page, 'Draft of a decision');
    assert.match(page.text(), /Whoever administers the center, or governs every office, puts it on/);
    assert.doesNotMatch(page.text(), /I have read it/);
    page.close();
});

test('one that breaks its contract says how and cannot be ticked', async () => {
    const page = await open('/workforce/skills/review', { [`${CENTER}/reviews`]: skillsWaiting(), [`${CENTER}/decision_draft`]: skillInLibrary('decision_draft', { passed: false }) });
    await read(page, 'Draft of a decision');
    assert.match(page.text(), /It breaks its contract/);
    assert.match(page.text(), /It acts outside/);
    assert.doesNotMatch(page.text(), /I have read it/);
    page.close();
});

test('a reason this client does not know is never told as ready, and every state is in one tab', () => {
    assert.equal(standingOf({ ready: false, why: 'something_new' }), 'unknown');
    assert.equal(standingOf({ ready: true, why: null }), 'ready');
    assert.equal(standingOf({ on: false, why: 'changed_since_review' }), 'waiting');
    assert.deepEqual(Object.values(STANDS).flat().sort(), ['elsewhere', 'failed', 'missing', 'off', 'ready', 'refused', 'unknown', 'waiting']);
});

test('a word is found in either language, without its marks', () => {
    const { skills } = skillsHere().data;
    assert.deepEqual(narrowed(skills, { q: 'محفظه' }).map(({ key }) => key), []);
    assert.deepEqual(narrowed(skills, { q: 'مَحفظة' }).map(({ key }) => key), ['group_portfolio']);
    assert.deepEqual(narrowed(skills, { q: 'draft plan' }).map(({ key }) => key), ['plan_draft']);
    assert.deepEqual(narrowed(skills, { shelf: 'strategy', leaves: 'draft' }).map(({ key }) => key), ['decision_draft', 'plan_draft']);
});

test('in Arabic nothing of the three pages is left in English', async () => {
    const answers = { [HERE]: skillsHere(), [`${CENTER}/reviews`]: skillsWaiting(), [`${HERE}/group_portfolio`]: skillHere('group_portfolio'), [`${CENTER}/group_portfolio`]: skillInLibrary('group_portfolio'), [`${CENTER}/decision_draft`]: skillInLibrary('decision_draft') };
    for (const path of ['/workforce/skills', '/workforce/skills/group_portfolio', '/workforce/skills/review']) {
        const page = await open(path, answers, { locale: 'ar' });
        if (path.endsWith('review')) await read(page, 'مسودة قرار');
        assert.match(page.text(), /المهار/);
        assert.doesNotMatch(page.text(), /[A-Za-z]{3,}/, path);
        page.close();
    }
});
