/* What the openings of a view say besides their figure: what it was before, whose it is, what is not known and what an estimate rests on. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { show } from '../../testing/drawings.mjs';
import { composed } from '../../lib/enterprise/composition.js';

const { defineComponent, h, provide, ref } = await import('vue');
const part = async (path) => (await import(path)).default;
const [Currencies, Ideas, Noughts, Unknown, Worked] = [await part('./opening/CurrenciesOpening.vue'), await part('./opening/IdeasOpening.vue'), await part('./blocks/NoughtsBlock.vue'), await part('./opening/UnknownOpening.vue'), await part('./blocks/RowsAndReading.vue')];

const say = (text) => ({ key: 'invented', text, text_ar: text });
const count = (value, more = {}) => ({ state: 'ok', value, unit: 'count', ...more });
const money = (value, currency) => ({ state: 'ok', value, currency, decimals: 3, unit: 'money' });
const gone = (detail) => ({ state: 'unavailable', value: null, reason: 'x', detail, detail_ar: detail });
const tile = (key, value, more = {}) => ({ key, title: say(key), value, before: null, change: null, is_more_better: null, course: [], says: null, link: null, ...more });
const figures = (tiles, says = null) => ({ key: 'glance', kind: 'figures', title: say('At a glance'), says: says && say(says), tiles });
const table = (key, columns, rows, more = {}) => ({ key, kind: 'table', title: say(key), says: null, page: 1, pages: 1, all: rows.length, sums: {}, columns: columns.map(([name, type = 'words', isMain = false]) => ({ key: name, type, title: say(name), is_main: isMain, sort: null })), rows: rows.map((cells, at) => ({ key: `row-${at}`, link: null, tone: null, cells })), ...more });
async function told(component, props, reader) { const page = await show(component, props, reader); const text = page.plain(); page.close(); return text; }

test('figures of several currencies say what each was before, how far it moved, and what is said of all of them', async () => {
    const given = figures([tile('Sold in dinar', money('10', 'KWD'), { before: money('7', 'KWD'), change: money('3', 'KWD'), is_more_better: true }), tile('Sold in dirham', money('20', 'AED'), { before: money('25', 'AED') })], 'The rate of one of them is not on file.');
    const text = await told(Currencies, { opening: composed([given], 'a.view').opening });

    assert.match(text, /Before: [^.]*7\.000/);
    assert.match(text, /\+[^.]*3\.000/);
    assert.match(text, /Before: [^.]*25\.000/);
    assert.match(text, /The rate of one of them is not on file/);
});

test('currencies of which each has one figure stand without anything that waits beside them', async () => {
    const rows = table('by_currency', [['name'], ['owned', 'figure'], ['owed', 'figure']], [{ name: say('Dinar'), owned: money('10', 'KWD'), owed: money('0', 'KWD') }, { name: say('Dirham'), owned: money('20', 'AED'), owed: money('0', 'AED') }]);
    const { opening } = composed([rows], 'treasury.currencies');

    assert.equal(opening.currencies.length, 2);
    assert.match(await told(Currencies, { opening }), /Dinar.*Dirham/);
});

test('a figure that is nought now leads to its rows, says what it was, of how many it is nought and what an estimate rests on', async () => {
    const block = figures([
        tile('Late', count('0'), { before: count('5'), link: '/strategy' }), tile('Returned', count('0'), { says: say('0 of 12 orders') }),
        tile('Missed', count('0'), { says: say('Number of cases: 0'), before: count('0') }), tile('Lost', { state: 'estimated', value: '0', unit: 'count', basis: 'x', basis_detail: 'x', meta: {} }),
    ]);
    const page = await show(Noughts, { block });
    const text = page.plain();
    const ways = page.all('a').filter((one) => one.text().includes('Late')).length;
    page.close();

    assert.match(text, /Nought in each of these: Late, Returned, Missed,? and Lost\.|Nought in each of these: Late, Returned, Missed, Lost\./);
    assert.match(text, /Late: Before: 5/);
    assert.match(text, /Returned: 0 of 12 orders/);
    assert.doesNotMatch(text, /Number of cases: 0|Missed: Before/);
    assert.equal(ways, 1);
});

test('what was noticed names its company where there are several, and keeps its pages where not all of it is here', async () => {
    const stages = { ...figures([tile('discovered', count('0')), tile('approved', count('0'))]), key: 'stages' };
    const ideas = (more) => table('ideas', [['title', 'words', true], ['company'], ['cause', 'words', true], ['begin']], [{ title: say('Returns rise'), company: 'First Invented Company', cause: say('Returns'), begin: say('Begin') }, { title: say('Stock lies idle'), company: 'Second Invented Company', cause: say('Stock'), begin: say('Begin') }], more);
    const { opening } = composed([stages, ideas()], 'excellence.improvements');
    const of = (whose) => defineComponent({ setup: () => { provide('enterprise.whose', ref(whose)); return () => h(Ideas, { opening }); } });

    assert.match(await told(of(null), {}), /First Invented Company.*Second Invented Company/);
    assert.doesNotMatch(await told(of(3), {}), /Invented Company/);
    assert.equal(composed([stages, ideas({ page: 2, pages: 2, all: 27 })], 'excellence.improvements').opening, null);
});

test('why no figure of a view is known is said under what the page says of its sources as well', async () => {
    const opening = { isUnknown: true, needs: null, ways: null, figures: figures([tile('Margin', gone('Nobody entered what it cost.')), tile('Cost', gone('Nobody entered what it cost.'))]) };
    for (const quiet of [true, false]) assert.match(await told(Unknown, { opening, quiet }), /Nobody entered what it cost/);
});

test('a row that is read by itself says that nobody knows how it stands, and two of one name and one day are told apart', async () => {
    const block = table('findings', [['name'], ['state', 'state'], ['day', 'day'], ['store']], [{ name: 'Same finding', state: null, day: '2026-12-01', store: 'North' }, { name: 'Same finding', state: null, day: '2026-12-01', store: 'South' }]);
    const textOf = (column, value) => (value === null || value === undefined ? null : String(value));
    const page = await show(Worked, { columns: block.columns, rows: block.rows, label: 'Findings', textOf, isMissing: (value) => value === null || value === undefined });
    const [text, days] = [page.plain(), page.marks('worked__day').map((one) => one.text())];
    page.close();

    assert.match(text, /Not known:[^.]*state/);
    assert.ok(days.some((one) => one.includes('North')) && days.some((one) => one.includes('South')), days.join());
});

test('figures that are drawn as the sum they make still say what they were, and what is still in them', async () => {
    const Opening = await part('./opening/ViewOpening.vue');
    const own = 'Transfers between own accounts are still in it.';
    const given = figures([tile('bank_net', money('60', 'KWD')), tile('received', money('100', 'KWD'), { before: money('80', 'KWD'), says: say(own) }), tile('paid_from_bank', money('40', 'KWD'), { says: say(own) })]);
    const { opening } = composed([given], 'treasury.movements');

    assert.equal(opening.drawing.kind, 'steps');
    const text = await told(Opening, { opening });
    assert.match(text, /received: Before: [^A-Za-z]*(?:KWD)?[^A-Za-z]*80\.000/);
    assert.match(text, /received: .*Transfers between own accounts are still in it\..*paid_from_bank: Transfers between own accounts/);
});

test('the figure of what waits says what it was before, and so does one that is drawn as a number of things', async () => {
    const [Needs, Opening] = [await part('./opening/OpeningNeeds.vue'), await part('./opening/ViewOpening.vue')];
    const waits = { key: 'look_at', kind: 'said', title: say('Look at'), says: null, sentences: [{ said: say('One is old.'), tone: 'watch', link: null }] };
    const signal = tile('disputes_waiting', count('4'), { before: count('9') });
    const given = figures([tile('refunded', money('60', 'KWD')), tile('payment_refunds', count('12'), { before: count('31') }), signal]);
    const { opening } = composed([given, waits], 'treasury.refunds');

    assert.equal(opening.figure?.key, 'disputes_waiting');
    assert.equal(opening.drawing?.kind, 'count');
    const text = await told(Opening, { opening });
    assert.match(text, /Before: 9/);
    assert.match(text, /payment_refunds: Before: 31/);
    assert.match(await told(Needs, { block: waits, figure: { ...signal, label: 'Disputes', note: null, before: 'Before: 9', moved: null } }), /Before: 9/);
});

test('a course that leads names its lines and what was expected, also where it is called as its figure is', async () => {
    const Drawing = await part('./opening/OpeningDrawing.vue');
    const steps = ['2026-10-01', '2026-11-01', '2026-12-01'];
    const line = (key) => ({ key, title: say(key), values: ['3', '4', '5'].map((value) => count(value)) });
    const course = (lines, band) => ({ key: 'course', kind: 'course', title: say('Seen'), says: null, every: 'month', steps, lines, marks: [], band });
    const lead = { key: 'seen', label: 'Seen', value: count('5'), course: [] };
    const [two, band] = [course([line('One line'), line('Other line')], null), course([line('One line')], steps.map(() => ({ low: '2', high: '6' })))];

    assert.match(await told(Drawing, { drawing: { kind: 'course', block: two }, lead, hue: 'teal' }), /^.*One line.*Other line.*Show as|One line\s*Other line/);
    assert.match(await told(Drawing, { drawing: { kind: 'course', block: band }, lead, hue: 'teal' }), /Expected/);
});

test('what is missing below the least that has to be there is no part of what may be used, and is not drawn inside it', async () => {
    const given = figures([tile('free_kwd', money('100', 'KWD')), tile('below_kwd', money('20', 'KWD')), tile('free_aed', money('50', 'AED')), tile('below_aed', money('10', 'AED'))]);
    const drawn = async (view) => { const page = await show(Currencies, { opening: composed([given], view).opening }); const all = ['currencies__two', 'currencies__band'].map((name) => page.marks(name).length); page.close(); return all; };

    assert.deepEqual(await drawn('treasury.position'), [2, 0]);
    assert.deepEqual(await drawn('a.view'), [0, 2]);
});

test('a figure of the strip keeps the course it came with, by its name', async () => {
    const Strip = await part('./opening/FactStrip.vue');
    const fact = (label, course, hasCourse) => ({ key: label, label, value: count('5'), note: null, before: null, moved: null, link: null, course, hasCourse });
    const page = await show(Strip, { facts: [fact('Clicks', ['1', '2', '5'], true), fact('Orders', [], false)] });
    const named = page.all('svg').map((one) => one.props['aria-label']).filter(Boolean);
    page.close();

    assert.equal(named.length, 1);
    assert.match(named[0].replace(/[\u2060\u2066-\u2069]/g, ''), /Clicks: how it went lately/);
});

test('a figure told in small beside the one that leads keeps its course too', async () => {
    const Opening = await part('./opening/ViewOpening.vue');
    const steps = { key: 'left', kind: 'steps', title: say('What is left'), says: null, from: { title: say('Sold'), value: money('100', 'KWD') }, steps: [{ key: 'goods', title: say('Goods'), value: money('-50', 'KWD') }, { key: 'fees', title: say('Fees'), value: money('-10', 'KWD') }], to: { title: say('After'), value: money('40', 'KWD') } };
    const given = figures([tile('after', money('40', 'KWD')), tile('refused', count('0'), { course: ['1', '2', '0'] })]);
    const page = await show(Opening, { opening: composed([given, steps], 'a.view').opening });
    const named = page.all('svg').map((one) => one.props['aria-label']).filter((one) => /how it went lately/.test(one ?? ''));
    page.close();

    assert.equal(named.length, 1);
});
