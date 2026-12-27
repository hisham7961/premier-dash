/* The accounts of a company at its banks, and what a person says of the money there. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';

const word = (key, text) => ({ key, title: { key, text, text_ar: `ع ${text}` } });
const sum = (value, currency = 'KWD') => ({ state: 'ok', value, currency, decimals: 3 });
const unknown = { state: 'unavailable', reason: 'not_synced' };
const mark = (id, over = {}) => ({ id, lock_version: 1, amount: sum('100.000'), reason: word('guarantee', 'Guarantee'), about: 'Invented rent', paper: 'Invented letter 7', from_day: '2026-05-01', until_day: null, is_left_out: false, state: 'stands', by: 'Invented Person', ended_by: null, ended_at: null, ended_why: null, ...over });
const account = (over = {}) => ({ id: 4, name: 'Main account', currency: 'KWD', holds: [{ currency: 'KWD', day: '2026-05-15', booked: sum('1000.000'), restricted: sum('100.000'), free: sum('900.000'), missing: sum('0.000') }], restrictions: [mark(8)], journal: null, ...over });
const told = (over = {}) => ({ data: { accounts: [account()], journals: [{ key: '1-2-7', name: 'Bank journal' }], reasons: [word('guarantee', 'Guarantee'), word('tax', 'Set aside for tax')], kinds: [word('customer', 'From a customer'), word('own_transfer', 'Between own accounts')], today: '2026-05-15', may: { decide: true }, ...over } });
const moved = (id, over = {}) => ({ id, account: { id: 4, name: 'Main account' }, day: '2026-05-02', amount: sum('-200.000'), kind: word('transfer', 'Transfer'), is_a: null, said: null, words: null, other_sides: [], ...over });
const listed = (rows, over = {}) => ({ data: rows, meta: { page: 1, last_page: 1, total: rows.length, words_are_closed: false, ...over } });
const at = '/enterprise/companies/7/treasury';
const open = (answers, path = '', rest = {}) => openPage(`/enterprise/treasury/accounts?entity=7${path}`, { answers: { '/enterprise/center': enterpriseCenter(), [`${at}/accounts`]: told(), [`${at}/movements`]: listed([]), ...answers }, ...rest });
const read = (page) => plain(page.text());

test('an account says what is there, what of it is restricted and why, and what is free', async () => {
    const page = await open({ [`${at}/accounts`]: told({ accounts: [account({ restrictions: [mark(8), mark(9, { state: 'ended', ended_by: 'Second Person', ended_at: '2026-05-10T08:00:00Z', ended_why: 'It came back' })] })] }) });
    for (const words of ['Main account', '1,000.000', '900.000', 'Guarantee', 'Invented rent', 'Invented letter 7', 'No last day', '1 that ended', 'It came back', 'Every movement is explained.']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('an account of which nothing was told says so and shows no nought', async () => {
    const page = await open({ [`${at}/accounts`]: told({ accounts: [account({ holds: [], restrictions: [] })], journals: [] }) });
    assert.ok(read(page).includes('No balance was told yet.'));
    assert.ok(!read(page).includes('0.000'));
    assert.ok(!read(page).includes('Connect a journal'), 'a company without books is asked for a journal');
    page.close();

    const partly = await open({ [`${at}/accounts`]: told({ accounts: [account({ restrictions: [], holds: [{ currency: 'KWD', day: null, booked: unknown, restricted: unknown, free: unknown, missing: unknown }] })] }) });
    assert.ok(!read(partly).includes('0.000'));
    partly.close();
});

test('without an account the page leads to bringing in a statement', async () => {
    const page = await open({ [`${at}/accounts`]: told({ accounts: [] }) });
    assert.ok(read(page).includes('No bank account is connected to this company.'));
    page.close();
});

test('an amount is restricted with its reason, day and paper, and ended with a reason', async () => {
    const sent = [];
    const page = await open({ [`POST ${at}/accounts/4/restrictions`]: ({ body }) => { sent.push(body); return { data: mark(10) }; }, [`POST ${at}/restrictions/8/end`]: ({ body }) => { sent.push(body); return { data: mark(8) }; } });
    await page.click('Restrict an amount');
    await page.fill('Amount', '50');
    await page.fill('Reason', 'tax');
    await page.fill('What it is for', 'Invented tax');
    await page.click('Restrict an amount', 1);
    await page.click('End it');
    await page.fill('Why', 'The bank gave it back');
    await page.click('End it', 1);
    page.close();
    assert.deepEqual(sent, [{ amount: '50', currency: 'KWD', reason: 'tax', about: 'Invented tax', from_day: '2026-05-15' }, { why: 'The bank gave it back', lock_version: 1 }]);
});

test('a movement with its other side in sight is said to be a transfer on both sides', async () => {
    const sent = [];
    const page = await open({ [`${at}/movements`]: listed([moved(31, { other_sides: [{ id: 32, account: 'Second account', day: '2026-05-03' }] })], { words_are_closed: true }), [`POST ${at}/movements/31/said`]: ({ body }) => { sent.push(body); return { data: {} }; } });
    for (const words of ['200.000', 'Could be the other side: Second account', 'need the right to bank details']) assert.ok(read(page).includes(words), words);
    await page.click('Say what it was');
    await page.click('Say what it was', 1);
    page.close();
    assert.deepEqual(sent, [{ is_a: 'own_transfer', other_side: 32 }]);
});

test('a transfer that was said keeps its other side when its note is changed, and loses it only on purpose', async () => {
    const sent = [];
    const said = moved(31, { is_a: word('own_transfer', 'Between own accounts'), said: 'Invented word', other_sides: [{ id: 32, account: 'Second account', day: '2026-05-03' }] });
    const page = await open({ [`${at}/movements`]: listed([said]), [`POST ${at}/movements/31/said`]: ({ body }) => { sent.push(body); return { data: {} }; } }, '&state=said');
    assert.ok(read(page).includes('The other side: Second account'));
    await page.click('Say what it was');
    await page.click('Say what it was', 1);
    await page.click('Say what it was');
    await page.fill('The other side', '');
    await page.click('Say what it was', 1);
    page.close();
    assert.deepEqual(sent.map(({ other_side: side }) => side), [32, null]);
});

test('an account that is not counted says why', async () => {
    const page = await open({ [`${at}/accounts`]: told({ accounts: [account({ left_out: word('later', 'Connected after somebody decided') })] }) });
    assert.ok(read(page).includes('Connected after somebody decided'));
    page.close();
});

test('a link opens on one movement, and one that is explained by now says so', async () => {
    const asked = [];
    const page = await open({ [`${at}/movements`]: ({ query }) => { asked.push(String(new URLSearchParams(query))); return listed([]); } }, '&account=4&movement=31');
    assert.ok(read(page).includes('This movement is explained by now.'));
    assert.match(asked[0], /account=4/);
    assert.match(asked[0], /movement=31/);
    page.close();
});

test('what was said is taken back, and the journal of an account is chosen', async () => {
    const sent = [];
    const page = await open({ [`${at}/movements`]: listed([moved(31, { is_a: word('customer', 'From a customer'), said: 'Invented word' })]), [`POST ${at}/movements/31/said/undo`]: () => { sent.push('undone'); return { data: {} }; }, [`POST ${at}/accounts/4/journal`]: ({ body }) => { sent.push(body); return { data: {} }; } }, '&state=said');
    assert.ok(read(page).includes('Invented word'));
    await page.click('Take it back');
    await page.click('Take it back', 1);
    await page.click('Connect a journal');
    await page.fill('Journal', '1-2-7');
    await page.click('Connect a journal', 1);
    page.close();
    assert.deepEqual(sent, ['undone', { journal: '1-2-7' }]);
});

test('whoever only reads is offered nothing to say', async () => {
    const page = await open({ [`${at}/accounts`]: told({ may: { decide: false } }), [`${at}/movements`]: listed([moved(31)]) });
    for (const words of ['Restrict an amount', 'End it', 'Connect a journal', 'Say what it was']) assert.ok(!read(page).includes(words), words);
    page.close();
});

test('the page speaks Arabic too', async () => {
    const page = await open({ [`${at}/movements`]: listed([moved(31)]) }, '', { locale: 'ar' });
    for (const words of ['الحسابات لدى البنوك', 'المتاح للاستخدام', 'قل ماذا كانت', 'ع Guarantee']) assert.ok(read(page).includes(words), words);
    page.close();
});
