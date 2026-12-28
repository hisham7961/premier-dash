/* One cause found many times is one matter, and what differs is still named. */
import assert from 'node:assert/strict';
import test from 'node:test';
import { mattersOf } from './qualityMatters.js';

const en = (pair) => pair?.en ?? null;
const late = (name, over = {}) => ({
    id: name, check: 'stale_records', state: 'confirmed', severity: 'medium', connection_id: 1, company_id: null,
    title: { en: `${name}: behind, last read 8 hours ago` }, evidence: { step: name }, ...over,
});

test('what was found of three sets of one account in the same words is one matter that names them', () => {
    const [matter, ...others] = mattersOf([late('Orders'), late('Invoices'), late('Payments')], en);

    assert.equal(others.length, 0);
    assert.equal(matter.says, 'behind, last read 8 hours ago');
    assert.deepEqual(matter.members.map(({ name }) => name), ['Orders', 'Invoices', 'Payments']);
    assert.deepEqual(matter.members[1].evidence, { step: 'Invoices' }, 'each keeps what is true of it alone');
});

test('another account, another gravity or another cause is a matter of its own', () => {
    const rows = [late('Orders'), late('Invoices'), late('Payments', { connection_id: 2 }), late('Taxes', { severity: 'critical' }),
        late('Users', { title: { en: 'Users: not read for 3 days' } })];

    assert.deepEqual(mattersOf(rows, en), rows, 'and two of a kind are read as quickly as they are counted');
});

test('models that lack fields stand together though each sentence names its own', () => {
    const model = (name, n) => late(name, { check: 'missing_optional_fields', title: { en: `${name} does not expose ${n} optional fields` }, evidence: { model: name } });
    const [matter] = mattersOf([model('sale.order', 11), model('stock.move', 1), model('stock.quant', 1)], en);

    assert.deepEqual(matter.members.map(({ name }) => name), ['sale.order', 'stock.move', 'stock.quant']);
    assert.equal(matter.says, null);
});

test('a finding that says everything in one sentence stays as it is', () => {
    const one = late('x', { title: { en: '37 invoices name an order that is not here' } });

    assert.deepEqual(mattersOf([one, { ...one, id: 'y' }, { ...one, id: 'z' }], en).length, 3);
});
