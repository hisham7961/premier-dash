/* The house of an office on the screen: who sits where, a draft that is kept and published, its versions, and how people look. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { HOUSE_PAGES, LAYLA, MAJED, OMAR, draftOf, house, houseAnswers, invented, someone, toldBack, version } from '../../../testing/workforceHouse.mjs';
import { desksOf } from '../../../lib/workforce/arrange.js';
import { holderOf, workforceOffices } from '../../../testing/workforce.mjs';

const O = '/workforce/offices/21';
const open = (path, answers = houseAnswers(), { locale = 'en', permissions } = {}) => openPage(path, {
    locale, answers: { '/auth/me': holderOf(HOUSE_PAGES, { locale, permissions }), '/workforce/center/offices': { data: workforceOffices() }, ...answers },
});
const clean = (text) => text.replace(/[\u2060\u2066-\u2069]/g, '').trim();
const sent = (page) => page.asked.filter(({ method, path }) => method !== 'GET' && path.startsWith('/workforce/')).map(({ method, path, body }) => [method, path, body]);
const buttons = (page) => page.all('button').map((piece) => clean(piece.props['aria-label'] ?? piece.text()));
const button = (page, name) => page.all('button').find((piece) => name.test(clean(piece.props['aria-label'] ?? piece.text())));
const press = (page, name) => { const found = button(page, name); assert.ok(found, `${name} among ${buttons(page).join(' | ')}`); return page.fire(found, 'click'); };
const refusal = (status, body = {}) => () => new Response(JSON.stringify(body), { status });
/** Here nothing can be drawn in three dimensions, so the workshop opens on the plan, with the same tools. */
const workshop = async (draft = draftOf(), more = {}, answers = {}) => {
    const page = await open('/workforce/rooms/arrange', { ...houseAnswers({ draft, ...more }), ...answers });
    await page.until(() => button(page, /^Chosen$/));
    await press(page, /^Chosen$/);
    await page.until(() => !button(page, /^Finance$/).props.disabled);

    return page;
};

test('the house is told: its version, who sits where, what is kept by hand, and the rooms kept', async () => {
    const page = await open('/workforce/rooms');
    const said = clean(page.text());
    for (const line of [/Version 3/, /by Omar Saleh/, /1 floor, 6 rooms, 12 desks/, /Majed/, /desk 1, /, /Chosen by hand/, /No desk/, /3 people, 10 free desks/, /You made this room yourself/, /Quiet room/, /1 desk/]) assert.match(said, line);
    assert.ok(buttons(page).includes('Let the office arrange it: Finance') && !buttons(page).includes('Let the office arrange it: Commerce'));
    assert.deepEqual(page.driftingFigures(), []);
    page.close();
});

test('whoever may not arrange is told so and offered nothing, and an office without rooms says when they come', async () => {
    for (const path of ['/workforce/rooms', '/workforce/rooms/arrange']) {
        const page = await open(path, houseAnswers({ may: { arrange: false } }));
        assert.match(page.text(), /You cannot arrange this office/);
        assert.ok(!buttons(page).some((one) => /Arrange the office|Another desk|draft/.test(one)));
        page.close();
        const empty = await open(path, houseAnswers({ layout: null, seats: [], version: null }));
        assert.match(empty.text(), /The office has no rooms yet/);
        empty.close();
    }
});

test('a free desk is given, that of somebody else is exchanged, and the choice goes back to the office', async () => {
    const page = await open('/workforce/rooms', { ...houseAnswers(), [`PUT ${O}/layout/seats`]: { data: house() }, [`POST ${O}/layout/seats/exchange`]: { data: house() } });
    const [first, second, third] = [house().seats[0].seat, house().seats[1].seat, 'office'];
    for (const [seat, how] of [[second, ['POST', `${O}/layout/seats/exchange`, { who: 'd13', with: 'd12' }]], [third, ['PUT', `${O}/layout/seats`, { who: 'd13', seat: null }]]]) {
        await press(page, /^Another desk: Majed/);
        await page.fill('Desk', seat);
        await press(page, /^Give this desk/);
        assert.deepEqual(sent(page).at(-1), how);
    }
    assert.notEqual(first, second);
    page.close();
});

test('what goes back to the office is said to be laid anew before it is done, and an outrun page is told', async () => {
    const said = { message: 'x', problems: ['another_was_published'], details: [{ code: 'another_was_published', en: 'Somebody published the office since.', ar: 'نشر أحد المكتب.' }] };
    const page = await open('/workforce/rooms', { ...houseAnswers(), [`PUT ${O}/layout/modes`]: refusal(409, said) });
    await press(page, /^Let the office arrange it: Finance/);
    assert.match(page.text(), /laid out anew at once/);
    assert.equal(sent(page).length, 0);
    await press(page, /^Let the office arrange it$/);
    assert.deepEqual(sent(page).at(-1), ['PUT', `${O}/layout/modes`, { scope: 'room', id: 'r1', by_hand: false, seen: 3 }]);
    assert.match(page.text(), /Somebody published the office since/);
    page.close();
});

test('without a draft one is begun, and nothing is offered to arrange before', async () => {
    let begun = false;
    const page = await open('/workforce/rooms/arrange', { ...houseAnswers(), [`${O}/layout`]: () => ({ data: house({ draft: begun ? { lock_version: 1, from: 3, updated_at: '2026-12-25T08:00:00Z' } : null }) }), [`POST ${O}/layout/draft`]: () => { begun = true; return { data: draftOf() }; } });
    assert.ok(!buttons(page).includes('Publish'));
    await press(page, /^Begin a draft/);
    await page.until(() => buttons(page).includes('Publish'));
    page.close();
});

test('a room is changed by its fields without the picture, and the draft keeps itself', async () => {
    const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => ({ data: draftOf({ layout: body?.layout ?? invented(), lock_version: 5 }) }) });
    assert.match(page.text(), /cannot show the model/);
    await press(page, /^Finance$/);
    assert.match(page.text(), /Floor covering/);
    await page.fill('English name', 'Treasury');
    await page.until(() => sent(page).some(([method]) => method === 'PUT'));
    const [, path, body] = sent(page).find(([method]) => method === 'PUT');
    assert.equal(path, `${O}/layout/draft`);
    assert.equal(body.lock_version, 4);
    assert.equal(body.layout.floors[0].rooms.find(({ id }) => id === 'r1').names.en, 'Treasury');
    assert.ok(buttons(page).some((one) => one.startsWith('Undo')));
    page.close();
});

test('a wall is measured in metres, and a figure that cannot be is refused where it stands', async () => {
    const page = await workshop();
    await press(page, /^Finance$/);
    await page.fill('Width, m', '0.4');
    assert.match(clean(page.text()), /Between 1.5 and/);
    assert.equal(sent(page).length, 0);
    page.close();
});

test('what cannot stand is said with its place, and is not published', async () => {
    const broken = draftOf({ would: null, problems: [{ code: 'no_way_in', on: 'room', id: 'r2', other: null, text: 'x', text_ar: 'س' }] });
    broken.layout.floors[0].rooms.find(({ id }) => id === 'r2').doors = [];
    const page = await workshop(broken);
    assert.match(clean(page.text()), /Commerce has no way in\./);
    assert.ok(button(page, /^Publish$/).props.disabled);
    await press(page, /^Show: Commerce/);
    assert.match(page.text(), /Floor covering/);
    page.close();
});

test('before it is published everybody whose desk changes is named, and it is sent with what was seen', async () => {
    const page = await workshop(draftOf({ would: { move: [{ key: 'd12', who: LAYLA }], without_a_desk: [{ key: 'd13', who: MAJED }], told: [] } }), {}, { [`POST ${O}/layout/draft/publish`]: { data: house({ version: version(4) }) } });
    await press(page, /^Publish$/);
    const said = clean(page.text());
    for (const line of [/1 person gets another desk/, /Layla/, /1 person has no desk/, /Majed/]) assert.match(said, line);
    await page.fill('Note', 'Law beside finance');
    await page.fire(page.all('button').filter((piece) => clean(piece.text()) === 'Publish').at(-1), 'click');
    assert.deepEqual(sent(page).at(-1), ['POST', `${O}/layout/draft/publish`, { lock_version: 4, seen: 3, note: 'Law beside finance' }]);
    await page.until(() => page.where().path === '/workforce/rooms');
    assert.equal(page.where().path, '/workforce/rooms');
    page.close();
});

test('what somebody else published meanwhile is shown first, and only then replaced', async () => {
    let asked = 0;
    const said = { message: 'x', problems: ['another_was_published'], details: [{ code: 'another_was_published', en: 'Somebody published the office since.', ar: 'نشر أحد المكتب.' }] };
    const page = await workshop(draftOf(), {}, {
        [`POST ${O}/layout/draft/publish`]: () => { asked += 1; return asked === 1 ? refusal(409, said)() : { data: house() }; },
        [`${O}/layout/draft`]: () => ({ data: draftOf(asked === 0 ? {} : { published_since: version(4, { holds: true }) }) }),
    });
    await press(page, /^Publish$/);
    await page.fire(page.all('button').filter((piece) => clean(piece.text()) === 'Publish').at(-1), 'click');
    assert.match(clean(page.text()), /Version 4, .*by Omar Saleh/);
    await press(page, /^Publish mine instead/);
    assert.equal(sent(page).at(-1)[2].seen, 4);
    page.close();
});

const room1 = (layout) => layout.floors[0].rooms.find(({ id }) => id === 'r1');
const field = (page, label) => { const of = page.all('label').find((piece) => piece.text().startsWith(label)); return page.all('input').find((piece) => piece.props.id === of.props.for); };
const key = (page, name, more = {}) => page.fire(page.all('div').find((piece) => piece.props.class === 'stage__hand'), 'keydown', { key: name, code: `Key${name.toUpperCase()}`, stopImmediatePropagation() {}, ...more });
const nap = (ms) => new Promise((done) => { setTimeout(done, ms); });

test('a draft changed in another window is not written over; loaded again it is theirs that is gone on with, and it is kept', async () => {
    let isTheirs = false;
    const page = await workshop(draftOf(), {}, {
        [`${O}/layout/draft`]: () => { const draft = draftOf(isTheirs ? { lock_version: 9 } : {}); if (isTheirs) Object.assign(room1(draft.layout), { label: 'Books', named: true }); return { data: draft }; },
        [`PUT ${O}/layout/draft`]: ({ body }) => { if (body.lock_version === 9) return { data: draftOf({ layout: toldBack(body.layout), lock_version: 10 }) }; isTheirs = true; return refusal(409, { message: 'x', problems: ['changed_meanwhile'], details: [] })(); },
    });
    await press(page, /^Finance$/);
    await page.fill('English name', 'Treasury');
    await page.until(() => /changed this draft in another window/.test(page.text()));
    await press(page, /^Load the office again$/);
    await page.until(() => button(page, /^Chosen$/) && !/another window/.test(page.text()));
    await press(page, /^Chosen$/);
    await page.until(() => button(page, /^Books$/) && !button(page, /^Books$/).props.disabled);
    await press(page, /^Books$/);
    await page.fill('Width, m', '5');
    await page.until(() => sent(page).at(-1)[2].lock_version === 9);
    assert.equal(room1(sent(page).at(-1)[2].layout).names.en, 'Books');
    page.close();
});

test('a name stays as it is typed while the one before it is being kept', async () => {
    const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => ({ data: draftOf({ layout: toldBack(body.layout), lock_version: body.lock_version + 1 }) }) });
    await press(page, /^Finance$/);
    await page.fill('Arabic name', 'الخزانة');
    const english = field(page, 'English name');
    await page.fire(english, 'focus');
    for (const value of ['', 'Treasury and ']) {
        Object.assign(english, { value });
        await page.fire(english, 'input');
        const before = sent(page).length;
        if (value === '') await page.until(() => sent(page).length === 1 && /The draft is kept/.test(page.text()));
        else { await page.fill('Width, m', '5'); await page.until(() => sent(page).length > before && /The draft is kept/.test(page.text())); }
        assert.equal(english.props.value, value);
    }
    Object.assign(english, { value: 'Treasury and payments' });
    for (const what of ['input', 'change', 'blur']) await page.fire(english, what);
    await page.until(() => room1(sent(page).at(-1)[2].layout).names?.en === 'Treasury and payments');
    assert.deepEqual(room1(sent(page).at(-1)[2].layout).names, { en: 'Treasury and payments', ar: 'الخزانة' });
    page.close();
});

test('a name taken back is taken back on the server too', async () => {
    const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => ({ data: draftOf({ layout: toldBack(body.layout), lock_version: body.lock_version + 1 }) }) });
    await press(page, /^Finance$/);
    await page.fill('English name', 'Treasury');
    await page.until(() => sent(page).length === 1 && /The draft is kept/.test(page.text()));
    await press(page, /^Undo/);
    await page.until(() => sent(page).length === 2);
    const { layout } = sent(page)[1][2];
    assert.deepEqual([room1(layout).names, layout.floors[0].names], [null, null]);
    await press(page, /^Redo/);
    await page.until(() => sent(page).length === 3);
    assert.equal(room1(sent(page)[2][2].layout).names.en, 'Treasury');
    page.close();
});

test('what was changed while another change is being kept is kept too when the page is left', async () => {
    let answer = null;
    const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => (body.lock_version === 4 ? new Promise((done) => { answer = () => done({ data: draftOf({ layout: toldBack(body.layout), lock_version: 5 }) }); }) : { data: draftOf({ lock_version: 6 }) }) });
    await press(page, /^Finance$/);
    const types = (value) => { const english = field(page, 'English name'); Object.assign(english, { value }); for (const what of ['input', 'change']) page.fire(english, what); };
    // Not awaited: a page settles only when nothing is asked any more, and here the answer is held back.
    types('One');
    for (let n = 0; n < 500 && answer === null; n += 1) await nap(10);
    types('Two');
    await nap(20);
    page.close();
    answer();
    for (let n = 0; n < 500 && sent(page).length < 2; n += 1) await nap(10);
    const [, last] = sent(page).map(([, , body]) => body);
    assert.deepEqual([last.lock_version, room1(last.layout).names.en], [5, 'Two']);
});

test('in a narrow window the plan is looked at, and neither a hand nor a key changes anything in it', async () => {
    const was = globalThis.matchMedia;
    for (const [isWide, writes] of [[true, 1], [false, 0]]) {
        globalThis.matchMedia = (media) => ({ ...was(media), media, matches: isWide });
        const page = await open('/workforce/rooms/arrange', { ...houseAnswers({ draft: draftOf() }), [`PUT ${O}/layout/draft`]: ({ body }) => ({ data: draftOf({ layout: toldBack(body.layout), lock_version: 5 }) }) });
        await page.until(() => page.all('div').some((piece) => piece.props.class === 'stage__hand') && !/A moment/.test(page.text()) && button(page, /^Publish$/));
        await nap(50);
        assert.equal(/needs a wider window/.test(page.text()), !isWide);
        for (const name of ['n', 'Enter', 'ArrowRight', 'r']) await key(page, name);
        await nap(1500);
        assert.equal(sent(page).length, writes);
        page.close();
    }
    globalThis.matchMedia = was;
});

test('without a connection the change stays, is said not to be kept, and is sent again', async () => {
    let isOut = true;
    const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => { if (isOut) throw new TypeError('no connection'); return { data: draftOf({ layout: body.layout, lock_version: 5 }) }; } });
    await press(page, /^Finance$/);
    await page.fill('English name', 'Treasury');
    await page.until(() => /No connection/.test(page.text()));
    assert.match(page.text(), /are not kept yet/);
    isOut = false;
    await press(page, /^Keep it now$/);
    await page.until(() => /The draft is kept/.test(page.text()));
    assert.match(page.text(), /The draft is kept/);
    assert.equal(sent(page).at(-1)[2].layout.floors[0].rooms.find(({ id }) => id === 'r1').names.en, 'Treasury');
    page.close();
});

test('a window that is closed over a change that was not kept asks first, and one where everything is kept does not', async () => {
    const heard = new Set();
    const hears = window.addEventListener;
    window.addEventListener = (name, act) => { if (name === 'beforeunload') heard.add(act); };
    const asks = () => { let stops = false; heard.forEach((act) => act({ preventDefault() { stops = true; } })); return stops; };
    let isOut = true;
    try {
        const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => { if (isOut) throw new TypeError('no connection'); return { data: draftOf({ layout: body.layout, lock_version: 5 }) }; } });
        assert.ok(heard.size > 0);
        assert.equal(asks(), false);
        await press(page, /^Finance$/);
        await page.fill('English name', 'Treasury');
        assert.equal(asks(), true);
        await page.until(() => /No connection/.test(page.text()));
        assert.equal(asks(), true);
        isOut = false;
        await press(page, /^Keep it now$/);
        await page.until(() => /The draft is kept/.test(page.text()));
        assert.equal(asks(), false);
        page.close();
    } finally { window.addEventListener = hears; }
});

test('removing a desk where somebody sits names them first', async () => {
    const page = await workshop();
    await press(page, /^Finance$/);
    await press(page, /^desk$/);
    assert.match(clean(page.text()), /Who sits here[^]*Majed/);
    await press(page, /^Remove$/);
    assert.match(clean(page.text()), /The desk of Majed goes/);
    page.close();
});

test('the Delete key asks like the button before a desk or a room goes from under somebody', async () => {
    const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => ({ data: draftOf({ layout: toldBack(body.layout), lock_version: 5 }) }) });
    await press(page, /^Finance$/);
    await key(page, 'Backspace');
    assert.match(clean(page.text()), /The desk of Majed, Layla goes/);
    await nap(900);
    assert.equal(sent(page).length, 0);
    await page.fire(page.all('button').filter((piece) => clean(piece.text()) === 'Remove').at(-1), 'click');
    await page.until(() => sent(page).length === 1);
    assert.equal(room1(sent(page)[0][2].layout), undefined);
    page.close();
});

test('where more people lose their desk than are named, the question says how many more', async () => {
    const { layout, seats } = house();
    const desk = room1(layout).pieces.find(({ id }) => id === desksOf(layout)[0].piece);
    const more = Array.from({ length: 5 }, (_, n) => ({ ...desk, id: `more${n}` }));
    const draft = draftOf();
    room1(draft.layout).pieces.push(...more);
    const people = more.map(({ id }, n) => ({ ...seats[0], key: `d${30 + n}`, who: someone(30 + n, `Person${n}`, 'شخص'), seat: `${id}:${seats[0].seat.split(':')[1]}` }));
    const page = await workshop(draft, { seats: [...seats, ...people] });
    await press(page, /^Finance$/);
    await press(page, /^Remove$/);
    assert.match(clean(page.text()), /The desk of Majed, Layla, Person0, Person1 and 3 more goes/);
    page.close();
});

test('a measure there is no room for is said, and the field shows what holds', async () => {
    const page = await workshop(draftOf(), {}, { [`PUT ${O}/layout/draft`]: ({ body }) => ({ data: draftOf({ layout: toldBack(body.layout), lock_version: 5 }) }) });
    await press(page, /^Finance$/);
    const { width } = invented().floors[0];
    await page.fill('From the left, m', '39');
    const held = field(page, 'From the left, m').props.value;
    assert.ok(Number(held) + room1(invented()).w <= width, held);
    assert.match(clean(page.text()), new RegExp(`There is no room for that. It stays at ${held}`));
    await page.fill('Width, m', '41');
    assert.match(clean(page.text()), /Between 1.5 and 40/);
    page.close();
});

/** Two versions between which nothing changed. */
const unchanged = (from, to) => ({ from: { version: version(from), layout: invented() }, to: { version: version(to), layout: invented() }, floors: { added: [], removed: [] }, building: [], rooms: [] });

test('from any page of the list, going back names the version in force and counts no newer one as seen', async () => {
    let now = 41;
    const answers = { ...houseAnswers(), [`${O}/layout`]: () => ({ data: house({ version: version(now, { holds: true }) }) }), [`${O}/layout/versions`]: { data: [version(4)], meta: { current_page: 2, last_page: 2, per_page: 25, total: 40 } }, [`${O}/layout/compare`]: () => ({ data: unchanged(now - 1, now) }),
        [`POST ${O}/layout/versions/4/restore`]: ({ body }) => (body.seen === now ? { data: house() } : refusal(409, { message: 'x', problems: ['another_was_published'], details: [{ code: 'another_was_published', en: 'Somebody published the office since.', ar: 'نشر أحد المكتب.' }] })()) };
    const page = await open('/workforce/rooms/versions?page=2', answers);
    const send = () => page.fire(page.all('button').filter((piece) => clean(piece.text()) === 'Go back to this').at(-1), 'click');
    await page.until(() => button(page, /^Go back to this: 4/));
    await press(page, /^Go back to this: 4/);
    assert.match(clean(page.text()), /Version 41, .*by Omar Saleh/);
    now = 42;
    await send();
    assert.equal(sent(page).at(-1)[2].seen, 41);
    assert.match(page.text(), /Somebody published the office since/);
    await press(page, /^Cancel$/);
    await press(page, /^Go back to this: 4/);
    assert.match(clean(page.text()), /Version 42, .*by Omar Saleh/);
    await send();
    assert.equal(sent(page).at(-1)[2].seen, 42);
    page.close();
});

test('the arrangement in force leads, drawn, with what it changed in the one before it', async () => {
    const page = await open('/workforce/rooms/versions', houseAnswers());
    await page.until(() => /What it changed in version 2/.test(clean(page.text())));
    const line = () => page.all('button').find((piece) => clean(piece.text()) === 'Finance: furnished differently');
    await page.fire(line(), 'click');
    assert.equal(String(line().props['aria-pressed']), 'true', 'the line leads to its room in the plan');
    assert.ok(sent(page).length === 0, 'nothing is changed by looking');
    page.close();
});

test('two versions are compared in words, and going back says which was the newest', async () => {
    const before = invented();
    const page = await open('/workforce/rooms/versions?older=2&newer=3', {
        ...houseAnswers(), [`POST ${O}/layout/versions/2/restore`]: { data: house() },
        [`${O}/layout/compare`]: { data: { from: { version: version(2), layout: before }, to: { version: version(3), layout: invented() }, floors: { added: [], removed: [] }, building: ['character'], rooms: [{ room: 'r1', changes: ['furnished', 'grown'], desks: { from: 2, to: 3 } }] } },
    });
    const said = clean(page.text());
    for (const line of [/Finance: furnished differently, another number of seats, desks 2 to 3/, /Stone, wood or metal/, /In force/, /Law sits beside finance/, /made by the office itself/]) assert.match(said, line);
    const line = () => page.all('button').find((piece) => clean(piece.text()).startsWith('Finance: furnished'));
    assert.equal(String(line().props['aria-pressed']), 'false');
    await page.fire(line(), 'click');
    assert.equal(String(line().props['aria-pressed']), 'true', 'a line leads to its room');
    await press(page, /^Go back to this: 2/);
    assert.match(page.text(), /Nothing is lost/);
    assert.equal(page.all('span').filter((one) => /house__name--marked/.test(String(one.props.class)) || one.props.class?.['house__name--marked']).length, 2, 'the room that differs is told in both plans');
    await page.fire(page.all('button').filter((piece) => clean(piece.text()) === 'Go back to this').at(-1), 'click');
    assert.deepEqual(sent(page).at(-1), ['POST', `${O}/layout/versions/2/restore`, { seen: 3, note: null }]);
    page.close();
});

/** A colour is chosen by its word, and the one that is worn is told. */
async function wearBurgundy(page) {
    const clothes = page.all('fieldset').find((one) => clean(one.all('legend')[0]?.text() ?? '') === 'Clothes');
    const at = (name) => clothes.all('label').find((one) => clean(one.text()) === name).all('input')[0];
    assert.ok(at('Navy').props.checked);
    await page.fire(at('Burgundy'), 'change');
    assert.ok(!at('Navy').props.checked && at('Burgundy').props.checked);
}

test('an employee is dressed with the state it was read in, and a person dresses themselves for every office', async () => {
    const one = { id: 13, kind: 'standard', name: 'Majed', name_ar: 'ماجد', title: 'Accountant', title_ar: 'محاسب', look: { cast: 'w03', cloth: 'navy', accent: 'white' }, lock_version: 6 };
    const page = await open('/workforce/employees/13/look', { [`${O}/deployments/13`]: { data: one }, [`PUT ${O}/deployments/13/look`]: ({ body }) => ({ data: { ...one, look: body?.look ?? one.look, lock_version: 7 } }) });
    assert.match(page.text(), /Appearance of Majed/);
    // The title says whose look it is, and the line with the way back does not say it again.
    assert.equal(page.text().split('Majed').length - 1, 1);
    await wearBurgundy(page);
    await page.fire(page.all('form').at(-1), 'submit');
    assert.deepEqual(sent(page).at(-1), ['PUT', `${O}/deployments/13/look`, { lock_version: 6, look: { cast: 'w03', cloth: 'burgundy', accent: 'white' } }]);
    page.close();
    const mine = { who: OMAR, offices: [{ office: { id: 21, name: 'Harbour', name_ar: 'الميناء' }, person: 4, look: { cast: 'm02', cloth: 'navy', accent: 'white' }, chosen: false }] };
    const own = await open('/workforce/my-look', { '/workforce/mine/look': { data: mine }, 'PUT /workforce/mine/look': { data: mine } });
    assert.match(own.text(), /Until you choose, the office gives you a figure/);
    await wearBurgundy(own);
    await own.fire(own.all('form').at(-1), 'submit');
    assert.deepEqual(sent(own).at(-1), ['PUT', '/workforce/mine/look', { look: { cast: 'm02', cloth: 'burgundy', accent: 'white' } }]);
    own.close();
    const nowhere = await open('/workforce/my-look', { '/workforce/mine/look': { data: { who: OMAR, offices: [] } } });
    assert.match(nowhere.text(), /not a colleague in any virtual office yet/);
    nowhere.close();
});

test('in Arabic every page speaks Arabic, and takes the Arabic name', async () => {
    for (const path of ['/workforce/rooms', '/workforce/rooms/arrange', '/workforce/rooms/versions']) {
        const page = await open(path, houseAnswers({ draft: draftOf() }), { locale: 'ar' });
        await page.until(() => /[\u0600-\u06ff]/.test(page.text()) && buttons(page).length > 6);
        if (path.endsWith('arrange')) { await page.until(() => button(page, /^المختار$/)); await press(page, /^المختار$/); assert.ok(button(page, /^المالية$/)); }
        const said = clean(page.text()).replace(/Law sits beside finance|Ctrl|Enter|Esc|Delete/g, '');
        assert.doesNotMatch(said, /[A-Za-z]{3,}/);
        if (path === '/workforce/rooms') assert.match(said, /ماجد/);
        page.close();
    }
});
