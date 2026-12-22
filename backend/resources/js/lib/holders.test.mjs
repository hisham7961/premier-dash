import test from 'node:test';
import assert from 'node:assert/strict';
import { holderOf, holderOptions } from './holders.js';

const link = (company_id, company_name, link_state = 'verified') => ({ company_id, company_name, link_state });

test('a record can be kept for a company the reader holds and for no other', () => {
    const options = holderOptions([
        { id: 1, display_name: 'Alone', company_links: [link(10, 'Its company')] },
        { id: 2, display_name: 'Shared', company_links: [link(20, 'Held'), link(21, null), link(22, 'Proposed', 'proposed')] },
        { id: 3, display_name: 'Closed', company_links: [link(30, null)] },
        { id: 4, display_name: 'Standalone' },
    ]);

    // The second one still says which company, because the entity has another beside it.
    assert.deepEqual(options, [
        { value: '1:10', label: 'Alone' },
        { value: '2:20', label: 'Shared (Held)' },
    ]);
    assert.deepEqual(holderOf('2:20'), { legal_entity_id: 2, company_id: 20 });
});
