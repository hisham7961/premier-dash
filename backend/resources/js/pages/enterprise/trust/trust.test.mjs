/* What contradicts and what changed, one contradiction with its answer, and who is believed with what a change would do. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { againstUsual, bySource, leadingAmount, placesOf } from '../../../lib/enterprise/trust.js';
import { plain } from '../../../testing/enterpriseViews.mjs';

const said = (text, key = 'x') => ({ key, text, text_ar: `ع ${text}` });
const kwd = (value) => ({ state: 'ok', value, currency: 'KWD', decimals: 3 });
const at = '/enterprise/companies/7/trust';
const open = (path, answers, rest = {}) => openPage(path, { answers: { '/enterprise/center': enterpriseCenter(), ...answers }, ...rest });
const read = (page) => plain(page.text());

const conflict = (over = {}) => ({
    id: 5, kind: 'itself', kind_title: said('One source says two things'), state: 'open', state_title: said('Open'), dataset: 'orders', dataset_title: said('Orders of a store'), key: '1001', day: '2026-05-04',
    is_material: true, weight: said('A figure rests on it'), source: 'Store of invention', other_source: null, found_at: '2026-05-21T08:00:00Z', ...over,
});
const whole = (over = {}) => conflict({
    seen_at: '2026-05-04T08:00:00Z', other_key: null, other_seen_at: null, fields: [
        { field: 'total', title: { en: 'Amount', ar: 'المبلغ' }, is_shown: true, counts: '12', other: '10' }, { field: 'customer', title: { en: 'Customer', ar: 'العميل' }, is_shown: false, counts: null, other: null },
    ], believed: null, believed_title: null, why: null, decided_by: null, ended_at: null, lock: '2026-05-21T08:00:00+00:00',
    ways: ['counts', 'other', 'neither'].map((key) => ({ key, title: said(`Way ${key}`), says: said(`What ${key} means`) })), touches: [{ en: 'Sales of the stores', ar: 'مبيعات المتاجر' }], ...over,
});
const drift = { id: 9, kind_title: said('A field is gone'), state: 'open', state_title: said('Waits for somebody'), dataset_title: said('Orders of a store'), source: 'Store of invention', day: '2026-05-20', says: said('Tax is no longer told.'), mend: said('Look at the source.'), touches: [{ en: 'Tax of the stores', ar: 'ضريبة المتاجر' }], why: null, looked_by: null, may_look: true };
const list = (data, meta = {}) => ({ data, meta: { page: 1, last_page: 1, total: data.length, may_decide: true, datasets: [{ key: 'orders', title: said('Orders of a store') }], ...meta } });

test('both lists say what they are about, which figures rest on it, and take what somebody found', async () => {
    const sent = [];
    const page = await open('/enterprise/questions?entity=7', { [`${at}/conflicts`]: list([conflict()]), [`${at}/drifts`]: list([drift]), [`POST ${at}/drifts/9/look`]: ({ body }) => { sent.push(body); return { data: drift }; } });
    const text = read(page);
    for (const words of ['Orders of a store 1001', 'Within Store of invention', 'A figure rests on it', 'Tax is no longer told.', 'Tax of the stores', 'Look at the source.']) assert.ok(text.includes(words), words);
    await page.click('I have looked');
    await page.fill('Why', 'The shop sells without tax since May');
    await page.click('I have looked');
    page.close();
    assert.deepEqual(sent, [{ why: 'The shop sells without tax since May' }]);
});

test('what a source told beside what is usual is read out of the sentence of the server, exactly as the server writes it', () => {
    const words = readFileSync(new URL('../../../../../lang/en/enterprise_trust.php', import.meta.url), 'utf8');
    const sentence = (key) => new RegExp(`'drift_says' => \\[[\\s\\S]*?'${key}' => '([^']+)'`).exec(words)[1];
    const of = (key, told) => ({ says: { text: Object.entries(told).reduce((text, [name, value]) => text.replaceAll(`:${name}`, value), sentence(key)) } });
    assert.deepEqual(againstUsual(of('amount', { found: '721.21', usual: '455.85', currency: 'USD' })), { found: '721.21', usual: '455.85', currency: 'USD' });
    assert.deepEqual(againstUsual(of('count', { found: '0', usual: '234052' })), { found: '0', usual: '234052', currency: null });
    assert.equal(againstUsual(of('field', { field: 'tax' })), null);
});

test('changes are gathered by their source, each kind of data and each currency on a lane of its own', () => {
    const one = (id, source, text) => ({ id, source, day: '2026-12-29', dataset_title: said('Refunds'), kind_title: said('Unusual'), says: said(text) });
    const [first, second] = bySource([one(1, 'A', '5 KWD, where 2 KWD are usual.'), one(2, 'B', '3 records, where 1 are usual.'), one(3, 'A', '7 USD, where 2 USD are usual.'), one(4, 'A', '9 KWD, where 2 KWD are usual.')]);
    assert.deepEqual([first.source, first.drifts.length, first.lanes.map(({ items }) => items.map(({ id }) => id))], ['A', 3, [[1, 4], [3]]]);
    assert.deepEqual([second.source, second.lanes[0].items[0].currency], ['B', null]);
});

test('the changes that were settled are asked for with the same choice as the contradictions, and say who looked and what was found', async () => {
    const asked = [];
    const looked = { ...drift, state: 'looked', state_title: said('Looked at'), may_look: false, looked_by: 'Noor', looked_at: '2026-05-22T08:00:00Z', why: 'The shop sells without tax' };
    const page = await open('/enterprise/questions?entity=7&state=settled', { [`${at}/conflicts`]: list([]), [`${at}/drifts`]: ({ query }) => { asked.push(query.get('state')); return list([looked]); } });
    const text = read(page);
    page.close();
    assert.deepEqual([...new Set(asked)], ['settled']);
    assert.ok(!text.includes('Look at this first') && !text.includes('I have looked'));
});

test('what every change of a source was is said once under its days, and one that differs from the others keeps its word', async () => {
    const one = (id, kind) => ({ ...drift, id, day: `2026-05-0${id}`, kind_title: said(kind), says: said('721.21 USD, where 455.85 USD are usual.'), touches: [] });
    const readWith = async (kinds) => {
        const page = await open('/enterprise/questions?entity=7', { [`${at}/conflicts`]: list([]), [`${at}/drifts`]: list(kinds.map((kind, place) => one(place + 1, kind))) });
        const [fold] = page.all('details').filter((piece) => piece.text().includes('Store of invention'));
        await page.fire(fold, 'toggle', { target: { open: true } });
        const found = { text: read(page), cells: page.all('span').filter((piece) => /^what( |$)/.test(piece.props.class ?? '')).map((piece) => [piece.children.find(({ tag }) => tag === 'span').text(), piece.children.find(({ tag }) => tag === 'span').props.class ?? '']) };
        page.close();
        return found;
    };
    const alike = await readWith(['Unusual amount', 'Unusual amount', 'Unusual amount']);
    assert.ok(alike.text.includes('What: Unusual amount, on every row here.'));
    assert.deepEqual(alike.cells, []);
    const differs = await readWith(['Unusual amount', 'A field is gone', 'Unusual amount', 'Unusual amount', 'Unusual amount']);
    assert.ok(differs.text.includes('What: Unusual amount, where a row does not say otherwise.'));
    assert.deepEqual(differs.cells, [['Unusual amount', 'sr-only'], ['A field is gone', ''], ['Unusual amount', 'sr-only'], ['Unusual amount', 'sr-only'], ['Unusual amount', 'sr-only']]);
});

test('whoever may not decide is offered no answer, and nothing found is said as that', async () => {
    const page = await open('/enterprise/questions?entity=7', { [`${at}/conflicts`]: list([]), [`${at}/drifts`]: list([drift], { may_decide: false }) });
    const text = read(page);
    page.close();
    assert.ok(text.includes('Nothing contradicts anything else.'));
    assert.ok(!text.includes('I have looked'));
});

test('one contradiction shows both, hides what is of a person, and sends the answer to what was read', async () => {
    const sent = [];
    const page = await open('/enterprise/questions/conflicts/5?entity=7', { [`${at}/conflicts/5`]: { data: whole(), meta: { may_decide: true } }, [`POST ${at}/conflicts/5/decide`]: ({ body }) => { sent.push(body); return { data: whole() }; } });
    const text = read(page);
    for (const words of ['Amount', '12', '10', 'Differs, and is not shown here', 'Sales of the stores', 'What counts means']) assert.ok(text.includes(words), words);
    await page.fill('Which one is right?', 'other');
    await page.fill('Why', 'The paper of the shop says 10');
    await page.fire(page.all('form')[0], 'submit');
    page.close();
    assert.deepEqual(sent, [{ believed: 'other', why: 'The paper of the shop says 10', lock: '2026-05-21T08:00:00+00:00' }]);

    const settled = await open('/enterprise/questions/conflicts/5?entity=7', { [`${at}/conflicts/5`]: { data: whole({ state: 'decided', state_title: said('Settled'), ways: [], believed_title: said('The other one'), why: 'Seen on paper', decided_by: 'Noor' }), meta: { may_decide: false } } });
    const quiet = read(settled);
    settled.close();
    assert.ok(quiet.includes('Seen on paper') && quiet.includes('Noor') && !quiet.includes('Keep the answer'));
});

test('who is believed says that nobody approved the usual, and a change shows the month before anybody is asked', async () => {
    const usual = { from: null, to: null, is_approved: false, version: null, origins: [{ value: 'source:1', title: 'Store of invention' }], standing: said('Usual, not approved') };
    const facts = [
        { fact: 'order_amount', title: said('Amount of an order'), is_told: true, now: usual, days: [usual], choices: [{ value: 'source:1', title: 'Store of invention' }, { value: 'odoo:2', title: said('Books: Invented') }], history: [], may_propose: true },
        { fact: 'fees', title: said('Fees'), is_told: false, now: null, days: [], choices: [], history: [], may_propose: true },
    ];
    const asked = [];
    const compared = { month: '2026-05', left_out: 1, rows: [{ figure: 'a', name: { en: 'Sales of the stores', ar: 'مبيعات' }, before: kwd('19.000'), after: kwd('7.000'), is_other: true }, { figure: 'b', name: { en: 'Orders', ar: 'طلبات' }, before: kwd('2.000'), after: kwd('2.000'), is_other: false }] };
    const page = await open('/enterprise/authority?entity=7', {
        [`${at}/authorities`]: { data: facts }, [`${at}/targets`]: { data: [], meta: { datasets: [{ value: 'orders', title: said('Orders of a store') }], may_propose: true } },
        [`POST ${at}/authorities/preview`]: ({ body }) => { asked.push(body); return { data: compared }; }, [`POST ${at}/authorities`]: ({ body }) => { asked.push(body); return { data: {} }; },
    });
    const text = read(page);
    for (const words of ['Usual, not approved', 'Store of invention', 'Not told by any source yet', 'Nothing is agreed yet']) assert.ok(text.includes(words), words);
    await page.click('Change who is believed');
    await page.fill('From day', '2026-05-15');
    await page.click('Show what it changes');
    const shown = read(page);
    for (const words of ['Figures of 2026-05', '19.000', '7.000', '1 figure is not shown to you.']) assert.ok(shown.includes(words), words);
    assert.ok(!shown.includes('2.000 KWD'));
    await page.click('Ask for approval');
    await page.fill('Why should it be so?', 'Only the store sends amounts with tax');
    await page.click('Ask for approval');
    page.close();
    assert.deepEqual(asked, [{ origins: ['source:1'], from: '2026-05-15', fact: 'order_amount' }, { origins: ['source:1'], from: '2026-05-15', fact: 'order_amount', because: 'Only the store sends amounts with tax' }]);
});

test('the amount a contradiction is weighed by leads, a withheld one never does, and it is written with the places of its currency', () => {
    const field = (name, counts, other, is_shown = true) => ({ field: name, is_shown, counts, other });
    const fields = [field('shipping', '2.000000', '0.000000'), field('total', '48.500000', '41.250000'), field('quantity', '48.500000', '1.000000')];
    assert.equal(leadingAmount({ fields, amount: '48.500000' }).field, 'total');
    assert.equal(leadingAmount({ fields: fields.map((one) => ({ ...one, is_shown: false })), amount: '48.500000' }), null);
    assert.equal(leadingAmount({ fields: [fields[2]], amount: null }), null);
    assert.equal(placesOf('KWD', '48.500000', null), 3);
    assert.equal(placesOf('AED', '48.500000', '1.000000'), 2);
    assert.equal(placesOf('AED', '1.234500'), 4);
});
