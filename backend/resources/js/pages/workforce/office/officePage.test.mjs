/* The Virtual Headquarters on the screen: the plan and the list tell the same, what is chosen is told beside it, and each state is said. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';
import { MARKS, POSTURES } from '../../../office/contract.js';
import { asDrawn } from '../../../lib/workforce/office.js';
import { FIGURES, OFFICE_PAGES, after, figure, houses, now, panel } from '../../../testing/workforceOffice.mjs';

const O = '/workforce/offices/21';
const open = (path = '/workforce/office?office=21&at=f1', answers = {}, { locale = 'en', pages = [], ...options } = {}) => openPage(path, {
    locale, ...options,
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
    const acts = ['Talk', 'Give work', 'Pause', 'Pause this work', 'Stop this work'];
    assert.deepEqual(buttons(page).filter((name) => acts.includes(name)), acts, 'what stops somebody stands last');
    await press(page, /^Close$/);
    assert.doesNotMatch(clean(page.text()), /Now: ?Read the books/);
    page.close();
});

test('steps nobody knows the number of are never a share', async () => {
    const unknown = figure('d1', 'Layla', { state: 'working', mark: 'busy', doing: { ...FIGURES[0].doing, steps_done: 2, steps_known: null, steps_said: null } });
    const address = '/workforce/office?office=21&at=f1&picked=d1';
    const page = await open(address, { [`${O}/now`]: now({ figures: [unknown] }), [`${O}/figures/d1`]: panel('d1', { steps: [] }) });
    assert.match(clean(page.text()), /Steps not known yet/);
    assert.ok(!/\d+ ?%/.test(clean(page.text())));
    page.close();

    // Where the answer has the steps themselves, their list tells it and nothing says that they are not known.
    const told = await open(address, { [`${O}/now`]: now({ figures: [unknown] }) });
    assert.match(clean(told.text()), /\d steps/);
    assert.doesNotMatch(clean(told.text()), /Steps not known yet/);
    assert.ok(!/\d+ ?%/.test(clean(told.text())));
    told.close();
});

test('whoever may not act is offered nothing, and what is closed to them is said to be closed', async () => {
    const closed = figure('d1', 'Layla', { state: 'working', mark: 'busy', seat: 'r1.d1:1', said: { en: 'Working', ar: 'يعمل' }, why: { en: 'What it is about is not yours to read.', ar: 'ليس لك أن تقرأه.' }, is_withheld: true, may: [] });
    const page = await open('/workforce/office?office=21&at=f1&picked=d1', { [`${O}/now`]: now({ figures: [closed] }), [`${O}/figures/d1`]: panel('d1', { work: null, doing: [], steps: [], approvals: [], timeline: [] }) });
    assert.match(clean(page.text()), /not yours to read/);
    assert.ok(!buttons(page).some((one) => ['Talk', 'Give work', 'Pause', 'Stop this work'].includes(one)));
    page.close();
});

test('the page leads to arranging the office and to its meetings, for whoever has those pages and may do it', async () => {
    const led = (page) => page.all('nav').filter((one) => one.props.class === 'hq__links').flatMap((one) => one.all('a')).map((one) => one.props.href);
    const pages = ['workforce.rooms', 'workforce.meetings'];
    const seen = async (...asked) => { const page = await open(undefined, ...asked); const found = led(page); page.close(); return found; };
    assert.deepEqual(await seen({}, { pages }), ['/workforce/rooms', '/workforce/meetings']);
    assert.deepEqual(await seen(), []);
    assert.deepEqual(await seen({ [`${O}/now`]: now({ office: { ...now().data.office, may: ['talk'] } }) }, { pages }), []);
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

test('whoever meets without a desk in the house is told on the plate of the room and in it, by name where the reader may know it', async () => {
    const told = (others, figures = []) => now({ gatherings: now().data.gatherings.map((one) => ({ ...one, figures, others })) });
    const page = await open(undefined, { [`${O}/now`]: told({ count: 2, names: ['Sara Noor', 'Adel Fares'] }) });
    await press(page, /^Meeting room.*2 take part without a desk in this house/);
    assert.match(clean(page.text()), /2 take part without a desk in this house: Sara Noor, Adel Fares/);
    assert.doesNotMatch(clean(page.text()), /Nobody meets here now/);
    page.close();

    const closed = await open(undefined, { [`${O}/now`]: told({ count: 1, names: [] }) }, { locale: 'ar' });
    await press(closed, /مشارك واحد لا مكتب له في هذا المقر/);
    assert.match(clean(closed.text()), /مشارك واحد لا مكتب له في هذا المقر(?!:)/);
    closed.close();
});

test('the floor where a meeting is held is marked in the list of floors, whatever floor is in view', async () => {
    const page = await open('/workforce/office?office=21&at=f2');
    const [met, ...others] = page.all('button').filter((one) => /Meeting now/.test(clean(one.text())));
    assert.match(clean(met.text()), /^Ground floor.*Meeting now/);
    assert.equal(others.length, 0);
    await page.fire(met, 'click');
    assert.ok(buttons(page).some((one) => one.startsWith('Meeting room')));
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

/*
 * Every row of the one table (docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md; `HowSomebodyStandsTest` holds it against the
 * records), with its own words, so that nothing is said here that the answer did not say.
 */
const ROWS = [...readFileSync(new URL('../../../../../../docs/v6/OFFICE_DESIGN_AND_STATE_MAPPING.md', import.meta.url), 'utf8')
    .matchAll(/^\| `([a-z_]+)` \|[^|]+\| `([a-z_]+)` \| `([a-z_]+)` \| `([a-z_]+)` \| ([a-z]+) \|$/gm)].map(([, row, state, posture, mark, place], n) => {
    const said = `Row ${row.replaceAll('_', ' ')}`;

    return figure(`${row.startsWith('person') ? 'u' : 'd'}${100 + n}`, `Nr${n}`, { state, posture, mark, room: place === 'none' ? null : 'r1', is_at_work: false, said: { en: said, ar: said } });
});

test('whatever state somebody is in: the model, the plan, the list and the management view have the same words and the same sign for it', async () => {
    assert.ok(ROWS.length > 25);
    const signs = (piece) => piece.all('svg').map((one) => String(one.props.class)).filter((name) => name.startsWith('sign ')).map((name) => name.match(/sign--(\w+)/)[1]);
    const tells = (piece, one) => new RegExp(`${one.name}(?!\\d).*${one.said.en}(?! (without|at its))`).test(nameOf(piece));

    // Fourteen at a time: a list shows no more before it is asked for them.
    for (const some of [ROWS.slice(0, 14), ROWS.slice(14)]) {
        const given = new Map(asDrawn(some).map((one) => [one.id, one]));
        const plan = await open(undefined, { [`${O}/now`]: now({ figures: some }) });
        const inPlan = new Map(some.map((one) => [one.id, plan.all('button').find((piece) => nameOf(piece).startsWith(`${one.name},`))]));
        const signsInPlan = new Map([...inPlan].map(([id, piece]) => [id, piece && [tells(piece, some.find((one) => one.id === id)), ...signs(piece)]]));
        const listed = new Map();
        for (const count of plan.all('button').filter((piece) => piece.props['aria-expanded'] !== undefined && /[1-9]$/.test(clean(piece.text()))).map((piece) => clean(piece.text()))) {
            await plan.fire(plan.all('button').find((piece) => clean(piece.text()) === count), 'click');
            for (const row of plan.all('li')) for (const one of some) if (tells(row, one)) listed.set(one.id, [...(listed.get(one.id) ?? []), ...signs(row)]);
        }
        // Nobody's steps were told, so nobody's are shown.
        assert.doesNotMatch(clean(plan.text()), /\d ?%|of \d+ steps/);
        plan.close();

        const management = await open('/workforce/office?office=21&view=management', { [`${O}/now`]: now({ figures: some }) });
        const rows = management.all('tr').map((row) => [row, signs(row)]);
        for (const one of some) {
            const model = given.get(one.id);
            assert.ok(model.posture in POSTURES && MARKS.includes(model.mark), one.said.en);
            const [, [sign] = []] = rows.find(([row]) => tells(row, one)) ?? [];
            assert.ok(sign, `${one.said.en}: not in the management view`);
            assert.equal(sign === 'free' ? 'off' : sign, model.mark, one.said.en); // the engine has the grey ring under the name `off`
            assert.equal(sign === 'free', ['available', 'queued'].includes(one.state), one.said.en);
            assert.deepEqual(listed.get(one.id), [sign], `${one.said.en}: not in the list, or otherwise`);
            assert.deepEqual(signsInPlan.get(one.id), model.room === null ? undefined : [true, sign], `${one.said.en}: not in the plan, or otherwise`);
        }
        management.close();
    }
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

test('on its first day the house stands with its rooms, and the first step in the place of whoever needs somebody', async () => {
    const page = await open(undefined, { [`${O}/now`]: now({ figures: [], gatherings: [] }) });
    const said = clean(page.text());
    assert.match(said, /Nobody works here yet The rooms are ready/);
    assert.match(said, /Ground floor/);
    assert.doesNotMatch(said, /0 of 0|Waiting for somebody ?0|Nobody is in the house now/);
    page.close();
    const list = await open('/workforce/office?office=21&view=management', { [`${O}/now`]: now({ figures: [], gatherings: [] }) });
    assert.match(clean(list.text()), /Nobody works in this office yet/);
    list.close();
});

test('in the management view the keyboard goes into what is opened, and back to the row it came from', async () => {
    const page = await open('/workforce/office?office=21&view=management');
    assert.equal(page.all('table')[0].props['aria-label'], 'Everybody in this office');
    const row = page.all('button').find((piece) => /^Layla/.test(nameOf(piece)));
    row.focus();
    await page.fire(row, 'click');
    const card = page.all('section').find((piece) => piece.contains(document.activeElement));
    assert.match(clean(card?.text() ?? ''), /Now: ?Read the books/);
    await page.fire(card.all('button').find((piece) => nameOf(piece) === 'Close'), 'click');
    assert.match(nameOf(document.activeElement), /^Layla/);
    page.close();
});

test('beside the roll call whoever needs somebody stays there while one of them is open, and the keyboard comes back to the row', async () => {
    const page = await open('/workforce/office?office=21&view=management');
    const row = page.all('button').find((piece) => /^Huda.*Failed/.test(nameOf(piece)) || /^Omar.*approval/.test(nameOf(piece)));
    row.focus();
    await page.fire(row, 'click');
    assert.equal(row.props['aria-pressed'], true);
    const card = page.all('section').find((piece) => piece.contains(document.activeElement));
    await page.fire(card.all('button').find((piece) => nameOf(piece) === 'Close'), 'click');
    assert.equal(nameOf(document.activeElement), nameOf(row));
    page.close();
});

test('the roll call narrows the list to those of one standing, and gives it back whole', async () => {
    const page = await open('/workforce/office?office=21&view=management');
    const rows = () => page.all('tr').length;
    const whole = rows();
    await press(page, /^Working ?1$/);
    assert.equal(rows(), 2);
    await press(page, /^Working ?1$/);
    assert.equal(rows(), whole);
    page.close();
});

test('from the list beside the office the keyboard comes back to that list, whose row went with it', async () => {
    const page = await open('/workforce/office?office=21');
    const beside = () => page.all('section').find((piece) => piece.props['aria-label'] === 'Needs somebody');
    // A browser puts the focus on the page itself when the row it was on is taken away with its list.
    document.activeElement = document.body;
    await page.fire(beside().all('button')[0], 'click');
    assert.ok(!beside());
    const card = page.all('section').find((piece) => piece.contains(document.activeElement));
    await page.fire(card.all('button').find((piece) => nameOf(piece) === 'Close'), 'click');
    assert.equal(document.activeElement?.tag, 'h2');
    assert.equal(clean(document.activeElement.text()), 'Needs somebody');
    page.close();
});

test('where a device cannot draw the model, or its files do not come, the plan stands there with everybody and says why', async () => {
    const plain = await open();
    assert.match(clean(plain.text()), /cannot draw the model, so here is the plan/);
    assert.ok(buttons(plain).some((name) => /Layla/.test(name)));
    plain.close();

    // A device that says it can, and whose engine then does not come.
    globalThis.WebGL2RenderingContext = class {};
    try {
        const page = await open(undefined, {}, { drawing: 'model' });
        await press(page, /^Model$/);
        // Until the model stands, the house is there as its plan and can be used.
        assert.ok(buttons(page).some((name) => /Layla/.test(name)), 'nobody waits before an empty picture');
        await page.until(() => /so here is the plan/.test(clean(page.text())));
        assert.match(clean(page.text()), /so here is the plan/);
        assert.ok(buttons(page).some((name) => /Layla/.test(name)));
        page.close();
    } finally {
        delete globalThis.WebGL2RenderingContext;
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

test('over all houses the page says that all are shown, and what is counted of one names it and leads back into it', async () => {
    const page = await open();
    assert.match(clean(page.text()), /1 of 5 are at work now/);
    await press(page, /^All houses$/);
    await page.settle();
    const said = clean(page.text());
    assert.equal(clean(page.all('h1').at(-1).text()), 'All houses');
    assert.doesNotMatch(said, /are at work now|Waiting for someone ?\d|Headquarters of Rosalie/);
    await press(page, /^2 ?Needs somebody in Rosalie Trading/);
    assert.match(clean(page.text()), /Headquarters of Rosalie Trading[\s\S]*Needs somebody/);
    page.close();
});

test('what waits for the reader stands right under how somebody stands, before every other act', async () => {
    const waits = (state, over = {}) => figure('d2', 'Omar', { state, mark: 'waits', seat: 'r1.d2:1', said: { en: 'Waits', ar: 'ينتظر' }, doing: { ...FIGURES[0].doing, to: '/workforce/work/31?office=21' }, ...over });
    for (const [state, told, asks] of [['waiting_approval', panel('d2'), 'Decide on the approval'], ['waiting_answer', panel('d2', { approvals: [] }), 'Answer its question']]) {
        const page = await open('/workforce/office?office=21&at=f1&picked=d2', { [`${O}/now`]: now({ figures: [waits(state)] }), [`${O}/figures/d2`]: told }, { pages: ['workforce.work', 'workforce.work.item'] });
        const said = clean(page.text());
        assert.ok(said.indexOf(asks) > 0 && said.indexOf(asks) < said.indexOf('Talk') && said.indexOf('Talk') < said.indexOf('Pause'), `${asks}: ${said.slice(-600)}`);
        page.close();
    }
    const idle = await open('/workforce/office?office=21&at=f1&picked=d4', { [`${O}/figures/d4`]: panel('d4', { approvals: [] }) });
    assert.doesNotMatch(clean(idle.text()), /Decide on the approval|Answer its question/);
    idle.close();
});

test('several reviews of one employee say which work each is about', async () => {
    const reviews = [{ id: 5, what: 'gets', order: 31, is_yours: false, to: '/workforce/quality/reviews/5' }, { id: 6, what: 'gets', order: 90, is_yours: false, to: '/workforce/quality/reviews/6' }];
    const page = await open('/workforce/office?office=21&at=f1&picked=d1', { [`${O}/figures/d1`]: panel('d1', { reviews }) }, { pages: ['workforce.quality', 'workforce.quality.item', 'workforce.quality.reviews'] });
    assert.match(clean(page.text()), /See the review: Week of the bank ?See the review: 2/);
    page.close();
});

test('what kind of being needs somebody is written once where all are alike, and at each where they are not', async () => {
    const page = await open();
    assert.equal(clean(page.text()).match(/All of them AI employees/g)?.length, 1);
    page.close();
    const mixed = await open(undefined, { [`${O}/now`]: now({ figures: [...FIGURES, figure('u8', 'Nora', { state: 'waiting_answer', mark: 'waits', said: { en: 'Waits for an answer', ar: 'ينتظر جواباً' } })] }) });
    assert.doesNotMatch(clean(mixed.text()), /All of them/);
    mixed.close();
});

test('every house stands in the list however many pages they fill, each with its own count and none added up', async () => {
    const [first, second] = houses().data;
    const page = await open(undefined, { '/workforce/mine/houses': ({ query }) => (query.get('page') === '2'
        ? { data: [{ ...second, id: 'o23', office_id: 23, name: 'Northern Lamps', at_work: 1, of: 2, to: '/workforce/office?office=23' }], meta: { last_page: 2 } }
        : { data: [{ ...first, at_work: 1, of: 1 }, { ...second, at_work: 1, of: 1 }], meta: { last_page: 2 } }) });
    await press(page, /^All houses$/);
    await page.settle();
    const said = clean(page.text());
    assert.match(said, /Northern Lamps ?1 of 2 at work/);
    assert.equal(askedFor(page, '/workforce/mine/houses'), 2);
    assert.doesNotMatch(said, /(2 of 2|3 of 4) at work/);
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

test('where the model cannot be drawn, or less motion is wished for, the plan stands in its place at once, whole and to be used', async () => {
    const before = { WebGL2RenderingContext: globalThis.WebGL2RenderingContext, matchMedia: globalThis.matchMedia };
    const stands = async (says) => {
        const page = await open();
        await new Promise((done) => { setTimeout(done, 400); });
        const said = clean(page.text());
        if (says) assert.match(said, says);
        assert.equal(page.all('canvas').length, 0, 'no empty picture');
        await press(page, /^Layla, Working/);
        assert.match(clean(page.text()), /Now: ?Read the books/);
        page.close();
    };
    try {
        // a browser that knows the graphics and has none to give, as with a lost or forbidden card
        globalThis.WebGL2RenderingContext = class {};
        await stands(/cannot draw the model, so here is the plan/);
        globalThis.matchMedia = (query) => ({ matches: query.includes('reduced-motion'), addEventListener() {}, removeEventListener() {} });
        await stands(null);
    } finally {
        for (const [name, was] of Object.entries(before)) if (was === undefined) delete globalThis[name]; else globalThis[name] = was;
    }
});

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

test('a page nobody looks at asks nothing, and asks at once when somebody looks again', async () => {
    const { addEventListener, visibilityState } = globalThis.document;
    const heard = [];
    globalThis.document.addEventListener = (name, run) => { if (name === 'visibilitychange') heard.push(run); };
    try {
        const page = await open(undefined, { [`${O}/now`]: soon() });
        globalThis.document.visibilityState = 'hidden';
        for (const run of heard) run();
        await nextAnswer();
        assert.equal(askedFor(page, `${O}/events`), 0);
        globalThis.document.visibilityState = 'visible';
        for (const run of heard) run();
        await new Promise((done) => { setTimeout(done, 20); });
        assert.equal(askedFor(page, `${O}/events`), 1);
        page.close();
    } finally {
        Object.assign(globalThis.document, { addEventListener, visibilityState });
    }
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

const calm = { data: { may: true, problems: [], warnings: [], cannot: [], goes_on: [], work: { running: 1, waiting: 0, employees: 1 }, in_flight: null } };
const elsewhere = { order: 90, title: 'Pay the salaries', stage: 'running', step: null, steps_done: null, steps_known: null, steps_said: null, to: null };
const goesOn = (over) => ({ [`${O}/now`]: soon(), [`${O}/events`]: after({ seq: 41, known: 'k2', poll_after: 60, figures: [{ ...FIGURES[0], ...over }] }), [`${O}/emergency/foreseen`]: calm });
const sent = (page) => page.asked.filter(({ method }) => method === 'POST').map(({ path, body }) => [path, body]);

for (const [now2, over] of [['goes on to other work', { doing: elsewhere }], ['has nothing in hand any more', { doing: null, state: 'available', is_at_work: false }]]) {
    test(`what an act was opened for stays its work while its employee ${now2}, and the dialog says so`, async () => {
        for (const [button, act, title, path] of [['Pause this work', 'Pause', /^Pause Week of the bank\?$/, `${O}/emergency`], ['Stop this work', 'Stop', /^Stop “Week of the bank”\?$/, `${O}/orders/31/cancel`]]) {
            const page = await open('/workforce/office?office=21&at=f1&picked=d1', { ...goesOn(over), [`POST ${path}`]: { data: {} } });
            await press(page, new RegExp(`^${button}$`));
            assert.doesNotMatch(clean(page.text()), /no longer what/);
            await nextAnswer();
            assert.ok(page.all('h2').some((one) => title.test(clean(one.text()))), page.all('h2').map((one) => clean(one.text())).join(' | '));
            assert.match(clean(page.text()), /This is no longer what Layla is at/);
            await page.fill('Reason', 'Look first');
            await page.fire(page.all('button').filter((one) => nameOf(one) === act).at(-1), 'click');
            const [[to, body]] = sent(page);
            assert.equal(to, path);
            if (act === 'Pause') assert.deepEqual([body.scope, body.kind, body.target], ['run', 'pause', 31]);
            else assert.deepEqual(body, { seen: 6, why: 'Look first' });
            page.close();
        }
    });
}

test('work is called off only by whoever may, whatever else they may do', async () => {
    const page = await open('/workforce/office?office=21&at=f1&picked=d1', { [`${O}/figures/d1`]: panel('d1', { work: { order: 31, seen: 6, may: [] } }) });
    assert.ok(buttons(page).includes('Pause this work') && !buttons(page).includes('Stop this work'));
    page.close();
});

test('a picture that has to be asked for whole and does not come is old, and is taken away where it is refused', async () => {
    for (const [status, stays] of [[500, true], [403, false]]) {
        let first = true;
        const page = await open(undefined, { [`${O}/now`]: () => { const answer = first ? soon() : refusal(status, { message: 'x' })(); first = false; return answer; }, [`${O}/events`]: after({ resync: true, poll_after: 60 }) });
        await nextAnswer();
        const said = clean(page.text());
        assert.equal(/connection was lost[\s\S]*As of Dec 25, 2026/.test(said), stays, String(status));
        assert.equal(/1 of 5 are at work now/.test(said), stays, String(status));
        page.close();
    }
});

test('the panel and the list say of whoever is held, busy or closed what is known, and never that they have nothing', async () => {
    const both = (en) => ({ en, ar: en });
    const some = [
        figure('d1', 'Held', { state: 'paused', mark: 'stopped', said: both('Paused'), waiting: 3 }), figure('d2', 'Looks', { state: 'queued', said: both('Queued'), why: both('A result waits for its look.'), waiting: 0 }),
        figure('d3', 'Closed', { state: 'working', mark: 'busy', said: both('Works'), why: both('It is work whose details are not open to you.'), is_withheld: true, may: [] }),
        figure('u7', 'Busy', { state: 'working', mark: 'busy', said: both('Works'), why: both('Says that they are busy.'), may: [] }),
    ];
    for (const { id } of some) {
        const page = await open(`/workforce/office?office=21&at=f1&picked=${id}`, { [`${O}/now`]: now({ figures: some }), [`${O}/figures/${id}`]: panel(id, { work: null, doing: [], steps: [], approvals: [], timeline: [] }) });
        assert.doesNotMatch(clean(page.text()), /no work in hand/, id);
        assert.equal(/3 pieces of work wait/.test(clean(page.text())), id === 'd1');
        page.close();
    }
    const list = await open('/workforce/office?office=21&view=management', { [`${O}/now`]: now({ figures: some }) });
    const said = clean(list.text());
    assert.doesNotMatch(said, /Nothing in hand/);
    assert.ok(/3 pieces of work wait/.test(said) && /Not open to you/.test(said));
    list.close();
});

test('every hour on the page is that of the office', async () => {
    const panelled = await open('/workforce/office?office=21&at=f1&picked=d1');
    assert.match(clean(panelled.text()), /Since Dec 25, 2026, 12:00/);
    panelled.close();
    const room = await open('/workforce/office?office=21&at=f1&picked=f1.m');
    assert.match(clean(room.text()), /Since Dec 25, 2026, 12:10/);
    room.close();
    const old = await open(undefined, { [`${O}/now`]: soon(), [`${O}/events`]: refusal(500, { message: 'x' }) });
    await nextAnswer();
    assert.match(clean(old.text()), /As of Dec 25, 2026, 12:24/);
    old.close();
});
