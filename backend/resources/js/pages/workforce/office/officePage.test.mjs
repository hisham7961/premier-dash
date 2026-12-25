/* The Virtual Headquarters on the screen: the plan and the list tell the same, what is chosen is told beside it, and each state is said. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { FIGURES, OFFICE_NOT_THERE_YET, OFFICE_PAGES, after, figure, houses, now, panel } from '../../../testing/workforceOffice.mjs';

const O = '/workforce/offices/21';
const open = (path = '/workforce/office?office=21&at=f1', answers = {}, { locale = 'en', pages = [], ...options } = {}) => openPage(path, {
    locale, invented: OFFICE_NOT_THERE_YET, ...options,
    answers: {
        '/auth/me': holderOf([...OFFICE_PAGES, ...pages], { locale }), '/workforce/center/offices': { data: workforceOffices() }, [`${O}/now`]: now(), [`${O}/events`]: after(), '/workforce/mine/houses': houses(), [`${O}/choices`]: { data: { department: [{ value: '2', name: 'Legal', name_ar: 'الشؤون القانونية' }], role: [] } },
        ...Object.fromEntries(FIGURES.map(({ id }) => [`${O}/figures/${id}`, panel(id)])), ...answers,
    },
});
const clean = (text) => text.replace(/[\u2060\u2066-\u2069]/g, '').replace(/\s+/g, ' ').trim();
const nameOf = (piece) => clean(piece.props['aria-label'] ?? piece.text());
const buttons = (page) => page.all('button').map(nameOf);
const press = (page, name) => {
    const found = page.all('button').find((piece) => name.test(nameOf(piece)));
    assert.ok(found, `no button ${name} among ${buttons(page).join(' | ')}`);

    return page.fire(found, 'click');
};
const refusal = (status, body = {}) => () => new Response(JSON.stringify(body), { status });
const askedFor = (page, path) => page.asked.filter((one) => one.path === path).length;

test('the plan holds the rooms with their counts, everybody who is there, and how all of them stand', async () => {
    const page = await open();
    const said = clean(page.text());
    for (const line of [/Headquarters of Rosalie Trading/, /1 of 5 are at work now/, /Finance ?1 of 2/, /Legal ?0 of 1/, /Meeting room/, /Ground floor/, /Working ?1/, /Waiting for someone ?1/, /Failed ?1/, /Available ?1/]) assert.match(said, line);
    assert.ok(buttons(page).includes('Layla, Working, Week of the bank'));
    assert.ok(!buttons(page).some((one) => one.startsWith('Amal,')), 'Amal is on the other floor');
    assert.ok(!buttons(page).some((one) => one.startsWith('Karim,')), 'whoever is away is not drawn');
    page.close();
});

test('every state is counted once, so that the counts together are everybody', async () => {
    const page = await open();
    const counts = page.all('button').filter((piece) => piece.props['aria-expanded'] !== undefined).map((piece) => Number(clean(piece.text()).match(/(\d+)$/)?.[1])).filter(Number.isInteger);
    assert.equal(counts.reduce((sum, one) => sum + one, 0), FIGURES.length);
    page.close();
});

test('somebody who is pressed is told beside the plan: what they do, the steps, what waits for a decision and what comes next', async () => {
    const page = await open();
    await press(page, /^Layla,/);
    const said = clean(page.text());
    for (const line of [/Week of the bank/, /3 of 5 steps/, /Now: ?Read the books/, /Decide on the approval/, /Close the month/, /Work began/, /Lina Haddad/]) assert.match(said, line);
    assert.equal(askedFor(page, `${O}/figures/d1`), 1);
    for (const act of ['Talk', 'Give work', 'Pause', 'Stop this work']) assert.ok(buttons(page).includes(act), act);
    await press(page, /^Close$/);
    assert.doesNotMatch(clean(page.text()), /Now: ?Read the books/);
    page.close();
});

test('steps nobody knows the number of are never a share', async () => {
    const unknown = figure('d1', 'Layla', { state: 'working', mark: 'busy', doing: { ...FIGURES[0].doing, steps_done: 2, steps_known: null, steps_said: null } });
    const page = await open('/workforce/office?office=21&at=f1&picked=d1', { [`${O}/now`]: now({ figures: [unknown] }) });
    assert.match(clean(page.text()), /Steps not known yet/);
    assert.ok(!/\d+ ?%/.test(clean(page.text())));
    page.close();
});

test('whoever may not act is offered nothing, and what is closed to them is said to be closed', async () => {
    const closed = figure('d1', 'Layla', { state: 'working', mark: 'busy', seat: 'r1.d1:1', said: { en: 'Working', ar: 'يعمل' }, why: { en: 'What it is about is not yours to read.', ar: 'ليس لك أن تقرأه.' }, is_withheld: true, may: [] });
    const page = await open('/workforce/office?office=21&at=f1&picked=d1', { [`${O}/now`]: now({ figures: [closed] }), [`${O}/figures/d1`]: panel('d1', { doing: [], steps: [], approvals: [], timeline: [] }) });
    assert.match(clean(page.text()), /not yours to read/);
    assert.ok(!buttons(page).some((one) => ['Talk', 'Give work', 'Pause', 'Stop this work'].includes(one)));
    page.close();
});

test('a room tells who sits there and which meeting is held in it', async () => {
    const page = await open();
    await press(page, /^Meeting room/);
    assert.match(clean(page.text()), /Meeting now ?Margin of the quarter/);
    await press(page, /^Finance, 1 of 2 at work/);
    const rows = page.all('button').filter((piece) => piece.props.class?.includes?.('person')).map((piece) => clean(piece.text()));
    assert.deepEqual(rows.map((one) => one.match(/Layla|Omar|Huda/)?.[0]), ['Layla', 'Omar']);
    page.close();
});

test('a count opens the list of who it is, and the floors lead through the house', async () => {
    const page = await open();
    await press(page, /^Waiting for someone/);
    assert.match(clean(page.text()), /Finance decides on it/);
    await press(page, /^Floor 1/);
    assert.ok(buttons(page).some((one) => one.startsWith('Amal,')));
    page.close();
});

test('the management view tells the same people with the same words and opens the same panel', async () => {
    const page = await open('/workforce/office?office=21&view=management');
    const said = clean(page.text());
    for (const { name } of FIGURES) assert.match(said, new RegExp(name));
    for (const line of [/Week of the bank/, /3 of 5 steps/, /Waits for an approval/, /Finance decides on it/, /Not in the house/, /Working ?1/]) assert.match(said, line);
    assert.ok(said.indexOf('Huda') < said.indexOf('Omar') && said.indexOf('Omar') < said.lastIndexOf('Layla'), 'what presses most stands first');
    await press(page, /^Layla/);
    assert.match(clean(page.text()), /Now: ?Read the books/);
    page.close();
});

test('it is narrowed as the bar says, and the house stays whole', async () => {
    const page = await open('/workforce/office?office=21&at=f1&department=2');
    const said = clean(page.text());
    assert.match(said, /Failed ?1/);
    assert.match(said, /Working ?0/);
    assert.ok(buttons(page).some((one) => one.startsWith('Finance, 1 of 2')));
    page.close();
});

test('nothing yet, a house that is being built, a refusal and a failure are each said as they are', async () => {
    const empty = await open(undefined, { [`${O}/now`]: now({ layout: null, figures: [], gatherings: [], why: 'house_is_being_built' }) });
    assert.match(clean(empty.text()), /Nobody works in this office yet/);
    empty.close();
    const built = await open(undefined, { [`${O}/now`]: now({ layout: null, why: 'house_is_being_built' }) });
    assert.match(clean(built.text()), /is being built/);
    built.close();
    for (const [status, says] of [[403, /access|permission|not open/i], [500, /again/i]]) {
        const page = await open(undefined, { [`${O}/now`]: refusal(status, { message: 'x' }) });
        assert.match(clean(page.text()), says);
        assert.doesNotMatch(clean(page.text()), /are at work now/);
        page.close();
    }
});

test('the houses of all offices are drawn without a model too, and are asked for once somebody looks at them', async () => {
    const page = await open();
    assert.equal(askedFor(page, '/workforce/mine/houses'), 0);
    await press(page, /^All houses$/);
    assert.equal(askedFor(page, '/workforce/mine/houses'), 1);
    assert.match(clean(page.text()), /Gulf Harbour ?Nobody works here yet/);
    page.close();
});

test('it is Arabic from the plate to the panel', async () => {
    const page = await open('/workforce/office?office=21&at=f1&picked=d1', {}, { locale: 'ar' });
    const said = clean(page.text());
    for (const line of [/مقر روزالي للتجارة/, /المالية ?1 من 2/, /الطابق الأرضي/, /قراءة الدفاتر/, /3 من 5 خطوات/, /بدأ العمل/]) assert.match(said, line);
    assert.doesNotMatch(said, /Finance|Ground floor|Working/);
    page.close();
});

test('the engine is loaded by the model and by the table alone, and never by the page', () => {
    const here = new URL('../../../', import.meta.url);
    for (const file of ['pages/workforce/office/OfficePage.vue', 'components/workforce/office/OfficeStage.vue', 'components/workforce/office/FlatPlan.vue', 'components/workforce/office/ManagementList.vue']) {
        assert.doesNotMatch(readFileSync(new URL(file, here), 'utf8'), /office\/(engine|table|stage)/, file);
    }
    assert.match(readFileSync(new URL('components/workforce/office/OfficeModel.vue', here), 'utf8'), /await import\('\.\.\/\.\.\/\.\.\/office\/engine\.js'\)/);
});

const nextAnswer = () => new Promise((done) => { setTimeout(done, 2300); });
/** An office whose next answer is due at once, so that a test need not wait for it long. */
const soon = (over = {}) => now({ poll_after: 1, ...over });

test('what happens in the office arrives by itself, and changes only whom it is about', async () => {
    const counts = { ...now().data.counts, at_work: 2 };
    const page = await open(undefined, { [`${O}/now`]: soon(), [`${O}/events`]: after({ seq: 41, known: 'k2', poll_after: 60, counts, figures: [figure('d2', 'Omar', { state: 'working', mark: 'busy', is_at_work: true, said: { en: 'Working', ar: 'يعمل' } })] }) });
    await nextAnswer();
    const [asked] = page.asked.filter(({ path }) => path === `${O}/events`);
    assert.deepEqual([asked.query.get('after'), asked.query.get('known')], ['40', 'k1']);
    assert.match(clean(page.text()), /2 of 5 are at work now/);
    assert.ok(buttons(page).some((one) => one.startsWith('Omar, Working')) && buttons(page).some((one) => one.startsWith('Layla, Working')));
    assert.equal(askedFor(page, `${O}/now`), 1);
    page.close();
});

test('an answer about another office is not drawn, and a lost connection is said with the hour of what still stands', async () => {
    const other = await open(undefined, { [`${O}/now`]: soon(), [`${O}/events`]: after({ office_id: 22, counts: { ...now().data.counts, at_work: 5 } }) });
    await nextAnswer();
    assert.match(clean(other.text()), /1 of 5 are at work now/);
    other.close();

    const page = await open(undefined, { [`${O}/now`]: soon(), [`${O}/events`]: refusal(500, { message: 'x' }) });
    await nextAnswer();
    assert.match(clean(page.text()), /connection was lost[\s\S]*As of Dec 25, 2026/);
    assert.match(clean(page.text()), /1 of 5 are at work now/);
    page.close();
});

test('a picture that is no longer the reader’s to see is taken away at once, and one that cannot be followed is asked for whole', async () => {
    let open21 = true;
    const page = await open(undefined, { [`${O}/now`]: () => (open21 ? soon() : refusal(403)()), [`${O}/events`]: () => { open21 = false; return refusal(403)(); } });
    await nextAnswer();
    assert.doesNotMatch(clean(page.text()), /Layla|at work now/);
    page.close();

    const again = await open(undefined, { [`${O}/now`]: soon(), [`${O}/events`]: after({ resync: true, poll_after: 60 }) });
    await nextAnswer();
    assert.equal(askedFor(again, `${O}/now`), 2);
    again.close();
});
