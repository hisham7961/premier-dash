/* The cases of a company, one of them, the way from an order to its money, and what a person decides there. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { asReasons, wayOf, facingCases } from '../../../lib/enterprise/money.js';

const said = (text, key = 'x') => ({ key, text, text_ar: `ع ${text}` });
const word = (key, title) => ({ key, title: said(title) });
const sum = (value, currency = 'KWD') => ({ state: 'ok', value, currency, decimals: 3 });
const side = (kind, key, over = {}) => ({ kind: word(kind, kind === 'payout' ? 'Payout' : 'Order'), place: 'Store of invention', hidden: false, gone: false, origin: 'source:4', key, name: `#${key}`, day: '2026-12-01', amount: sum('300.000'), ...over });
const movement = side('movement', '91', { kind: word('movement', 'Bank movement'), origin: 'source:9', name: 'REF 5512', amount: sum('294.000') });
const tie = (over = {}) => ({ id: 31, state: word('proposed', 'Waits for an answer'), how: word('likely', 'Close by amount and day'), rule: null, from: side('payout', 'P1'), to: movement, amount: sum('294.000'), arrives: null, rate: null,
    for: [{ key: 'day', title: said('Within the days a payout takes'), said: '2 days' }], against: [], decided_by: null, decided_at: null, why: null, ...over });
const row = (id, over = {}) => ({
    id, lock_version: 2, kind: word('payout_bank', 'Payout and bank'), state: word('open', 'Open'), reason: word('fee', 'A fee nobody told'), about: { ...side('payout', 'P1'), number: 1 },
    expected: sum('300.000'), observed: sum('294.000'), difference: sum('6.000'), days: 3, due_on: null, waits_for_a_second: false, ...over,
});
const request = { id: 88, what: word('enterprise.case.accept', 'Accept a difference'), status: 'pending', by: 'Invented Person', at: '2026-12-04', why: 'The bank keeps it', yes: true, digest: 'abc', may_answer: true, is_mine: false };
const one = (over = {}) => ({ ...row(5), side: side('payout', 'P1'), tolerance: sum('0.001'), tolerance_version: null, parts: [], way: [{ key: 'fee', title: said('Fees'), amount: sum('6.000') }], gross: sum('306.000'), notes: [], closes: said('A movement of 6 KWD, or a fee that explains it.'),
    ties: [tie()], more_ties: false, rests: [said('Cash of the month')], choices: [], steps: [{ id: 1, what: word('opened', 'Opened'), reason: word('fee', 'A fee nobody told'), at: '2026-12-03T08:00:00Z', by: null, why: null, expected: sum('300.000'), observed: sum('294.000') }], accepted: null, request: null, may: { decide: true }, ...over });
const meta = { page: 1, last_page: 1, total: 2, kinds: [{ key: 'payout_bank', title: said('Payout and bank'), count: 2, open: 2 }, { key: 'refund', title: said('Refund'), count: 0, open: 0 }], open: [{ count: 1, amount: sum('6.000') }, { count: 1, amount: sum('40.00', 'SAR') }], explained: 7, states: [word('unsettled', 'Not settled'), word('settled', 'Settled')] };
const at = '/enterprise/companies/7';
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());

test('a record leads to its own way, and one that is hidden or a whole day leads nowhere', () => {
    assert.equal(wayOf(side('order', 'A/1 b')).path, '/enterprise/money/order/source%3A4/A%2F1%20b');
    assert.equal(wayOf(side('order', '1', { hidden: true })), null);
    assert.equal(wayOf(side('order', null)), null);
    assert.deepEqual(asReasons([{ key: 'day', title: said('Day', 'd'), said: null }])[0].percent, null);
});

test('the cases of a company stand each in its currency, and nothing is added across two', async () => {
    const page = await open('/enterprise/cases?entity=7', { [`${at}/cases`]: { data: [row(5), row(6, { difference: sum('40.00', 'SAR'), observed: null, about: { ...side('order', null), day: '2026-12-02', number: 12 }, waits_for_a_second: true })], meta } });
    const text = read(page);
    for (const words of ['300.000', '294.000', '6.000', '40', '12 records of', 'A fee nobody told', 'Waits for a second person', 'On its way', 'Nothing yet']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('46.000'), 'two currencies were added');
    page.close();
});

test('the drawing of the cases is one stop of the keyboard: the arrows go from case to case and Enter opens it', async () => {
    const page = await open('/enterprise/cases?entity=7', { [`${at}/cases`]: { data: [row(5, { days: 2 }), row(6, { days: 9 })], meta }, [`${at}/cases/5`]: { data: one() } });
    const drawing = page.all('div').find((one) => String(one.props.class).includes('reflection'));
    const press = async (key) => { drawing.on.keydown({ key, preventDefault() {} }); await page.settle(); };
    drawing.on.focus();
    await page.settle();
    assert.match(drawing.props['aria-activedescendant'], /-6$/, 'it begins with the oldest');
    await press('ArrowRight');
    assert.match(drawing.props['aria-activedescendant'], /-5$/);
    await press('Enter');
    assert.equal(page.where().path, '/enterprise/cases/5');
    page.close();
});

test('one case shows what was kept back and what would close it, and a person accepts it with a reason', async () => {
    const sent = [];
    const page = await open('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one() }, [`POST ${at}/cases/5/accept`]: ({ body }) => { sent.push(body); return { data: one() }; } });
    const text = read(page);
    for (const words of ['A movement of 6 KWD', 'What was kept back', 'Fees', 'Cash of the month', 'Within the days', '2 days', 'REF 5512', 'Opened']) assert.ok(text.includes(words), words);
    await page.click('Accept the difference');
    await page.fill('Why', 'The bank keeps it from every transfer');
    await page.click('Accept the difference', 1);
    page.close();
    assert.deepEqual(sent, [{ lock_version: 2, why: 'The bank keeps it from every transfer' }]);
});

test('what waits for a second person is answered with exactly what was read, and nothing else is decided meanwhile', async () => {
    const sent = [];
    const page = await open('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one({ request }) }, [`POST ${at}/cases/requests/88/approve`]: ({ body }) => { sent.push(body); return { data: one() }; } });
    assert.ok(!read(page).includes('Accept the difference'));
    await page.click('Approve');
    await page.click('Approve', 1);
    page.close();
    assert.deepEqual(sent, [{ seen_digest: 'abc' }]);

    const mine = await open('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one({ request: { ...request, may_answer: false, is_mine: true } }) } });
    assert.match(read(mine), /Waits for a second person/);
    assert.ok(!read(mine).includes('Approve'));
    mine.close();
});

test('two records are tied from the end each of them stands on', async () => {
    const sent = [];
    const choices = [{ ...movement, end: 'to' }];
    const page = await open('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one({ ties: [], choices }) }, [`POST ${at}/money/ties`]: ({ body }) => { sent.push(body); return { data: {} }; } });
    await page.click('Tie: REF 5512');
    await page.fill('Why', 'The slip names it');
    await page.click('Tie', 1);
    page.close();
    assert.deepEqual(sent, [{ from: { kind: 'payout', origin: 'source:4', key: 'P1' }, to: { kind: 'movement', origin: 'source:9', key: '91' }, why: 'The slip names it' }]);
});

test('whoever only reads is offered nothing to decide', async () => {
    const page = await open('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one({ may: { decide: false }, choices: [{ ...movement, end: 'to' }] }) } });
    for (const words of ['Accept the difference', 'Yes, tie them', 'Take them apart', 'It could be one']) assert.ok(!read(page).includes(words), words);
    page.close();
});

test('from an order to the bank: one sale with its words, what is hidden is said, and every record on the way', async () => {
    const path = '/enterprise/money/order/source:4/1001?entity=7';
    const start = side('order', '1001');
    const way = {
        start, sale: { words: [{ key: 'agreed', title: said('Agreed'), hidden: false, amounts: [sum('300.000')], state: word('sure', 'Sure') }, { key: 'claimed', title: said('Claimed by campaigns'), hidden: true, amounts: [], state: word('none', 'None') }], same: 1 },
        levels: [{ key: 0, count: 1, sides: [start] }, { key: 1, count: 60, sides: [side('payout', 'P1')] }], ties: [tie({ state: word('tied', 'Tied') })], cases: [row(5)], may: { decide: false },
    };
    const page = await open(path, { [`${at}/money/way/order/source%3A4/1001`]: { data: way } });
    const text = read(page);
    for (const words of ['Order #1001', 'Agreed', 'Not shown to you', 'One other order is the same sale', 'And 59 more', 'REF 5512', 'A fee nobody told']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('Yes, tie them'), 'whoever only reads is offered nothing');
    page.close();

    const sent = [];
    const asked = await open(path, {
        [`${at}/money/way/order/source%3A4/1001`]: { data: { ...way, ties: [tie()], may: { decide: true } } },
        [`POST ${at}/money/ties/31/confirm`]: ({ body }) => { sent.push(body); return { data: tie({ state: word('tied', 'Tied') }) }; },
    });
    assert.ok(read(asked).includes('Waits for an answer'));
    await asked.click('Yes, tie them');
    await asked.fill('Why', 'The amount is that of this order');
    await asked.click('Yes, tie them', 1);
    asked.close();
    assert.deepEqual(sent, [{ why: 'The amount is that of this order' }]);
});

test('a number finds its records, and what hangs together is told with what cannot be tied', async () => {
    const agreed = { data: [{ dataset: word('payouts', 'Payouts'), currency: 'KWD', count: 3, amount: sum('900.000'), tied: 2, tied_amount: sum('600.000'), cannot: 1, cannot_amount: sum('300.000'), why: said('No movements of an account were read.') }], meta: { from: '2026-12-01', to: '2026-12-26' } };
    const page = await open('/enterprise/money?entity=7&number=1001', { [`${at}/money/agreed`]: agreed, [`${at}/money/find`]: { data: [side('order', '1001')] } });
    const text = read(page);
    for (const words of ['#1001', '900.000', '600.000', 'No movements of an account were read.']) assert.ok(text.includes(words), words);
    page.close();
});

test('a difference that may pass is proposed, and stands beside what is approved', async () => {
    const sent = [];
    const rules = [{ key: 'payout_bank', title: said('Payout and bank'), now: { amount: sum('1.000'), percent: '0.5', version: 2, approved_by: 'Second Person', since: '2026-11-02' }, proposed: null, versions: 2 }, { key: 'by_hand', title: said('Decided by one person'), now: null, proposed: null, versions: 0 }];
    const page = await open('/enterprise/cases/tolerances?entity=7', { [`${at}/cases/tolerances`]: { data: { rules, requests: [{ ...request, amount: sum('6.000'), case: 5 }] } }, [`POST ${at}/cases/tolerances`]: ({ body }) => { sent.push(body); return { data: {} }; } });
    const text = read(page);
    for (const words of ['1.000', 'or 0.5%', 'Second Person', 'Nothing: always two people', 'Open the case']) assert.ok(text.includes(words), words);
    await page.click('Propose another: Payout and bank');
    await page.fill('Up to', '2.000');
    await page.fill('Why', 'The provider rounds');
    await page.click('Propose another');
    page.close();
    assert.deepEqual(sent, [{ amount: '2.000', currency: 'KWD', why: 'The provider rounds', kind: 'payout_bank', percent: '0.5' }]);
});

test('the pages speak Arabic too', async () => {
    const page = await open('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one() } }, { locale: 'ar' });
    for (const words of ['المتوقع', 'ما خُصم', 'اقبل الفرق', 'ع Fees']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('a difference is followed by one improvement until the money is back', async () => {
    const sent = [];
    const page = await open('/enterprise/cases/5?entity=7', { [`${at}/cases/5`]: { data: one() }, [`POST ${at}/leaks/follow`]: ({ body }) => { sent.push(body); return { data: { id: 3 } }; }, [`${at}/improvements/3`]: () => { throw new Error('read'); } });
    await page.click('Follow it');
    await page.click('Follow it');
    page.close();
    assert.deepEqual(sent, [{ kind: 'case', id: 5, area: 'treasury' }]);
});

test('amounts that stand on both sides of each other are laid together, the nearest in days, and never across two currencies or a closed case', () => {
    const about = (id, over) => row(id, { expected: null, observed: null, ...over });
    const missing = (id, value, days, currency = 'KWD') => about(id, { expected: sum(value, currency), difference: sum(value, currency), days });
    const over = (id, value, days, currency = 'KWD', state = word('open', 'Open')) => about(id, { observed: sum(value, currency), difference: sum(`-${value}`, currency), days, state });
    const { pairs, others } = facingCases([missing(1, '9.000', 30), over(2, '9.000', 5), over(3, '9.000', 28), missing(4, '7.000', 3), over(5, '7.000', 3, 'SAR'), over(6, '7.000', 3, 'KWD', word('settled', 'Settled')), row(7)]);
    assert.deepEqual(pairs.map(({ expected, seen }) => [expected.id, seen.id]), [[1, 3]]);
    assert.deepEqual(others.map(({ id }) => id), [2, 4, 5, 6, 7]);
});
