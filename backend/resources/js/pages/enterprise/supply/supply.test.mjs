/* What a company says of its supply: what waits and what holds, how each is said, and what a difference of the stock was. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../../testing/openPage.mjs';
import { enterpriseCenter } from '../../../testing/enterprise.mjs';
import { plain } from '../../../testing/enterpriseViews.mjs';

const said = (text) => ({ key: 'x', text, text_ar: `ع ${text}` });
const word = (value, title) => ({ value, title: said(title) });
const at = '/enterprise/companies/7/supply-rules';
const stock = '/enterprise/companies/7/stock-differences';
const rule = (id, over = {}) => ({
    id, kind: word('dividing', 'How a bill of the way is shared out'), state: word('holds', 'Holds'), version: 1, why: 'The forwarder bills so', store: null, bill: word('freight', 'Freight'), consignment: null, by: word('weight', 'Weight'), shares: [], says: [],
    proposed_by: 'First Person', proposed_at: '2026-12-01T08:00:00Z', decided_by: 'Second Person', decided_at: '2026-12-02T08:00:00Z', approval_id: null, ...over,
});
const parts = [word('quality', 'Quality'), word('price', 'Price'), word('fulfilment', 'What came of what was ordered'), word('reliability', 'On its day')];
const meta = {
    may_say: true, currency: 'KWD', usual_weights: { quality: 25, price: 25, fulfilment: 25, reliability: 25 }, bills: [word('freight', 'Freight')], drivers: [word('weight', 'Weight'), word('share', 'Approved shares')], parts,
    of_a_store: [word('pieces', 'Pieces it holds'), word('cost_a_month', 'Cost of a month')], stores: [{ value: 'source:1/main', title: 'Main store' }],
};
const other = { article: 5, name: 'Rose soap', counted: '100', in_books: '120', more: '-20', counted_on: '2026-12-20', look: null };
const open = (answers, rest = {}) => openPage('/enterprise/supply/rules?entity=7', { answers: { '/enterprise/center': enterpriseCenter(), [at]: { data: [], meta }, [stock]: { data: [], meta: { may_look: true, found: [word('broken', 'Broken')] } }, ...answers }, ...rest });
const read = (page) => plain(page.text());

test('what waits, what holds and what held stand apart, each with what it says and who answered', async () => {
    const page = await open({ [at]: { data: [
        rule(1, { state: word('proposed', 'Waits for a yes'), decided_by: null, approval_id: 5, consignment: 'SEA-1', by: word('share', 'Approved shares'), shares: [{ article: 'LIGHT', part: '25' }] }), rule(2),
        rule(3, { kind: word('store', 'What a store holds and costs'), bill: null, by: null, store: { value: 'source:1/main', title: 'Main store' }, says: [{ ...word('pieces', 'Pieces it holds'), is: '1500' }], state: word('ended', 'Ended'), version: 2 }),
    ], meta } });
    for (const words of ['Waits for a yes', 'Consignment SEA-1', 'LIGHT: 25%', 'Every consignment · By Weight', 'Second Person', 'Main store', 'Pieces it holds: 1,500', 'No longer in force', 'Version 2']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('a way to share out is proposed, and a store is said at once with what is known of it', async () => {
    const sent = [];
    const page = await open({ [`POST ${at}`]: ({ body }) => { sent.push(body); return { data: rule(4) }; } });
    assert.match(read(page), /Nothing was said yet/);
    await page.click('Share out a bill');
    await page.fill('Kind of bill', 'freight');
    await page.fill('Shared out by', 'weight');
    await page.fill('Why', 'The forwarder bills by weight');
    await page.click('Propose');
    await page.click('Say what a store holds');
    await page.fill('Store', 'source:1/main');
    await page.fill('Pieces it holds', '1500');
    await page.fill('Why', 'Measured by hand');
    await page.click('Keep it');
    page.close();
    assert.deepEqual(sent, [{ kind: 'dividing', bill: 'freight', by: 'weight', why: 'The forwarder bills by weight' }, { kind: 'store', store: 'source:1/main', pieces: '1500', why: 'Measured by hand' }]);
});

test('the four weights open as they are usually and go out together', async () => {
    const sent = [];
    const page = await open({ [`POST ${at}`]: ({ body }) => { sent.push(body); return { data: rule(4) }; } });
    await page.click('Weigh the score');
    await page.fill('Quality', '0');
    await page.fill('Price', '50');
    await page.fill('Why', 'Prices matter most here');
    await page.click('Propose');
    page.close();
    assert.equal(sent[0].kind, 'score');
    assert.deepEqual(Object.fromEntries(Object.entries(sent[0].weights).map(([key, value]) => [key, Number(value)])), { quality: 0, price: 50, fulfilment: 25, reliability: 25 });
});

test('a count that differs from the books is looked at with both numbers as they were read', async () => {
    const sent = [];
    const page = await open({ [stock]: { data: [other, { ...other, article: 6, name: 'Oud oil', look: { id: 1, found: word('broken', 'Broken'), note: 'Two fell down', by: 'First Person', at: '2026-12-21T08:00:00Z' } }], meta: { may_look: true, found: [word('broken', 'Broken')] } }, [`POST ${stock}/looks`]: ({ body }) => { sent.push(body); return { data: {} }; } });
    for (const words of ['Rose soap', 'Nobody looked yet', 'In the books 120', 'Two fell down', 'Looked at']) assert.ok(read(page).includes(words), words);
    await page.click('Write down what it was');
    await page.fill('It was', 'broken');
    await page.fill('What you found', 'A box fell down');
    await page.click('Keep it');
    page.close();
    assert.deepEqual(sent, [{ article: 5, counted: '100', in_books: '120', found: 'broken', note: 'A box fell down' }]);
});

test('whoever only reads is offered nothing, and one that holds is ended by one person', async () => {
    const sent = [];
    const page = await open({ [at]: { data: [rule(2)], meta }, [`POST ${at}/2/end`]: () => { sent.push(2); return { data: rule(2) }; } });
    await page.click('End it: Freight');
    await page.click('End it');
    page.close();
    assert.deepEqual(sent, [2]);

    const reader = await open({ [at]: { data: [rule(2)], meta: { ...meta, may_say: false } } });
    for (const words of ['End it', 'Share out a bill', 'Weigh the score']) assert.ok(!read(reader).includes(words), words);
    reader.close();
});

test('the page speaks Arabic too', async () => {
    const page = await open({ [at]: { data: [rule(2)], meta } }, { locale: 'ar' });
    for (const words of ['كيف يُحسب التوريد', 'كل الشحنات', 'ع Freight', 'ما اختلف عدّه عن قيده']) assert.ok(read(page).includes(words), words);
    page.close();
});

test('the words typed for a consignment are the ones it is looked for by', async () => {
    const asked = [];
    const page = await open({ [`${at}/consignments`]: ({ query }) => { asked.push(query.get('search')); return { data: [] }; } });
    await page.click('Shares for one consignment');
    await page.fill('Consignment', 'SEA-1');
    await page.until(() => asked.length > 0);
    page.close();
    assert.deepEqual(asked, ['SEA-1']);
});
