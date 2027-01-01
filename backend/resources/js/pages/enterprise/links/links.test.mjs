/* The queue whether two are one, one question of it, and what one thing is made of. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';
import { asked, besideEachOther, goTogether } from '../../../lib/enterprise/things.js';

const said = (text, key = 'x') => ({ key, text, text_ar: `ع ${text}` });
const word = (key, title) => ({ key, title: said(title) });
const part = (id, name, origin, over = {}) => ({ id, hidden: false, origin: said(origin), calls: said(`Product p${id}`), name, seen_at: '2026-12-20T08:00:00Z', is_there: true, link: null, values: [
    { key: 'name', title: said('Name'), type: 'text', value: name }, { key: 'price', title: said('Price'), type: 'figure', value: { state: 'ok', value: id === 11 ? '5.000' : '6.500', currency: 'KWD', decimals: 3 } },
], ...over });
const match = (id, over = {}) => ({
    id, kind: 'product', state: word('proposed', 'Waiting for an answer'), rule: word('like_name', 'A similar name'), sureness: word('likely', 'Likely'), worth: { state: 'ok', value: '120.000', currency: 'KWD', decimals: 3 },
    asked_at: '2026-12-20T08:00:00Z', thing: 40 + id, name: said('Rose cream'), lock_version: 3, may_decide: true, ours: [part(11, 'Rose cream', 'Store of invention')], theirs: [part(12, 'ROSE CREAM', 'Second store')],
    for: [{ code: 'like_name', title: said('Similar name'), ours: 'Rose cream', theirs: 'ROSE CREAM', percent: 100 }], against: [], ...over,
});
const against = [{ code: 'price_differs', title: said('Prices far apart'), ours: '5 KWD', theirs: '9 KWD', percent: null }, { code: 'day_differs', title: said('Days far apart'), ours: '2026-11-04', theirs: '2026-11-23', percent: null }];
const hiddenPart = { id: 13, hidden: true, origin: said('Odoo (Books)'), calls: null, name: null, seen_at: null, is_there: null, link: null, values: [] };
const meta = { page: 1, last_page: 1, total: 3, kinds: [{ key: 'product', title: said('Products'), open: 3 }, { key: 'order', title: said('Orders'), open: 0 }], sureness: [{ key: 'likely', title: said('Likely') }] };
const at = '/enterprise/companies/7';
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());
const QUEUE = { [`${at}/matches`]: { data: [match(1), match(2), match(3, { against })], meta } };

test('questions go together only where the same rule asks for the same reason and nothing speaks against them', () => {
    assert.equal(goTogether([], match(1)), true);
    assert.equal(goTogether([match(1)], match(2)), true);
    assert.equal(goTogether([], match(3, { against })), false);
    assert.equal(goTogether([], match(3, { may_decide: false })), false);
    assert.equal(goTogether([match(1)], match(2, { sureness: word('weak', 'Only a hint') })), false);
});

test('both sides stand line by line, and capitals make no difference while another amount does', () => {
    const rows = besideEachOther(match(1).ours, match(1).theirs);
    assert.deepEqual(rows.map(({ key, differs }) => [key, differs]), [['name', false], ['price', true]]);
});

test('the queue names both sides and why, and sends one answer for all that were ticked', async () => {
    const sent = [];
    const page = await open('/enterprise/matches?entity=7', { ...QUEUE, [`POST ${at}/matches/several`]: ({ body }) => { sent.push(body); return { data: [] }; } });
    const text = read(page);
    for (const words of ['Rose cream', 'ROSE CREAM', 'Second store', 'Similar name', 'Prices far apart', '5 KWD', 'Nov 4, 2026', 'Nov 23, 2026', 'Likely', '120.000']) assert.ok(text.includes(words), words);
    assert.ok(!text.includes('2026-11'), 'a day stands as a person reads it');

    const boxes = page.all('input').filter((one) => one.props.type === 'checkbox');
    assert.deepEqual(boxes.map((one) => Boolean(one.props.disabled)), [false, false, true]);
    await page.fill('Choose: Is Rose cream', true, 0);
    await page.fill('Choose: Is Rose cream', true, 1);
    assert.match(read(page), /2 questions chosen/);
    await page.click('Yes, they are one');
    assert.match(read(page), /Yes to 2 questions\s*Rose cream, Rose cream/, 'the window names what it answers');
    await page.fill('Why', 'The packs were laid side by side');
    await page.click('Yes, they are one');
    page.close();
    assert.deepEqual(sent, [{ why: 'The packs were laid side by side', yes: true, matches: [{ id: 1, lock_version: 3 }, { id: 2, lock_version: 3 }] }]);
});

test('two amounts that speak against it stand with their thousands apart and to the same place', async () => {
    const amounts = [{ code: 'amount_differs', title: said('Different amounts'), ours: '5457.4 KWD', theirs: '8651.608 KWD', percent: null }];
    const page = await open('/enterprise/matches?entity=7', { [`${at}/matches`]: { data: [match(4, { against: amounts })], meta } });
    const text = read(page);
    page.close();
    for (const words of ['5,457.400 KWD', '8,651.608 KWD']) assert.ok(text.includes(words), words);
});

test('two of one name are asked about by where each stands', () => {
    const t = (key, { name, one, other }) => [key.split('.').pop(), name, one, other].filter(Boolean).join('|');
    assert.equal(asked(match(1, { theirs: [part(12, 'Rose cream', 'Second store')] }), t, 'en'), 'isItOneIn|Rose cream|Store of invention|Second store');
    assert.equal(asked(match(1), t, 'en'), 'isItOne|Rose cream|ROSE CREAM');
});

test('one question shows what differs and what a yes moves, and whoever is not shown a side is not asked', async () => {
    const touches = { keys: 1, money: [{ dataset: said('Orders of a store'), amount: { state: 'ok', value: '120.000', currency: 'KWD', decimals: 3 }, rows: 4 }], rests: [said('One page shows it.')] };
    const page = await open('/enterprise/matches/1?entity=7', { [`${at}/matches/1`]: { data: { ...match(1), other_thing: 60, touches } } });
    const text = read(page);
    page.close();
    for (const words of ['Yes, they are one', 'No, they are two', 'It is another one', 'Differs', 'Orders of a store', 'in 4 rows', 'One page shows it.', 'What the other one is made of']) assert.ok(text.includes(words), words);

    const closed = await open('/enterprise/matches/1?entity=7', { [`${at}/matches/1`]: { data: { ...match(1, { may_decide: false, theirs: [hiddenPart] }), other_thing: null, touches } } });
    const quiet = read(closed);
    closed.close();
    assert.ok(quiet.includes('Not shown to you') && quiet.includes('somebody who sees both has to decide'));
    assert.ok(!quiet.includes('Yes, they are one'));
});

test('a thing shows its parts and its decisions with the way to take one back, in Arabic too', async () => {
    const thing = {
        id: 41, kind: 'product', name: said('Rose cream'), lock_version: 3, joined_into: null, view: null, questions: [match(1)],
        parts: [11, 12].map((id) => ({ ...part(id, 'Rose cream', id === 11 ? 'Store of invention' : 'Second store'), rule: word('same_sku', 'The same SKU'), sureness: word('certain', 'Certain'), since: '2026-12-20T08:00:00Z' })),
        changes: [{ id: 5, act: word('join', 'Joined'), why: said('The same SKU'), by: null, at: '2026-12-20T08:00:00Z', thing: 41, other_thing: 60, may_undo: true, lock_version: 3 }],
    };
    const answers = { [`${at}/things/41`]: { data: thing } };
    const page = await open('/enterprise/things/41?entity=7', answers);
    const text = read(page);
    page.close();
    for (const words of ['Rose cream', 'Second store', 'The same SKU', 'Certain', 'Join with another', 'Take back', 'A rule', 'Still open']) assert.ok(text.includes(words), words);

    const arabic = await open('/enterprise/things/41?entity=7', answers, { locale: 'ar' });
    const words = read(arabic);
    arabic.close();
    assert.ok(words.includes('السجلات التي تنتمي إليه') && words.includes('ع Certain') && words.includes('تراجع'));
});
