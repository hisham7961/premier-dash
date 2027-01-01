import assert from 'node:assert/strict';
import { test } from 'node:test';
import { openPage } from '../../testing/openPage.mjs';
import { legalEntities, money, unavailable } from '../../testing/legal.mjs';

const record = (id, amount) => ({
    what: 'document', id, name: `INV/${id}`, reference: null, reverses: false, on: '2026-11-03', party: 'Example Clinic', state: null,
    country: null, customer: null, company: { id: 1, name: 'First Trading' }, amount,
});

test('a record without an amount says why beside the record, and the one that has an amount keeps it', async () => {
    const page = await openPage('/legal/cross-border/by-country/records?of=sales', { answers: {
        '/legal/entities': legalEntities(),
        '/legal/entities/1/dealings/records': {
            data: [record(7, money('120.000')), record(8, unavailable('not_permitted', 'Your role does not include this amount.', 'دورك لا يشمل هذا المبلغ.'))],
            meta: { total: 2, from: '2026-10-01', to: '2026-12-31', current_page: 1, last_page: 1, per_page: 25, entity: 'First Trading Company W.L.L.', names_withheld: false },
        },
    } });
    try {
        assert.match(page.text(), /INV\/7[\s\S]*120\.000/);
        assert.match(page.text(), /INV\/8[\s\S]*Your role does not include this amount\./);
    } finally {
        page.close();
    }
});
