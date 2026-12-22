import assert from 'node:assert/strict';
import test from 'node:test';
import { hitAddress } from './searchHits.js';

test('a business record opens its own page', () => {
    assert.equal(hitAddress({ id: 12, route: '/invoices' }), '/invoices/12');
    assert.equal(hitAddress({ id: '3:81', route: '/customers' }), '/customers/3:81');
});

test('a legal record opens its register on the legal entity it belongs to', () => {
    const act = { id: 5, route: '/legal/governance', to: '/legal/governance?entity=7&record=5', legal_entity_id: 7 };

    assert.equal(hitAddress(act), '/legal/governance?entity=7&record=5');
});

test('a register with no page opens the entity and never an address nobody listens to', () => {
    const hit = { id: 5, route: '/legal/nowhere', to: '/legal/nowhere?entity=7&record=5', legal_entity_id: 7 };

    assert.equal(hitAddress(hit), '/legal/entities?entity=7');
});
