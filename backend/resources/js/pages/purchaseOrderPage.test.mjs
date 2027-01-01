/* One purchase: what stands among its lines. */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { openPage } from '../testing/openPage.mjs';

const order = JSON.parse(readFileSync(new URL('../../../../tools/screens/fixtures/purchase-order.json', import.meta.url))).data;
const open = (items) => openPage('/purchase-orders/2790', { permissions: ['purchases.view'], answers: { '/purchase-orders/2790': { data: { ...order, items } } } });

test('a heading or a note among the lines of a purchase is not shown as something that was ordered', async () => {
    const [line] = order.items;
    const page = await open([{ ...line, is_note: false }, { ...line, id: 9001, product_id: null, description: 'Deliver to the back gate', quantity: '0', unit_price: '0', subtotal: '0', is_note: true }]);

    assert.ok(page.text().includes(line.description), page.text());
    assert.doesNotMatch(page.text(), /Deliver to the back gate/);
    page.close();
});

test('a purchase of notes alone has no lines', async () => {
    const [line] = order.items;
    const page = await open([{ ...line, product_id: null, description: 'Deliver to the back gate', is_note: true }]);

    assert.doesNotMatch(page.text(), /Deliver to the back gate/);
    page.close();
});
