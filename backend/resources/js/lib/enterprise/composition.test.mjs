/* How a view is set out: what leads it, what is drawn from it, what waits for somebody, and that nothing of the answer is left out. */
import assert from 'node:assert/strict';
import test from 'node:test';
import { OPENINGS, READ_ONE_BY_ONE, hueOfFigure } from './matters.js';

globalThis.window = {};
const { barsOfTable, byCurrency, comesOut, composed, standsOf, wayOf } = await import('./composition.js');

const said = (text) => ({ key: text, text, text_ar: text });
const money = (value, currency = 'KWD') => ({ state: 'ok', value, currency, decimals: 3 });
const count = (value) => ({ state: 'ok', value });
const none = { state: 'unavailable', value: null, reason: 'no_source_tells_it' };
const tile = (key, value, more = {}) => ({ key, title: said(key), value, before: null, change: null, is_more_better: null, course: [], says: null, link: null, ...more });
const figures = (...tiles) => ({ key: 'glance', kind: 'figures', title: said('At a glance'), says: null, tiles });
const table = (key, rows, more = {}) => ({ key, kind: 'table', title: said(key), says: null, page: 1, pages: 1, all: rows.length, sums: {}, columns: [
    { key: 'name', type: 'words', title: said('Name'), is_main: true, sort: null }, { key: 'state', type: 'state', title: said('State'), is_main: false, sort: null }, { key: 'amount', type: 'figure', title: said('Amount'), is_main: true, sort: null },
], rows, ...more });
const row = (key, tone, amount) => ({ key, link: null, tone: null, cells: { name: key, state: tone === null ? null : { said: said(tone), tone }, amount } });
const speaks = (key, tone) => ({ key, kind: 'said', title: said(key), says: null, sentences: [{ said: said('one'), tone, link: null }] });

test('the figure that leads is known, every other is on the page once, and what is drawn whole is not told again', () => {
    const steps = { key: 'way', kind: 'steps', title: said('way'), says: null, from: { title: said('sold'), value: money('100') }, steps: [{ key: 'a', title: said('goods'), value: money('-60') }, { key: 'b', title: said('fees'), value: none }], to: { title: said('left'), value: money('40') } };
    const given = [figures(tile('sales', none), tile('left', money('40')), tile('orders', count(3)), tile('pieces', count(5)), tile('margin', count(9)), tile('late', count(0)))];
    const { opening, rest } = composed([...given, steps, table('rows', [row('x', 'good', money('1'))])], 'a.view');

    assert.equal(opening.lead.key, 'left');
    assert.equal(opening.drawing.kind, 'steps');
    assert.deepEqual([opening.lead, opening.signal, ...opening.beside, ...opening.strip].filter(Boolean).map(({ key }) => key).sort(), ['late', 'left', 'margin', 'orders', 'pieces', 'sales']);
    assert.deepEqual(rest.map(({ key }) => key), ['rows']);
    assert.equal(new Set(opening.beside.map(({ hue }) => hue)).size, opening.beside.length, 'no two of them have one colour');
});

test('steps that do not come to their end are no picture of it, and an unknown step alone does not prevent one', () => {
    const steps = (to, second) => ({ from: { value: money('100') }, steps: [{ value: money('-60') }, { value: second }], to: { value: money(to) } });

    assert.equal(comesOut(steps('40', none)), true);
    assert.equal(comesOut(steps('30', none)), false);
    assert.equal(comesOut(steps('30', money('-10'))), true);
    assert.deepEqual([wayOf(steps('40', none)), wayOf(steps('50', money('10')))], ['falls', 'bridge']);
});

test('one thing asks for a hand: what the server says of it, else a number of which fewer is better, and never both', () => {
    const late = tile('late', count(4), { is_more_better: false });
    const [spoken, counted, quiet] = [[figures(tile('all', count(9)), late), speaks('look', 'act')], [figures(tile('all', count(9)), late)], [figures(tile('all', count(9)), { ...late, value: count(0) })]].map((blocks) => composed(blocks, 'a.view').opening);

    assert.deepEqual([spoken.needs?.key, spoken.signal], ['look', null]);
    assert.deepEqual([counted.needs, counted.signal?.key], [null, 'late']);
    assert.deepEqual([quiet.needs, quiet.signal], [null, null]);
});

test('amounts of several currencies are kept apart, and those of one are not', () => {
    const two = [tile('a', money('1', 'KWD')), tile('b', money('2', 'AED'))];

    assert.deepEqual(byCurrency(two).map(({ currency }) => currency), ['KWD', 'AED']);
    assert.equal(byCurrency([tile('a', money('1')), tile('b', money('2'))]), null);
    assert.equal(composed([figures(...two)], 'a.view').opening.lead, undefined);
});

test('a register says how its rows stand only where all of them are here', () => {
    const rows = [row('x', 'act', count(3)), row('y', 'good', count(2)), row('z', 'good', count(1))];

    assert.deepEqual(standsOf(table('all', rows)).map(({ tone, rows: of }) => [tone, of.length]), [['act', 1], ['good', 2]]);
    assert.equal(standsOf(table('all', rows, { pages: 4, all: 90 })), null);
    const { opening, rest } = composed([table('all', rows)], 'a.view');
    assert.equal(opening.register.key, 'all');
    assert.deepEqual(rest.map(({ key }) => key), ['all'], 'its rows are read under it');
});

test('where nothing is known no figure leads, and what would make it known is named', () => {
    const ways = { key: 'ways', kind: 'leads', title: said('ways'), says: null, leads: [{ key: 'w', title: said('connect'), says: null, link: '/x' }] };
    const { opening } = composed([figures(tile('a', none), tile('b', none)), ways], 'a.view');

    assert.deepEqual([opening.isUnknown, opening.ways.key], [true, 'ways']);
});

test('what is said of single views names views, and a colour is never taken twice', () => {
    assert.ok([...Object.keys(OPENINGS), ...READ_ONE_BY_ONE.map((one) => one.split('/')[0])].every((key) => /^(tower|integrations|data|marketing|commerce|treasury|supply|technology|excellence)\.[a-z_0-9]+$/.test(key)));
    const taken = [];
    for (const key of ['sales', 'net_sales', 'profit', 'late', 'orders']) { const hue = hueOfFigure(key, taken); assert.ok(!taken.includes(hue), `${key}: ${hue}`); taken.push(hue); }
});

test('what comes on a day is laid along the days, the first of them first, and its rows stay under it', () => {
    const season = (key, from) => ({ key, cells: { name: said(key), from }, link: null });
    const coming = { kind: 'table', key: 'coming', title: said('What is coming'), columns: [{ key: 'name', type: 'words', is_main: true, title: said('Season') }, { key: 'from', type: 'day', is_main: true, title: said('From') }], rows: [season('Late', '2027-03-09'), season('Soon', '2027-02-08')], pages: 1, all: 2 };
    const { opening, rest } = composed([coming], 'marketing.seasons');
    assert.deepEqual(opening.days.map(({ key }) => key), ['Soon', 'Late']);
    assert.deepEqual(rest, [coming]);
});

test('rows that share a name are told apart on a picture by the words beside it', () => {
    const row = (key, name, between, value) => ({ key, cells: { name: said(name), between: said(between), share: { state: 'ok', value } }, link: null });
    const block = (rows) => ({ kind: 'table', key: 'holdups', columns: [{ key: 'name', type: 'words', is_main: true, title: said('Process') }, { key: 'between', type: 'words', is_main: true, title: said('Between') }, { key: 'share', type: 'figure', is_main: true, title: said('Share') }], rows });
    const names = (rows) => barsOfTable(block(rows)).bars.map(({ title }) => title.text);
    assert.deepEqual(names([row('a', 'Order', 'Paid to sent', 3), row('b', 'Order', 'Sent to there', 5)]), ['Order, Paid to sent', 'Order, Sent to there']);
    assert.deepEqual(names([row('a', 'Order', 'Paid to sent', 3), row('b', 'Return', 'Sent to there', 5)]), ['Order', 'Return']);
});
