/* How a view is set out: what leads it, what is drawn from it, what waits for somebody, and that nothing of the answer is left out. */
import assert from 'node:assert/strict';
import test from 'node:test';
import { OPENINGS, READ_ONE_BY_ONE, hueOfFigure } from './matters.js';

globalThis.window = {};
const { askedOf, bandsOf, barsOfTable, byCurrency, byWhatTellsThemApart, comesOut, composed, pointsOf, standsOf, stepsOfTable, wayOf, wovenOf } = await import('./composition.js');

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

/** A table of any columns: `{ key: type }`, the first its name. */
const sheet = (key, columns, rows, more = {}) => ({ key, kind: 'table', title: said(key), says: null, page: 1, pages: 1, all: rows.length, sums: {}, columns: Object.entries(columns).map(([name, type], at) => ({ key: name, type, title: said(name), is_main: at === 0, sort: null })), rows: rows.map(([name, ...cells], at) => ({ key: `r${at}`, link: null, tone: null, cells: Object.fromEntries(Object.keys(columns).map((one, i) => [one, i === 0 ? said(name) : cells[i - 1]])) })), ...more });
const state = (text, tone) => ({ said: said(text), tone });

test('what waits for somebody is named by its rows, and only by those that wait', () => {
    const held = sheet('to_do', { name: 'words', state: 'state' }, [['a', state('late', 'act')], ['b', state('fine', 'good')], ['c', state('late', 'act')]]);

    assert.deepEqual(askedOf([held], { of: 'to_do', tone: 'act' }).rows.map(({ key }) => key), ['r0', 'r2']);
    assert.equal(askedOf([held], { of: 'to_do' }).rows.length, 3, 'without a word every row waits');
    assert.equal(askedOf([held], { of: 'to_do', tone: 'watch' }), null);
    assert.equal(askedOf([held], { of: 'gone' }), null);
});

test('rows are woven to how they stand only where they stand differently and all of them are here', () => {
    const rows = [['a', said('shops'), state('ok', 'good')], ['b', said('banks'), state('late', 'act')], ['c', said('shops'), state('ok', 'good')]];
    const held = sheet('all', { name: 'words', area: 'words', state: 'state' }, rows);
    const woven = wovenOf(held, { by: 'area', state: 'state' });

    assert.deepEqual([woven.groups.map(({ rows: own }) => own.length), woven.states.length], [[2, 1], 2]);
    assert.equal(wovenOf(sheet('all', { name: 'words', area: 'words', state: 'state' }, rows.map(([name, area]) => [name, area, state('ok', 'good')])), { by: 'area', state: 'state' }), null);
    assert.equal(wovenOf({ ...held, pages: 2, all: 60 }, { by: 'area', state: 'state' }), null);
});

test('bands stand only where their parts are parts: a share for a share with what is left, or never more than the whole', () => {
    const share = (value) => ({ state: 'ok', value });
    const costs = (...left) => sheet('taken', { name: 'words', goods: 'figure', fees: 'figure', left: 'figure' }, left.map((one, at) => [`s${at}`, share(60), none, share(one)]));

    assert.equal(bandsOf(costs(40, 40), { parts: ['goods', 'fees'], whole: 'left', share: 'left' }).isOfHundred, true);
    assert.equal(bandsOf(costs(40, 20), { parts: ['goods', 'fees'], whole: 'left', share: 'left' }), null, 'one row that does not come to a hundred, and none is drawn');
    const risks = (whole) => sheet('areas', { name: 'words', grave: 'figure', high: 'figure', all: 'figure' }, [['law', count(2), count(5), count(whole)]]);
    assert.equal(bandsOf(risks(9), { parts: ['grave', 'high'], whole: 'all' }).rows.length, 1);
    assert.equal(bandsOf(risks(6), { parts: ['grave', 'high'], whole: 'all' }), null);
});

test('the rows of a table are the way to a figure only where they come to it exactly', () => {
    const kinds = sheet('kinds', { name: 'words', sum: 'figure' }, [['paid', money('100')], ['fee', money('-10')], ['returned', money('-30')]]);

    assert.equal(stepsOfTable(kinds, { by: 'sum', to: tile('settled', money('60')) }).steps.length, 2);
    assert.equal(stepsOfTable(kinds, { by: 'sum', to: tile('settled', money('61')) }), null);
    assert.equal(stepsOfTable(kinds, { by: 'sum', to: tile('settled', money('60', 'USD')) }), null, 'two currencies are never one way');
});

test('two figures of one row are a place on a sheet: from three rows on, and in one currency', () => {
    const spent = (...rows) => sheet('campaigns', { name: 'words', spend: 'figure', gives: 'figure' }, rows);
    const three = [['a', money('5'), count(2)], ['b', money('9'), count(4)], ['c', money('3'), count(1)]];

    assert.equal(pointsOf(spent(...three), { across: 'spend', up: 'gives' }).points.length, 3);
    assert.equal(pointsOf(spent(...three.slice(1)), { across: 'spend', up: 'gives' }), null);
    assert.equal(pointsOf(spent(...three.slice(1), ['d', money('3', 'USD'), count(1)]), { across: 'spend', up: 'gives' }), null);
});

test('a figure that is drawn on the lead has no block of its own beside it', () => {
    const { opening } = composed([figures(tile('sales', money('90')), tile('cost', money('50')), tile('left', money('40')), tile('orders', count(9)))], 'a.view');
    const drawn = (opening.drawing?.tiles ?? []).filter(({ key }) => key !== opening.lead.key).map(({ key }) => key);

    assert.deepEqual(drawn.filter((key) => [...opening.beside, ...opening.strip, opening.signal].some((one) => one?.key === key)), []);
});

test('nought asks for nobody, even where a view names what would', () => {
    const { opening } = composed([figures(tile('fresh', count(0)), tile('stale', count(1)), tile('never', count(0)))], 'integrations.sources_today');

    assert.equal(opening.signal, null);
    assert.deepEqual([opening.lead, ...opening.beside, ...opening.strip].map(({ key }) => key).sort(), ['fresh', 'never', 'stale']);
});

test('a report opens with the gravest by its name, and lays the rest along their days', () => {
    const now = table('now', [{ ...row('gravest', 'bad', null), since: '2026-12-29' }, { ...row('older', 'bad', null), since: '2026-01-04' }].map(({ since, ...one }) => ({ ...one, cells: { ...one.cells, since } })));
    const { opening, rest } = composed([now], 'tower.report');

    assert.equal(opening.first.key, 'gravest');
    assert.deepEqual(opening.says, ['why']);
    assert.deepEqual(opening.days.map(({ key }) => key), ['older', 'gravest']);
    assert.deepEqual(rest.map(({ key }) => key), ['now'], 'every row still stands below');
});

test('rows that are nobody by their first name are read by the next words, and who it is is not known once for all', () => {
    const terms = table('terms', [row('-', 'credit', money('1')), row('-', 'rebate', money('2'))]);
    const kinds = { ...terms, columns: [terms.columns[0], { key: 'kind', type: 'words', title: said('What'), is_main: true, sort: null }, terms.columns[2]], rows: terms.rows.map((one, at) => ({ ...one, cells: { ...one.cells, name: said('-'), kind: said(at === 0 ? 'credit' : 'rebate') } })) };
    const read = byWhatTellsThemApart(kinds);

    assert.deepEqual(read.columns.map(({ key }) => key), ['kind', 'name', 'amount']);
    assert.deepEqual(read.rows.map(({ cells }) => cells.name), [null, null]);
    const partly = { ...kinds, rows: [kinds.rows[0], { ...kinds.rows[1], cells: { ...kinds.rows[1].cells, name: 'Somebody' } }] };
    assert.equal(byWhatTellsThemApart(partly), partly, 'one that is named keeps the column in its place');
});

test('what failed in days that are over is a loss and no call for somebody', () => {
    const { opening } = composed([figures(tile('calls', count(9000)), tile('failed', count(40), { is_more_better: false }), tile('failed_share', { state: 'ok', value: '0.4', unit: 'percent' }, { is_more_better: false }))], 'technology.interfaces');

    assert.equal(opening.signal, null);
    assert.deepEqual(opening.beside.map(({ key, hue }) => [key, hue]), [['failed_share', 'coral']]);
    assert.deepEqual(opening.strip.map(({ key }) => key), ['failed']);
});

test('a line of the days to come begins at what there is today, and only where that is known', () => {
    const line = { key: 'closing', title: said('On documents'), values: ['-4', '-5', '-6'].map((value) => money(value)) };
    const parts = (opening) => [
        { kind: 'figures', key: 'at_a_glance', title: said('At a glance'), says: null, tiles: [{ key: 'opening', title: said('Cash in the books'), value: opening, course: [], link: null }, { key: 'restricted', title: said('Restricted'), value: money('1'), course: [], link: null }] },
        { kind: 'course', key: 'course', title: said('The next weeks'), says: null, every: 'week', steps: ['2027-01-02', '2027-01-09', '2027-01-16'], lines: [line] },
    ];
    assert.equal(composed(parts(money('6')), 'treasury.ahead').opening.drawing.begins.key, 'opening');
    assert.equal(composed(parts({ state: 'unavailable', value: null }), 'treasury.ahead').opening.drawing.begins, undefined);
    assert.equal(composed(parts(money('6')), 'treasury.movements').opening.drawing.begins, undefined);
});

test('a figure that lies within another is drawn in its block, and never where it is more or of another unit', () => {
    const tile = (key, value) => ({ key, title: said(key), value, course: [], link: null });
    const parts = (byNow) => [{ kind: 'figures', key: 'pace', title: said('Pace'), says: null, tiles: [tile('spent', money('9')), tile('planned', money('20')), tile('by_now', byNow), tile('left', money('11')), tile('would_end', money('18'))] },
        { kind: 'course', key: 'days', title: said('Day by day'), says: null, every: 'day', steps: ['2026-12-01', '2026-12-02', '2026-12-03'], lines: [{ key: 'spent', title: said('Spent'), values: ['3', '6', '9'].map((value) => money(value)) }] }];
    const { beside, strip } = composed(parts(money('15')), 'marketing.budget').opening;
    const planned = beside.find(({ key }) => key === 'planned');
    assert.equal(planned.part.share, 75);
    assert.equal(planned.part.tile.key, 'by_now');
    assert.ok(![...beside, ...strip].some(({ key }) => key === 'by_now'));
    for (const other of [money('21'), money('15', 'USD')]) assert.ok(!composed(parts(other), 'marketing.budget').opening.beside?.some(({ part }) => part));
});

test('a few things noticed while nothing is begun are said large over the way they would go; many of them stay rows', () => {
    const stages = { ...figures(tile('discovered', count(0)), tile('approved', count(0))), key: 'stages' };
    const ideas = (many) => table('ideas', Array.from({ length: many }, (_, n) => row(`idea-${n}`, null, null)));
    const few = composed([stages, ideas(2)], 'excellence.improvements');

    assert.deepEqual(few.opening.ideas.rows.map(({ key }) => key), ['idea-0', 'idea-1']);
    assert.equal(few.opening.figures, stages);
    assert.deepEqual(few.rest, []);

    const many = composed([stages, ideas(9)], 'excellence.improvements');
    assert.equal(many.opening, null);
    assert.deepEqual(many.rest.map(({ key, kind }) => [key, kind]), [['ideas', 'table'], ['stages', 'noughts']]);
});
