/* What a figure is drawn from where the server told it elsewhere in the same answer, and that nothing is drawn where it does not hold. */
import assert from 'node:assert/strict';
import test from 'node:test';

globalThis.window = {};
const { askedOf, bandsOf, composed } = await import('./composition.js');
const { alongOf, amongOf, countOf, cutOf, sumOf, turnOf } = await import('./drawings.js');
const { OPENINGS } = await import('./matters.js');
const { shortName, withoutCompany } = await import('./named.js');

const said = (key) => ({ key, text: key, text_ar: key });
const money = (value, currency = 'KWD') => ({ state: 'ok', value, currency, decimals: 3 });
const count = (value) => ({ state: 'ok', value });
const none = { state: 'unavailable', value: null, reason: 'no_source_tells_it' };
const tile = (key, value) => ({ key, title: said(key), value, before: null, change: null, is_more_better: null, course: [], says: null, link: null });
const table = (key, columns, rows, more = {}) => ({ key, kind: 'table', title: said(key), says: null, page: 1, pages: 1, all: rows.length, sums: {}, columns: columns.map(([name, type]) => ({ key: name, type, title: said(name), is_main: false, sort: null })), rows, ...more });
const row = (key, cells, tone = null) => ({ key, link: null, tone, cells: { name: key, ...cells } });
const ages = (...values) => table('ages', [['name', 'words'], ...values.map((_, at) => [`a${at}`, 'figure'])], [row('KWD', Object.fromEntries(values.map((value, at) => [`a${at}`, value])))]);

test('the figures of one row are parts of the figure they come to, and of no other', () => {
    const lead = tile('coming', money('100'));
    const cut = (block, more = {}) => cutOf({ of: 'ages', ...more }, { lead, tiles: [lead], blocks: [block] });

    assert.deepEqual(cut(ages(money('60'), money('40'), money('0'))).parts.map(({ key }) => key), ['a0', 'a1', 'a2']);
    assert.equal(cut(ages(money('60'), money('30'))), null, 'they do not come to it');
    assert.equal(cut(ages(money('60'), none, money('40'))), null, 'one is not known');
    assert.equal(cut(ages(money('60', 'USD'), money('40'))), null, 'two currencies');
    assert.equal(cut(ages(money('100'), money('0'))), null, 'one part is not divided');
    const many = table('by_kind', [['name', 'words'], ['n', 'figure']], [row('a', { n: count(3) }), row('b', { n: count(4) })]);
    assert.equal(cutOf({ of: 'by_kind', by: 'n' }, { lead: tile('all', count(7)), tiles: [], blocks: [many] }).isWhole, false, 'its table says more and stays');
    assert.equal(cutOf({ of: 'by_kind', by: 'n' }, { lead: tile('all', count(7)), tiles: [], blocks: [{ ...many, pages: 2, all: 40 }] }), null, 'not all of them are here');
});

test('amounts taken together, some of them taken off, are steps only to the figure they make', () => {
    const tiles = [tile('net', money('70')), tile('in', money('100')), tile('out', money('30'))];
    const sum = (to, over = tiles) => sumOf({ plus: ['in'], less: ['out'] }, { lead: to, tiles: over, blocks: [] });

    assert.deepEqual(sum(tiles[0]).block.steps.map(({ value }) => value.value), ['-30']);
    assert.deepEqual(sum(tiles[0]).told, ['in', 'out'], 'what is drawn has no block beside it');
    assert.equal(sum(tile('net', money('80'))), null);
    assert.equal(sum(tiles[0], [tiles[0], tiles[1], tile('out', none)]), null);
    const costs = table('costs', [['name', 'words'], ['in_it', 'words'], ['amount', 'figure']], [row('a', { in_it: said('x.yes'), amount: money('5') }), row('b', { in_it: said('x.yes'), amount: money('2') }), row('c', { in_it: said('x.no'), amount: money('9') })]);
    assert.deepEqual(sumOf({ of: 'costs', by: 'amount', counted: 'in_it' }, { lead: tile('all', money('7')), tiles: [], blocks: [costs] }).block.steps.map(({ key }) => key), ['b'], 'what the server says is not counted is not in it');
});

test('days are laid along, without those that have come, and a row without a day is not given one', () => {
    const block = table('ways', [['name', 'words'], ['due', 'date'], ['came', 'date']], [row('a', { due: '2027-01-02', came: null }), row('b', { due: '2026-12-01', came: '2026-12-03' }), row('c', { due: null, came: null })]);

    assert.deepEqual(alongOf({ of: 'ways', day: 'due', unless: 'came' }, { blocks: [block] }).days.map(({ key }) => key), ['a']);
    assert.equal(alongOf({ of: 'ways', day: 'due', stands: 'stages.sailing' }, { blocks: [block] }), null, 'none of them stands as the figure says');
    assert.equal(alongOf({ of: 'ways', day: 'left' }, { blocks: [block] }), null);
});

test('so many among so many are drawn where the one is a part of the other', () => {
    const among = (some, all) => amongOf({ within: 'open' }, { lead: tile('late', some), tiles: [tile('open', all)] });

    assert.deepEqual([among(count(70), count(76)).count, among(count(70), count(76)).of], [70, 76]);
    assert.deepEqual([among(count(70), count(7)), among(count(0), count(7)), among(count(1), none)], [null, null, null]);
    assert.equal(countOf({ tile: 'n' }, { tiles: [tile('n', count(0))] }), null, 'nought has no dots');
});

test('days that turn into days come to what the server says they come to', () => {
    const tiles = (all) => [tile('cycle', count(all)), tile('stock', count('100')), tile('owed', count('40')), tile('waited', count('60'))];
    const turn = (all) => turnOf({ lead: 'cycle', plus: ['stock', 'owed'], less: ['waited'] }, tiles(all));

    assert.deepEqual(turn('80').plus.map(({ key }) => key), ['stock', 'owed']);
    assert.equal(turn('90'), null);
});

test('rows of several currencies are divided each for itself, and never where a part is below nought', () => {
    const block = (value) => table('kinds', [['name', 'words'], ['late', 'figure'], ['later', 'figure']], [row('a', { late: money('5'), later: money('1') }), row('b', { late: money(value, 'USD'), later: money('2', 'USD') })]);

    assert.equal(bandsOf(block('9'), { parts: ['late', 'later'], isOwn: true }).isOwn, true);
    assert.equal(bandsOf(block('-9'), { parts: ['late', 'later'], isOwn: true }), null);
    assert.equal(bandsOf(block('9'), { parts: ['late', 'later'] }), null, 'without a whole of their own they are no bands');
});

test('a table that is told whole by its bands leaves them its sentence, and one that says more stays', () => {
    const areas = (...more) => table('by_area', [['name', 'words'], ['critical', 'figure'], ['high', 'figure'], ['medium', 'figure'], ['all', 'figure'], ...more], [row('law', { critical: count(1), high: count(2), medium: count(0), all: count(3), since: '2026-12-01' }), row('money', { critical: count(0), high: count(1), medium: count(1), all: count(2), since: '2026-12-02' })], { says: said('One can stand in several.') });
    const whole = composed([areas()], 'tower.risks');

    assert.equal(whole.opening.drawing.isWhole, true, 'and with it what the table says of itself');
    assert.deepEqual(whole.rest, []);
    const more = composed([areas(['since', 'day'])], 'tower.risks');
    assert.equal(more.opening.drawing.isWhole, false);
    assert.equal(more.rest.length, 1);
});

test('the lime names what waits by the words that tell its rows apart, and by how a row stands', () => {
    const plans = table('plans', [['name', 'words'], ['why', 'words'], ['stands', 'state']], [
        { ...row('a', { why: 'x', stands: { said: said('s.over'), tone: 'act' } }), cells: { name: 'same', why: 'x', stands: { said: said('s.over'), tone: 'act' } } },
        { ...row('b', {}, 'act'), cells: { name: 'same', why: 'y', stands: null } }, { ...row('c', {}), cells: { name: 'same', why: 'z', stands: null } },
    ]);
    const asked = askedOf([plans], { of: 'plans', tone: 'act' });

    assert.deepEqual(asked.rows.map(({ key }) => key), ['a', 'b']);
    assert.equal(asked.name, 'why');
    assert.equal(asked.isWhole, false, 'the third is read in its table');
    const wide = { ...plans, columns: Array.from({ length: 9 }, (_, at) => ({ ...plans.columns[0], key: `c${at}` })) };
    assert.equal(askedOf([wide], { of: 'plans' }).isWhole, false, 'a row of nine columns is no line of words');
});

test('where most figures are not known yet, the step that makes them known is what waits', () => {
    const begin = { key: 'begin', kind: 'leads', title: said('begin'), says: null, leads: [{ key: 'one', title: said('Connect'), says: null, link: '/x' }] };
    const of = (...tiles) => composed([{ key: 'glance', kind: 'figures', title: said('glance'), says: null, tiles }, begin], 'a.view');

    const few = of(tile('a', money('5')), tile('b', none), tile('c', none));
    assert.equal(few.opening.needs, begin);
    assert.equal(few.rest.includes(begin), false);
    assert.equal(of(tile('a', money('5')), tile('b', count(2)), tile('c', none)).opening.needs, null);
});

test('a page of one company does not repeat its name, and names of others are left as they are', () => {
    assert.equal(withoutCompany('Advertising, Example Trading, version 1', { name: 'Example Trading' }), 'Advertising, version 1');
    assert.equal(withoutCompany('Example Trading', { name: 'Example Trading' }), 'Example Trading');
    assert.equal(withoutCompany('شركة المثال، الإعلانات: 27 يوماً', { name_ar: 'شركة المثال' }), 'الإعلانات: 27 يوماً', 'nor does a sentence begin with it');
    assert.equal(withoutCompany('Advertising, Other, version 1', { name: 'Example Trading' }), 'Advertising, Other, version 1');
});

test('a long name is cut between two words, and a short one never', () => {
    assert.equal(shortName('Main Warehouse'), 'Main Warehouse');
    assert.equal(shortName('Example Express, which carries nine parcels in ten'), 'Example Express, which carries…');
});

test('every drawing a view asks for is one that is known', () => {
    for (const [view, { drawn }] of Object.entries(OPENINGS)) if (drawn?.kind) assert.match(drawn.kind, /^(weave|rose|stands|bands|cut|sum|along|count|among|of|parts|targets|steps|way|worth)$/, view);
});
