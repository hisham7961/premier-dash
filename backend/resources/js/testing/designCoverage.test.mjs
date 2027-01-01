/*
 * The tools that prove the redesign: what counts as gone, and what a line needs to be closed.
 *
 * A comparison that finds nothing is only worth something where it finds what is missing, so each kind of
 * thing is taken out here once. The same is tried on pages of the application itself by
 * `tools/screens/prove.mjs --self-test`.
 */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, utimesSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { keepFound, needs, repeated, takeIn, together } from '../../../../docs/design/coverage.mjs';
import { closes, keysIn, phone, phoneNames } from '../../../../docs/design/surfaces.mjs';
import { comparedAll, explainedHere, sentencesOf, tonguesIn, written } from '../../../../tools/screens/compare.mjs';
import { looks, parts, telephones } from '../../../../tools/screens/proof/parts.mjs';
import { compared, explained, flat, lost } from '../../../../tools/screens/tour/compared.mjs';
import { fileName, filesOf, keep, keptBefore } from '../../../../tools/screens/tour/kept.mjs';
import { itinerary } from '../../../../tools/screens/tour/pages.mjs';
import { recordOf, saysOf } from '../../../../tools/screens/tour/phone-says.mjs';
import { paired, read, sizeIn } from '../../../../tools/screens/tour/sheets.mjs';

const at = (kind, more) => ({ kind, part: 'page', in: 'Cash', ...more });
const page = (more = {}) => ({
    name: 'cash-flow', address: '/cash-flow', reader: 'owner', language: 'en', width: 'desktop',
    asks: [{ method: 'GET', to: '/analytics/cash-flow?horizon=30' }],
    rounds: ['closing balance 4,100.500 kwd', 'opening balance 6,000 kwd'],
    things: [
        at('figure', { v: '4100.5', n: 'Closing balance', unit: 'KWD', round: 0 }),
        at('figure', { v: '6000', n: 'Opening balance', unit: 'KWD', round: 1 }),
        at('word', { n: 'What the books already hold, spread over the days ahead.' }),
        at('note', { n: 'Money that is not dated is left out' }),
        at('link', { n: 'Open the ledger', to: '/legal/tax-ledger?entity=1' }),
        at('act', { n: 'Plan an amount', role: 'button' }),
        at('field', { n: 'Range', type: 'choice', choices: ['30 days', '60 days', 'A year'] }),
        at('table', { n: 'By period', columns: ['Period', 'In', 'Out'], rows: 12 }),
        at('drawing', { n: 'The balance day by day' }),
    ],
    presses: [{ path: ['Plan an amount'], over: 'Plan an amount', asks: [{ method: 'POST', to: '/plans', sent: '{"amount":"7"}' }], things: [at('field', { n: 'Amount', type: 'number', asked: true })] }],
    opening: { opened: true },
    ...more,
});
const without = (kind, from = page()) => ({ ...from, things: from.things.filter((one) => one.kind !== kind) });
const kindsOf = (found) => [...found.gone, ...found.changed, ...found.less].map(({ kind }) => kind);

test('a page beside itself has nothing missing', () => {
    const found = compared(page(), page());
    assert.equal(lost(found), 0);
    assert.deepEqual([found.added, found.hidden, found.asks], [[], [], []]);
});

test('each kind of thing that is taken out is found, and nothing else', () => {
    for (const kind of ['figure', 'word', 'note', 'link', 'act', 'field', 'drawing']) assert.ok(kindsOf(compared(page(), without(kind))).includes(kind), kind);
    const columns = compared(page(), { ...page(), things: page().things.map((one) => (one.kind === 'table' ? { ...one, columns: ['Period', 'In'] } : one)) });
    assert.deepEqual(columns.gone.map(({ what }) => what), ['the column "Out" of the table "By period"']);
    const rows = compared(page(), { ...page(), things: page().things.map((one) => (one.kind === 'table' ? { ...one, rows: 5 } : one)) });
    assert.match(rows.changed[0].what, /12 rows and has 5/);
    const choice = compared(page(), { ...page(), things: page().things.map((one) => (one.kind === 'field' ? { ...one, choices: ['30 days', '60 days'] } : one)) });
    assert.match(choice.changed[0].what, /does not offer "A year"/);
});

test('one figure of two that are the same is missed', () => {
    const twice = page({ things: [at('figure', { v: '0', n: 'Late' }), at('figure', { v: '0', n: 'Late today' })], rounds: [] });
    assert.equal(lost(compared(twice, twice)), 0);
    assert.equal(lost(compared(twice, { ...twice, things: twice.things.slice(1) })), 1);
});

test('a figure that is another, stands under another name or lost its currency has changed', () => {
    const figure = (more) => compared(page(), { ...page(), things: page().things.map((one) => (one.v === '4100.5' ? { ...one, ...more } : one)) });
    assert.match(figure({ v: '4100.6' }).changed[0].what, /4100\.5 .* is 4100\.6 now/);
    assert.match(figure({ n: 'Something else', in: 'Elsewhere', round: undefined }).changed[0].what, /under another name/);
    assert.match(figure({ unit: undefined, round: undefined }).changed[0].what, /without its currency/);
});

test('another layout of the same things is whole: another order, other headings, behind a press', () => {
    const { things, presses } = page();
    const moved = page({ things: things.slice(0, 5).reverse().map((one) => ({ ...one, in: 'Today' })), presses: [{ path: ['More'], asks: [], things: things.slice(5) }, ...presses] });
    const found = compared(page(), moved);
    assert.equal(lost(found), 0);
    assert.ok(found.hidden.length > 0, 'what lies behind a press now is said');
});

test('a name that was changed on purpose is no loss, and one that was not is', () => {
    const after = { ...page(), things: page().things.map((one) => (one.kind === 'act' ? { ...one, n: 'Add a plan' } : one)), presses: [{ ...page().presses[0], over: 'Add a plan' }] };
    assert.deepEqual(kindsOf(compared(page(), after)), ['act']);
    assert.equal(lost(compared(page(), after, { renamed: [{ before: 'Plan an amount', after: 'Add a plan' }] })), 0);
    const { open, told } = explained(compared(page(), after), 'cash-flow', [{ page: 'cash-flow', what: 'Plan an amount', why: 'it is part of the bar of acts now' }]);
    assert.deepEqual([lost(open), told.length], [0, 1]);
    assert.equal(lost(explained(compared(page(), after), 'budgets', [{ page: 'cash-flow', what: 'Plan an amount', why: 'it is part of the bar of acts now' }]).open), 1);
});

test('a sentence that was given another name on one page is still said where it stands as it was', () => {
    const says = (...lines) => ({ ...page(), things: lines.map((n) => ({ kind: 'word', part: 'page', in: '', n })), presses: [] });
    const renamed = [{ before: 'Only one of these can be charged', after: 'Fines that exclude each other' }];
    assert.equal(lost(compared(says('Only one of these can be charged'), says('Only one of these can be charged'), { renamed })), 0);
    assert.equal(lost(compared(says('Only one of these can be charged'), says('Fines that exclude each other'), { renamed })), 0);
    assert.deepEqual(kindsOf(compared(says('Only one of these can be charged'), says('Nothing is known'), { renamed })), ['word']);
});

test('a reason that names the press holds for what that press brought, and for nothing else', () => {
    const found = { gone: [{ kind: 'word', what: 'Decisions', by: ['Search the center'] }, { kind: 'word', what: 'Decisions' }, { kind: 'word', what: 'Decisions', by: ['Filters'] }] };
    const { open, told } = explained(found, 'legal', [{ page: 'legal', what: '^Decisions$', after: '^Search the center$', why: 'the records are found by the same search under the names of their registers' }]);
    assert.deepEqual([open.gone.length, told.length], [2, 1]);
});

test('a reason that names a part of the page holds for what stood under that heading, and for nothing else', () => {
    const found = { gone: [{ kind: 'act', what: '"Revenue" (button)', in: 'Figures 0/12' }, { kind: 'act', what: '"Run" (button)', in: 'The question' }, { kind: 'act', what: '"Save" (button)' }], changed: [{ kind: 'act', what: '"Orders" is "Orders placed" now', in: 'Figures 0/12' }] };
    const { open, told } = explainedHere(found, 'explorer', [{ page: '^explorer$', under: '^Figures \\d+/12$', what: '^"[^"]+"', why: 'every figure stands in its group, one group open at a time' }]);
    assert.deepEqual([open.gone.map(({ what }) => what), open.changed], [['"Run" (button)', '"Save" (button)'], []]);
    assert.deepEqual(told.map(({ found: kind, what }) => `${kind} ${what}`), ['gone "Revenue" (button)', 'changed "Orders" is "Orders placed" now']);
});

test('two sentences of one line may stand apart, a heading and what is under it, and each is still looked for', () => {
    const word = (n) => ({ kind: 'word', part: 'page', in: '', n });
    const was = page({ things: [word('No file covers this period. Whether one is required is for an approved rule to say.')], presses: [], asks: [] });
    const now = (...lines) => comparedAll([was], [page({ things: lines.map(word), presses: [], asks: [] })])[0];
    const apart = now('No file covers this period', 'Transfer pricing files', 'Whether one is required is for an approved rule to say.');
    assert.deepEqual([apart.whole, apart.told.map(({ found, what }) => [found, what.slice(0, 11)])], [true, [['gone', 'No file cov']]], 'and it is told, so that nobody takes it for the same line');
    assert.deepEqual(now('No file covers this period', 'Transfer pricing files').gone.length, 1, 'the second went');
    assert.deepEqual(now('Whether one is required is for an approved rule to say.').gone.length, 1, 'the first went');
    assert.deepEqual(sentencesOf('Not known. It was not read on 1 May.'), [], 'two words are in many a line, and are not looked for by themselves');
});

test('what a page asks for, and what it would send, is compared as well', () => {
    const asks = (more) => compared(page(), { ...page(), ...more }).asks.map(({ kind }) => kind);
    assert.deepEqual(asks({ asks: [] }), ['gone']);
    assert.deepEqual(asks({ asks: [...page().asks, ...page().asks] }), ['more']);
    assert.deepEqual(asks({ presses: [{ ...page().presses[0], asks: [{ method: 'POST', to: '/plans', sent: '{"amount":"7","company":1}' }] }] }), ['changed']);
    assert.equal(lost(compared(page(), { ...page(), asks: [], presses: [{ ...page().presses[0], asks: [...page().presses[0].asks, ...page().asks] }] })), 0, 'asked by a press instead of at once');
});

test('which companies a walk chose on its way is the walk\'s matter, and whether a page follows the switch is the page\'s', () => {
    const press = (name, asks) => ({ path: [name], asks, things: [] });
    const chosen = (...ids) => ({ method: 'PUT', to: '/companies/selection', sent: JSON.stringify({ companies: ids }) });
    const read = (to, ...ids) => ({ method: 'GET', to: `${to}?${ids.map((id) => `companies[]=${id}`).join('&')}&page=2` });
    const walk = (...presses) => page({ asks: [{ method: 'GET', to: '/orders?companies[]=1' }], presses });
    const between = (...both) => comparedAll([both[0]], [both[1]])[0].asks.map(({ kind, what }) => `${kind} ${what}`);
    const switched = walk(press('Apply', [chosen(1, 2), read('/orders', 1, 2)]), press('More', [read('/orders/more', 1, 2)]));
    assert.deepEqual(between(switched, walk(press('More', [read('/orders/more', 1)]), press('Apply', [chosen(2), read('/orders', 2)]))), [], 'switched before the press or after it, and to others');
    assert.deepEqual(between(switched, walk(press('Apply', [chosen(1, 2), read('/orders', 1, 2)]), press('More', [read('/orders/more', 1)]))), [], 'opened anew between two presses');
    assert.match(between(switched, walk(press('Apply', [chosen(1, 2), read('/orders', 1)]), press('More', [read('/orders/more', 1, 2)]))).join(), /^gone GET \/orders\?companies\[\]=1&page=2, by a press$/, 'one that does not follow the switch');
    assert.match(between(switched, walk(press('Apply', [chosen(1, 2), read('/orders', 1, 2)]), press('More', [read('/orders/more', 3)]))).join(), /^gone GET \/orders\/more/, 'one that asks for a company nobody chose');
    assert.match(between(switched, walk(press('More', [read('/orders', 1), read('/orders/more', 1)]))).join(), /^gone PUT \/companies\/selection/, 'the switch itself is still looked for');
});

test('which of many rows was pressed for all of them is the walk\'s matter, and whether a press still asks and sends is the page\'s', () => {
    const press = (name, asks) => ({ path: [name], asks, things: [] });
    const [read, send] = [(id, more = '') => ({ method: 'GET', to: `/orders/${id}?companies[]=1${more}` }), (id, sent = '{}') => ({ method: 'POST', to: `/orders/${id}/take?companies[]=1`, sent })];
    const between = (was, is) => comparedAll([page({ asks: [], presses: was })], [page({ asks: [], presses: is })])[0].asks.filter(({ kind }) => !['added', 'later'].includes(kind)).map(({ kind, what }) => `${kind} ${what}`);
    const was = [press('Open', [read(4)]), press('Take', [send(4)])];
    assert.deepEqual(between(was, [press('Open', [read(7)]), press('Take', [send(7)])]), [], 'the first row is another one now');
    assert.deepEqual(between(was, [press('Open', [read(7)])]), ['gone POST /orders/4/take?companies[]=1 with {}'], 'nothing takes any of them');
    assert.deepEqual(between(was, [press('Take', [send(7)])]), ['gone GET /orders/4?companies[]=1, by a press'], 'nothing opens any of them');
    assert.deepEqual(between(was, [press('Open', [read(7, '&page=2')]), press('Take', [send(4, '{"by":1}')])]), ['gone GET /orders/4?companies[]=1, by a press', 'changed POST /orders/4/take?companies[]=1 sends {"by":1} and sent {}'], 'something else is asked and sent');
});

test('what a page asks that a press leads to is that page\'s own, and what the press sends is not', () => {
    const leads = (...asks) => page({ asks: [], presses: [{ path: ['The next one'], form: 'page OrderScreen', told: 'elsewhere', things: [], asks }] });
    const [read, send] = [{ method: 'GET', to: '/orders/4' }, { method: 'POST', to: '/orders/4/seen', sent: '{}' }];
    const between = (was, is) => comparedAll([was], [is])[0].asks.filter(({ kind }) => !['added', 'later'].includes(kind)).map(({ kind, what }) => `${kind} ${what}`);
    assert.deepEqual(between(leads(read), page({ asks: [], presses: [] })), []);
    assert.deepEqual(between(leads(read, send), page({ asks: [], presses: [] })), ['gone POST /orders/4/seen with {}']);
    assert.deepEqual(between(page({ asks: [], presses: [{ path: ['The next one'], things: [], asks: [read] }] }), leads(read)), [], 'and a page may say now what a form said');
});

test('a form many pages share is looked for where it was gone through', () => {
    const shared = { path: ['Period'], over: 'Period', form: 'aa', asks: [], things: [at('act', { n: 'Last month', role: 'button' })] };
    const [one, other] = [page({ presses: [...page().presses, shared] }), page({ name: 'budgets', address: '/budgets' })];
    const after = [page({ presses: [...page().presses, { ...shared, things: [], told: 'elsewhere' }] }), { ...other, presses: [...other.presses, shared] }];
    assert.deepEqual(comparedAll([one, other], after).filter(({ whole }) => !whole), []);
    assert.deepEqual(comparedAll([one, other], [after[0], other]).filter(({ whole }) => !whole).map((each) => each.page), ['cash-flow'], 'and is missed where nobody went through it');
});

test('what a shared form opens in its turn is looked for where that was gone through, on a third page as well', () => {
    const [period, days] = [{ path: ['Period'], form: 'aa', asks: [], things: [at('act', { n: 'Custom', role: 'button' })] }, { form: 'bb', asks: [], things: [at('field', { n: 'First day', role: 'text' })] }];
    const called = (name, ...presses) => page({ name, address: `/${name}`, presses: [...page().presses, ...presses] });
    const elsewhere = (form) => ({ ...form, things: [], told: 'elsewhere' });
    const before = ['cash-flow', 'budgets', 'payments'].map((name) => called(name, period, { ...days, path: ['Period', 'Custom'] }));
    const after = [called('cash-flow', elsewhere(period)), called('budgets', period, elsewhere({ ...days, path: ['Period', 'Custom'] })), called('payments', elsewhere(period), { ...days, path: ['Choose the days'] })];
    assert.deepEqual(comparedAll(before, after).filter(({ whole }) => !whole).map((each) => each.page), []);
    assert.deepEqual(comparedAll(before.slice(0, 2), after.slice(0, 2)).filter(({ whole }) => !whole).map((each) => each.page), ['cash-flow', 'budgets'], 'and is missed on both where nobody went through it');
});

test('a page that is not there any more is said', () => {
    const [found] = comparedAll([page()], []);
    assert.equal(found.whole, false);
    assert.match(written([found]), /Gone/);
    assert.match(written([found, { ...found, page: 'budgets', whole: true }]), /^Asked for: budgets cash-flow$/m, 'a page that is whole is named as well');
});

test('words are compared bare, and Arabic as it is written with and without its marks', () => {
    assert.equal(flat('  الدفعاتُ: 12 (مؤكَّدة)…'), 'الدفعات مؤكدة');
    assert.equal(flat('Overdue · 14 days'), 'overdue days');
});

test('two ways through a page never share a file', () => {
    const view = { reader: 'owner', address: '/legal/risks?entity=1', language: 'ar', width: 'desktop' };
    const long = 'a very long name of a button that goes on and on '.repeat(3);
    const names = [fileName(view, 'light'), fileName(view, 'dark'), fileName(view, 'light', ['One']), fileName(view, 'light', [`${long}1`]), fileName(view, 'light', [`${long}2`]), fileName({ ...view, state: 'error' }, 'light')];
    assert.equal(new Set(names).size, names.length);
    assert.deepEqual(read(`${fileName({ ...view, state: 'error' }, 'dark')}.jpg`), { reader: 'owner', page: read(`${names[0]}.jpg`).page, way: null, state: 'error', language: 'ar', theme: 'dark', width: 'desktop' });
});

test('pictures are put in pairs, and what has another name is put beside what is left', () => {
    const [before, after] = [mkdtempSync(join(tmpdir(), 'pairs-')), mkdtempSync(join(tmpdir(), 'pairs-'))];
    try {
        const put = (folder, names) => names.forEach((name, order) => { writeFileSync(join(folder, `${name}.jpg`), ''); utimesSync(join(folder, `${name}.jpg`), order, order); });
        put(before, ['owner.sales.ar.light.desktop', 'owner.sales.old-name.ar.light.desktop', 'owner.sales.gone.ar.light.desktop']);
        put(after, ['owner.sales.ar.light.desktop', 'owner.sales.new-name.ar.light.desktop', 'owner.orders.ar.light.desktop']);
        const pairs = paired(before, after);
        assert.equal(pairs.length, 4);
        assert.ok(pairs.find(({ way, page: of }) => of === 'sales' && way === null).after);
        assert.equal(pairs.find(({ way }) => way === 'old-name').now, 'new-name');
        assert.equal(pairs.find(({ way }) => way === 'gone').after, null);
    } finally { for (const folder of [before, after]) rmSync(folder, { recursive: true }); }
    assert.deepEqual(sizeIn(Buffer.from('ffd8ffe000040000ffc0001108012c02580300000000000000', 'hex')), { height: 300, width: 600 });
});

/* ── The register ────────────────────────────────────────────────────────────────────────── */

const line = { id: 'web:sales', kind: 'page', name: 'sales', on: ['sales'], states: ['loading', 'error', 'empty'] };
const corners = ['ar', 'en'].flatMap((language) => ['light', 'dark'].flatMap((theme) => ['desktop', 'narrow'].map((width) => `${language} ${theme} ${width}`)));
const proven = { pictures: corners, states: ['error', 'loading'], whole: { of: 'h1', open: 0 }, works: { of: 'h1', open: 0 }, clothes: 0 };
const done = {
    rethought: { by: 'one', on: '2026-12-29', question: 'What sold, and to whom', leads: 'the month against its target', why: 'the ranking was joined with the chart, and the filters stand in one row' },
    seen: { by: 'one', on: '2026-12-29' }, judged: { by: 'another', on: '2026-12-30', words: 'every figure is there and the first screen answers its question' },
};
const open = (more = {}) => needs(line, { done, proven, hash: 'h1', ...more });

test('a line is done when all five are there, and open for each that is not', () => {
    assert.deepEqual(open(), []);
    assert.match(open({ done: {} }).join('\n'), /rethought[\s\S]*seen[\s\S]*judged/);
    assert.match(open({ proven: {} }).join('\n'), /no pictures of it[\s\S]*whole: not proven[\s\S]*works: not proven/);
    assert.match(open({ proven: { ...proven, pictures: corners.slice(1) } }).join(), /ar light desktop/);
    assert.match(open({ proven: { ...proven, states: ['loading'] } }).join(), /while error/);
    assert.match(open({ proven: { ...proven, whole: { of: 'h1', open: 3 } } }).join(), /3 found and not explained/);
    assert.match(open({ proven: { ...proven, clothes: 2 } }).join(), /old clothes/);
});

test('nobody closes their own line, and a page that changed is proven anew', () => {
    assert.match(open({ done: { ...done, judged: { ...done.judged, by: 'One' } } }).join(), /by the one who made it/);
    assert.match(open({ hash: 'h2' }).join(), /changed after it was proven/);
});

test('an exception holds with its reason, and not without', () => {
    const lacks = { ...proven, pictures: corners.slice(1) };
    assert.deepEqual(open({ proven: lacks, done: { ...done, exceptions: [{ what: 'ar light desktop', why: 'this page is opened on a phone alone, by its own link' }] } }), []);
    assert.match(open({ proven: lacks, done: { ...done, exceptions: [{ what: 'ar light desktop', why: 'no' }] } }).join('\n'), /without its reason/);
});

test('what is seen only in a page is spoken of in its line, and opened by a person where no press did', () => {
    const within = [{ id: 'dialog:sales.add', kind: 'dialog' }, { id: 'part:SalesRow', kind: 'part' }];
    assert.match(open({ within }).join(), /2 of its 2/);
    const said = { 'dialog:sales.add': 'two steps became one, the amount leads', 'part:SalesRow': 'the row is a line of the table now' };
    assert.deepEqual(open({ within, done: { ...done, with: said }, met: new Set(['dialog:sales.add']) }), []);
    assert.match(open({ within, done: { ...done, with: said } }).join(), /no press of the tour reached/);
    assert.deepEqual(open({ within, done: { ...done, with: { ...said, 'dialog:sales.add': { words: said['dialog:sales.add'], looked: 'opened by hand with an order that waits' } } } }), []);
});

test('a shared part is proven with the pages it is on, and what is on none by a person', () => {
    const part = { id: 'part:DataTable', kind: 'table', on: ['sales', 'orders'] };
    const by = { rethought: done.rethought, seen: done.seen, judged: done.judged };
    assert.deepEqual(needs(part, { done: by, pages: [proven, undefined] }), []);
    assert.match(needs(part, { done: by, pages: [undefined] }).join(), /none of the 2 pages/);
    const letter = { id: 'letter:email', kind: 'letter', on: [] };
    assert.match(needs(letter, { done: by }).join(), /whole: by whom/);
    assert.deepEqual(needs(letter, { done: { ...by, whole: { by: 'one', on: '2026-12-29', words: 'each of the kinds was read beside the old one' }, works: { by: 'one', on: '2026-12-29', words: 'sent to an invented address and read there' } } }), []);
});

test('what was there before and is not there now says where it went', () => {
    assert.equal(needs({ ...line, gone: true }).length, 1);
    assert.deepEqual(needs({ ...line, gone: true }, { done: { joined: { into: 'web:orders', why: 'both answered the same question about orders' } } }), []);
});

test('one sentence closes three lines at the most', () => {
    const same = (count) => Object.fromEntries(Array.from({ length: count }, (_, i) => [`web:${i}`, { rethought: { why: 'Took the new parts everywhere.' } }]));
    assert.deepEqual(repeated(same(3)), []);
    assert.equal(repeated(same(4))[0].ids.length, 4);
});

test('the words of a form are read out of its source', () => {
    const source = "const word = (key, values) => t(`legal.tax.${key}`, values);";
    assert.deepEqual(keysIn("t('app.save')", source), ['app.save']);
    assert.deepEqual(keysIn("word('add', { name: row.name })", source), ['legal.tax.add']);
    assert.deepEqual(keysIn("word(one ? 'change' : 'add')", source), ['legal.tax.change', 'legal.tax.add']);
    assert.equal(keysIn('named(row)', source), null);
    assert.equal(closes("{ a: '}', b: { c: 1 } } rest", 0), 22);
});

test('what a tour met of a page is kept once, whatever it was opened with', () => {
    const met = takeIn([page({ surfaces: { tabs: [], dialogs: [{ n: 'Plan an amount', by: ['Plan an amount'] }] }, parts: ['a.vue'] }), page({ address: '/cash-flow?horizon=60', left: 2, surfaces: { tabs: [], dialogs: [{ n: 'Plan an amount', by: ['x'] }] }, parts: ['b.vue'] })]);
    assert.deepEqual(met['cash-flow'], { opened: true, addresses: ['/cash-flow', '/cash-flow?horizon=60'], tabs: [], dialogs: [['Plan an amount', ['Plan an amount']]], parts: ['a.vue', 'b.vue'], states: [], left: 2 });
});

/** A page of the app as `mobile/test/live_says.dart` writes it: a heading, a card with a figure, a choice that can be made, a chart and the tabs at the foot. */
const handset = (more = []) => ({
    k: [
        { u: { head: true, l: 'Cash' }, b: [16, 20, 200, 44], k: [{ t: 'Cash', b: [16, 20, 80, 44] }] },
        { k: [{ t: 'Closing balance', b: [16, 60, 140, 76] }, { k: [{ t: '4,100', b: [16, 80, 60, 104] }, { t: '.500', b: [60, 86, 90, 104] }, { t: 'KWD', b: [96, 86, 120, 104] }] }] },
        { u: { r: 'button', l: 'Plan an amount' }, b: [16, 120, 200, 164], k: [{ t: 'Plan an amount', b: [30, 130, 180, 150] }] },
        { u: { r: 'field', l: 'Amount', v: '7' }, b: [16, 170, 200, 210], k: [{ t: 'Amount', b: [20, 172, 80, 184] }, { edit: { v: '7', type: 'number' } }] },
        { u: { l: 'The balance day by day: 6,000 on 3 January 2027' }, b: [16, 220, 374, 400], k: [{ as: 'drawing', b: [16, 220, 374, 400] }] },
        ...more,
        { k: [{ as: 'place', u: { r: 'button', l: 'Today' }, b: [0, 800, 190, 844], k: [{ t: 'Today', b: [60, 820, 100, 834] }] }, { as: 'place', u: { r: 'button', l: 'More' }, b: [190, 800, 390, 844], k: [{ t: 'More', b: [250, 820, 290, 834] }] }] },
    ],
});
const stopped = (sights) => ({ name: '/cash-flow', address: '/cash-flow', page: 'CashFlowScreen', reader: 'owner', language: 'en', sights, left: 0, seconds: 1 });

test('a page of the app is read into the same things as one in the browser', () => {
    const { things } = saysOf({ tree: handset() });
    const of = (kind, part = 'page') => things.filter((one) => one.kind === kind && one.part === part);
    const [closing] = of('figure');
    assert.deepEqual([closing.v, closing.n, closing.in], ['4100.5', 'Closing balance', 'Cash'], 'the hundredths in smaller letters belong to their figure');
    assert.deepEqual(of('act').map(({ n, role }) => [n, role]), [['Plan an amount', 'button']]);
    assert.deepEqual(of('act', 'frame').map(({ n }) => n), ['Today', 'More'], 'the tabs stand round every page');
    assert.deepEqual(of('field').map(({ n, type, v }) => [n, type, v]), [['Amount', 'number', '7']]);
    assert.ok(of('figure').some(({ v, note }) => v === '6000' && note), 'what a chart says to whoever hears it counts');
    assert.ok(of('figure').some(({ v }) => v === '2027-01-03'));
    assert.match(of('drawing')[0].n, /^The balance day by day/);
});

test('two releases of a page of the app are compared, and what a press opens belongs to it', () => {
    const sheet = { k: [{ t: 'Which day', b: [16, 20, 80, 40] }, { u: { r: 'button', l: 'Save' }, b: [16, 60, 80, 104], k: [{ t: 'Save', b: [20, 70, 60, 90] }] }] };
    const before = recordOf(stopped([{ path: [], asks: [{ method: 'GET', to: '/api/v1/analytics/cash-flow' }], layer: 'page', classes: ['CashFlowScreen'], tree: handset([{ t: 'Money without a day is left out', b: [16, 420, 300, 440] }]) }, { path: ['Plan an amount'], asks: [], form: 'PlanSheet 1', layer: 'sheet', classes: ['PlanSheet'], tree: sheet }]), 'phone');
    const same = JSON.parse(JSON.stringify(before));
    assert.equal(lost(compared(before, same)), 0);
    assert.deepEqual(before.asks, [{ method: 'GET', to: '/analytics/cash-flow' }]);

    // The sentence is gone, and the form was gone through on another page of the run.
    const after = recordOf(stopped([{ path: [], asks: [{ method: 'GET', to: '/api/v1/analytics/cash-flow' }], layer: 'page', classes: ['CashFlowScreen'], tree: handset() }, { path: ['Plan an amount'], asks: [], form: 'PlanSheet 1', told: 'elsewhere', classes: ['PlanSheet'] }]), 'phone');
    const other = { ...before, address: '/budgets', name: 'BudgetsScreen', things: [], asks: [] };
    const [page] = comparedAll([before], [after, other]);
    assert.deepEqual(page.gone.map(({ what }) => what), ['Money without a day is left out']);
});

test('a page of the app that was gone through in two languages loses a thing once, and what one language alone lost is missed', () => {
    const say = (n, more) => ({ kind: 'word', part: 'page', in: '', n, ...more });
    const said = (language, things, more) => ({ name: 'CashFlowScreen', address: '/CashFlowScreen', file: 'mobile/lib/ui/screens/cash_flow_screen.dart', reader: 'owner', language, width: 'phone', asks: [], presses: [], rounds: [], things, ...more });
    const words = [['Cash now', 'النقد الآن'], ['What is due', 'المستحق'], ['The days ahead', 'الأيام القادمة'], ['Money without a day', 'مبالغ بلا موعد']];
    const tongues = { words: new Map(words.map(([en, ar]) => [flat(en), new Set([flat(ar)])])), back: new Map(words.map(([en, ar]) => [flat(ar), new Set([flat(en)])])), others: new Set(words.map(([, ar]) => flat(ar))) };
    const was = ([en, ar]) => [said('ar', [say(words[0][1]), say(ar), say(words[1][1]), say(words[2][1]), say(words[3][1])]), said('en', [say(words[0][0]), say(en), say(words[1][0]), say(words[2][0]), say(words[3][0])])];
    const names = ['Palm Coast Pharmacy', 'صيدلية ساحل النخيل'];
    const open = (after, reasons = [], before = was(names)) => comparedAll(before, after, { reasons, tongues }).filter(({ page }) => page === 'CashFlowScreen').flatMap(({ language, gone }) => gone.map(({ what }) => `${language} ${what}`));
    const less = (pages, ...those) => pages.map((one) => ({ ...one, things: one.things.filter(({ n }) => !those.includes(n)) }));

    assert.deepEqual(open(was(names)), []);
    assert.deepEqual(open(less(was(names), 'المستحق', 'What is due')), ['ar المستحق'], 'it is counted in the language that is read first');
    assert.deepEqual(open(less(was(names), 'المستحق', 'What is due'), [{ page: 'CashFlowScreen', what: '^المستحق$', why: 'it leads the page as its figure now' }]), [], 'and one reason is enough');
    assert.deepEqual(open(less(was(names), 'What is due')), ['en What is due'], 'what English alone lost has no reason from Arabic');

    // No dictionary has the name of a customer: it is known by what stands before and after it, and at the end of a page by nothing.
    const why = [{ page: 'CashFlowScreen', what: '^صيدلية ساحل النخيل$', why: 'each customer stands in the row of their own day' }];
    assert.deepEqual(open(less(was(names), ...names), why), []);
    const last = was(names).map((one) => ({ ...one, things: [...one.things.filter(({ n }) => !names.includes(n)), say(one.language === 'en' ? names[0] : names[1])] }));
    assert.deepEqual(open(less(last, ...names), why, last), ['en Palm Coast Pharmacy']);

    // The dictionary is the app's: a page of the web is asked in each of its languages.
    const web = (pages) => pages.map((one) => ({ ...one, file: undefined }));
    assert.deepEqual(open(web(less(was(names), ...names)), why, web(was(names))), ['en Palm Coast Pharmacy']);
});

test('the app says every text of its dictionary in both languages, and each is found from the other', () => {
    const { words, back, others } = tonguesIn(fileURLToPath(new URL('../../../../mobile/lib/l10n', import.meta.url)));
    assert.ok(words.size > 8000, `${words.size} texts were read`);
    assert.ok([...words.values()].every((those) => [...those].every((one) => others.has(one) && back.has(one))));
    assert.ok(words.get(flat('Load more')).has(flat('عرض المزيد')));
    assert.equal(tonguesIn('/nowhere'), null);
});

test('a page that a press leads to is told under its own name, and the press says where it leads', () => {
    const record = recordOf(stopped([{ path: [], asks: [], layer: 'page', classes: ['CashFlowScreen'], tree: handset() }, { path: ['Plan an amount'], asks: [], told: 'elsewhere', form: 'page PlanScreen', classes: ['PlanScreen'] }]), 'phone');
    assert.equal(record.presses[0].to, '/PlanScreen');
    assert.deepEqual(record.forms, ['page CashFlowScreen']);
});

test('a page that is opened once more is taken out of the run whole, with every stop that only led to it', () => {
    const at = (page, width, more = {}) => ({ address: `/${page}`, page, stop: page, reader: 'owner', language: 'ar', width, things: [], ...more });
    const led = (stop, page, width) => ({ stop, led: page, reader: 'owner', language: 'ar', width });
    const told = [at('CallMeetingScreen', 'large'), led('CallMeetingScreen', 'CallMeetingScreen', 'large'), led('CallMeetingScreen', 'CallMeetingScreen', 'tablet'), led('Meetings', 'MeetingsScreen', 'large')];
    // What the windows beside it say, and the stops of other pages, stay: they are not opened again.
    assert.deepEqual(filesOf(told, [told[0]]), ['owner.CallMeetingScreen.ar.large.json', 'owner.menu-CallMeetingScreen.ar.large.json']);
    assert.deepEqual(filesOf(told, []), []);
});

test('what the release before said is kept small and comes back as it was', () => {
    const folder = mkdtempSync(join(tmpdir(), 'kept-'));
    try {
        const round = { kind: 'act', part: 'frame', in: '', n: 'All pages', role: 'button', round: 0 };
        const page = (address, name, n) => ({ address, page: name, name, reader: 'owner', language: 'ar', width: 'desktop', asks: [], things: [{ kind: 'word', part: 'page', in: '', n }, round], presses: [], rounds: ['All pages'], left: 0, clothes: [{ kind: 'size' }], opening: { faults: [] } });
        keep([page('/stock', 'stock', 'On hand'), page('/sales', 'sales', 'Sold'), { stop: 'More', led: 'StockScreen' }], 'web', ({ name }) => name, folder);
        const back = keptBefore('web', folder);
        assert.deepEqual(back.map(({ address }) => address).sort(), ['/sales', '/stock']);
        assert.deepEqual(back[0].things.map(({ n }) => n), ['Sold', 'All pages'], 'what stands round every page belongs to each');
        assert.equal(back[0].clothes, undefined);
        assert.equal(lost(compared(page('/stock', 'stock', 'On hand'), back[1])), 0);
        assert.deepEqual(keptBefore('phone', folder), []);
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('no two surfaces of the app share a name, and two releases call the same class the same', () => {
    const { screens, opens, within, parts } = phone(join(import.meta.dirname, '../../../..'));
    const ids = [...screens, ...opens, ...within, ...parts].map(({ id }) => id);
    assert.deepEqual(ids.filter((id, at) => ids.indexOf(id) !== at), []);

    const folder = mkdtempSync(join(tmpdir(), 'names-'));
    try {
        const write = (tree, file, name) => { const to = join(folder, tree, 'mobile/lib/ui/screens', file); mkdirSync(join(to, '..'), { recursive: true }); writeFileSync(to, `class ${name} extends StatelessWidget {\n}\n`); };
        write('before', 'plans/plan_screen.dart', 'PlanScreen');
        write('before', 'plans/plans_screen.dart', 'PlansScreen');
        write('after', 'plans/plan_screen.dart', 'PlanScreen');
        write('after', 'tech/plan_screen.dart', 'PlanScreen');
        const [alone, both] = [phoneNames(join(folder, 'before')), phoneNames(join(folder, 'before'), [join(folder, 'after')])];
        assert.equal(alone('PlanScreen', 'screens/plans/plan_screen.dart'), 'PlanScreen');
        assert.equal(both('PlanScreen', 'screens/plans/plan_screen.dart'), 'plans/PlanScreen');
        assert.equal(both('PlansScreen', 'screens/plans/plans_screen.dart'), 'PlansScreen');
        // One that has another file, or another folder, in the release after is called the same in both.
        write('before', 'ways/all_screens.dart', 'WayScreen');
        write('before', 'streets/way_screen.dart', 'WayScreen');
        write('before', 'ways/all_screens_too.dart', 'StepScreen');
        write('after', 'ways/way_screen.dart', 'WayScreen');
        write('after', 'streets/way_screen.dart', 'WayScreen');
        write('after', 'steps/step_screen.dart', 'StepScreen');
        const [was, is] = [phoneNames(join(folder, 'before'), [join(folder, 'after')]), phoneNames(join(folder, 'after'))];
        assert.equal(was('WayScreen', 'screens/ways/all_screens.dart'), 'ways/WayScreen');
        assert.equal(is('WayScreen', 'screens/ways/way_screen.dart'), 'ways/WayScreen');
        assert.equal(was('StepScreen', 'screens/ways/all_screens_too.dart'), 'StepScreen');
        assert.equal(is('StepScreen', 'screens/steps/step_screen.dart'), 'StepScreen');
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('the clock under the app begins at the time asked for, and what takes long takes as long as ever', { skip: process.platform !== 'linux' }, () => {
    const folder = mkdtempSync(join(tmpdir(), 'clock-'));
    try {
        const built = join(folder, 'clock.so');
        assert.equal(spawnSync('cc', ['-shared', '-fPIC', '-o', built, join(import.meta.dirname, '../../../../tools/screens/tour/clock.c')]).status, 0);
        const code = 'const [day, went] = [Date.now(), performance.now()]; setTimeout(() => console.log(JSON.stringify([day, Date.now() - day, performance.now() - went])), 300)';
        const [day, ofTheDay, waited] = JSON.parse(spawnSync(process.execPath, ['-e', code], { env: { LD_PRELOAD: built, NOW: String(Date.parse('2026-12-28T06:00:00Z') / 1000) } }).stdout);
        assert.equal(new Date(day).toISOString().slice(0, 16), '2026-12-28T06:00');
        assert.ok(ofTheDay < 100, `${ofTheDay}`);
        assert.ok(waited >= 290, `${waited}`);
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('what was met of a page lies in the file of its center alone, whoever wrote it', async () => {
    const folder = mkdtempSync(join(tmpdir(), 'found-'));
    try {
        writeFileSync(join(folder, 'supply.json'), JSON.stringify({ PaymentsScreen: { left: 1 }, StockScreen: { left: 0 } }));
        await keepFound({ PaymentsScreen: { left: 0 } }, { folder, lines: [{ kind: 'screen', name: 'PaymentsScreen', center: 'treasury' }, { kind: 'part', name: 'PaymentsScreen', center: 'supply' }] });
        assert.deepEqual(together(folder), { PaymentsScreen: { left: 0 }, StockScreen: { left: 0 } });
        assert.deepEqual(Object.keys(JSON.parse(readFileSync(join(folder, 'treasury.json'), 'utf8'))), ['PaymentsScreen']);
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('a day that has its year now is the same day, and one that lost it is not', () => {
    const [short, long] = ['*-12-26', '2026-12-26'].map((v) => page({ things: [at('figure', { v, n: 'First day below nought', round: 0 })] }));
    assert.equal(lost(compared(short, long)), 0);
    assert.equal(lost(compared(long, short)), 1);
});

test('a row that is pressed as a whole may say its words in another order, and what it says no more is named', () => {
    const row = (n) => page({ things: [at('act', { n, role: 'button' })] });
    const before = row('INV/0259 received Crescent Trading 2,163.330 KWD 26 December 2026');
    assert.equal(lost(compared(before, row('Crescent Trading INV/0259, 26 December 2026, received, 2,163.330 KWD'))), 0);
    const { changed, gone } = compared(before, row('Crescent Trading INV/0259, 26 December 2026, 2,163.330 KWD'));
    assert.deepEqual([changed.length, gone.length], [1, 0]);
    assert.match(changed[0].what, /without "received"/);
    assert.equal(compared(before, row('Zenith Clinics INV/0260, 24 November 2026, paid out, 11.000 SAR')).gone.length, 1);
});

test('pages that are proven on many machines are dealt out once each, and what nobody has is said', () => {
    const register = [...Array.from({ length: 23 }, (_, at) => ({ kind: 'page', name: `legal.page-${at}`, center: 'legal' })), { kind: 'page', name: 'sales', center: 'sales' }, { kind: 'page', name: 'legal.old', center: 'legal', gone: true }, { kind: 'dialog', name: 'legal.new', center: 'legal' }];
    const all = parts('everything', register, 10);
    assert.deepEqual(all.map(({ name, pages }) => [name, pages]), [['legal 1 of 3', 8], ['legal 2 of 3', 8], ['legal 3 of 3', 7], ['sales', 1]]);
    for (const { kind, name, center, gone } of register) assert.equal(all.filter((one) => one.center === center && new RegExp(one.only).test(name)).length, kind === 'page' && !gone ? 1 : 0, name);
    assert.deepEqual(parts('legal:page-1$ sales', register).map(({ center, pages }) => [center, pages]), [['legal', 1], ['sales', 1]]);
    const app = [...register, { kind: 'screen', name: 'plans/PlanScreen', center: 'legal' }, { kind: 'screen', name: 'RiskScreen', center: 'legal' }, { kind: 'screen', name: 'HomeScreen', center: 'dashboard' }];
    assert.deepEqual(parts('phone/everything', app).map(({ key, phone, pages }) => [key.replace(/-[0-9a-f]{8}$/, ''), phone, pages]), [['phone-legal', true, 2], ['phone-dashboard', true, 1]], 'the screens of the app are asked for by themselves');
    const keyOf = (asked) => parts(asked, register).map(({ key }) => key);
    assert.equal(new Set(all.map(({ key }) => key)).size, all.length);
    assert.deepEqual(keyOf('legal:page-[12]$'), keyOf('legal:page-(1|2)$'), 'the same pages are the same part, however they were asked for');
    assert.notDeepEqual(keyOf('legal:page-1$'), keyOf('legal:page-2$'), 'other pages of one center are never taken for each other');
    assert.deepEqual(parts('phone/legal:Plan legal:page-2$', app).map(({ phone, only }) => [phone, only]), [[true, '^(?:plans/PlanScreen)$'], [false, '^(?:legal\\.page-2)$']]);
    for (const asked of ['', 'nowhere', 'sales:legal', 'phone/sales']) assert.throws(() => parts(asked, app));
    // A page that takes a machine an hour is not given nine others.
    const long = parts('legal', register, 10, { 'legal.page-3': 110, 'legal.page-4': 60 }, 120).map(({ only }) => register.filter(({ name, gone }) => !gone && new RegExp(only).test(name)).map(({ name }) => name));
    assert.deepEqual([long.length, long.flat().length, new Set(long.flat()).size], [3, 23, 23]);
    assert.deepEqual(long.map((some) => some.length), [1, 4, 18], 'the longest page stands alone, and fewer stand beside the second than where every page is short');
    // The app itself on a telephone is no page of the register: it is asked for beside the pages or alone.
    assert.deepEqual(telephones('device sales device/ios').map(({ system }) => system), ['android', 'ios']);
    assert.deepEqual([parts('device', app), telephones('legal:page-2$')], [[], []]);
    assert.deepEqual(parts('device/ios legal:page-2$', app).map(({ center }) => center), ['legal']);
    // For each window the app is made ready anew, which takes as long as going through some screens: more of them go together than pages of the web.
    const many = ['page', 'screen'].flatMap((kind) => Array.from({ length: 30 }, (_, at) => ({ kind, name: `${kind}-${at}`, center: 'strategy' })));
    const [web, phone] = ['strategy', 'phone/strategy'].map((asked) => parts(asked, many));
    assert.deepEqual([web, phone].map((some) => some.reduce((sum, { pages }) => sum + pages, 0)), [30, 30]);
    assert.ok(phone.length < web.length, `${phone.length} parts of the app, ${web.length} of the web`);
    assert.throws(() => telephones('device/desk'));
    // So is what both releases are looked at for besides what they say.
    assert.deepEqual(looks('look/speed device legal look/access').map(({ look, part }) => `${look} ${part}`), ['speed 1/1', 'access 1/2', 'access 2/2']);
    assert.deepEqual([parts('look', app), looks('device sales'), looks('look').length], [[], [], 12]);
    assert.deepEqual(looks('look/guide look/room').map(({ key }) => key), ['guide-1', 'room-1']);
    assert.deepEqual(looks('look/rights').map(({ part }) => part), ['1/4', '2/4', '3/4', '4/4']);
    assert.throws(() => looks('look/colour'));
    // Which looks do without the release before is said twice: where the trees are laid out, and where they are served.
    const alone = ['.github/workflows/ci.yml', 'tools/screens/looks/look.sh'].map((file) => readFileSync(new URL(`../../../../${file}`, import.meta.url), 'utf8').match(/look }}' in ([a-z|]+)\) ;; \*\)|case \$what in ([a-z|]+)\) ;; \*\)/));
    assert.deepEqual(alone.map((met) => met?.[1] ?? met?.[2]), ['access|guide|room', 'access|guide|room']);
});

test('every choice of a page is opened, and of what several choices show together a few', () => {
    // A register whose choices are links: each view of it leads to itself with one choice more.
    const keys = { severity: ['none', 'high'], likelihood: ['rare', 'likely'], determination: ['open', 'determined'], found: ['quarter', 'year'], owner: ['nobody', 'me'], state: ['late', 'due'] };
    const placeOf = (address) => {
        const said = [...new URL(address, 'http://here').searchParams].filter(([key]) => !['entity', 'office'].includes(key)).sort();

        return { name: 'risks', page: 'risks', office: null, view: said.map(([key]) => key).join('&'), exact: said.map(([key, value]) => (/^\d+$/.test(value) ? key : `${key}=${value}`)).join('&') };
    };
    const route = itinerary({ placeOf }, 2);
    const queue = [route.take('/risks', 'the router')];
    for (const { address } of queue) {
        for (const [key, values] of Object.entries(keys)) for (const value of values) {
            const url = new URL(address, 'http://here');
            url.searchParams.set(key, value);
            const one = route.take(url.pathname + url.search, address);
            if (one) queue.push(one);
        }
    }
    const opened = queue.map(({ address }) => address);

    for (const [key, values] of Object.entries(keys)) for (const value of values) assert.ok(opened.includes(`/risks?${key}=${value}`), `${key} is ${value}`);
    assert.equal(opened.length, 1 + 12 + 3);
    // Another view of the page is not a choice in this one, and has choices of its own; a record in it is opened as well.
    const one = route.take('/risks?view=map', '/risks?severity=none');
    assert.ok(one);
    assert.ok(route.take('/risks?view=map&country=KW', one.address));
    assert.ok(route.take('/risks?view=map&risk=7', one.address));
});
