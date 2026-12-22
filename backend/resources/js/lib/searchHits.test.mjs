import assert from 'node:assert/strict';
import test from 'node:test';
import { hitAddress } from './searchHits.js';

test('a business record opens its own page', () => {
    assert.equal(hitAddress({ id: 12, route: '/invoices' }), '/invoices/12');
    assert.equal(hitAddress({ id: '3:81', route: '/customers' }), '/customers/3:81');
});

test('a legal record opens its own page, on the legal entity it belongs to', () => {
    assert.equal(hitAddress({ id: 5, route: '/legal/governance', to: '/legal/governance/5?entity=7', legal_entity_id: 7 }), '/legal/governance/5?entity=7');
});
