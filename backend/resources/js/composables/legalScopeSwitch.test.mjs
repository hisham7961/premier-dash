/*
 * An answer about the legal entity a reader has left never lands under the name of the one they
 * are reading now, however late it comes.
 *
 * `useResource.test.mjs` proves the two halves of the guard on their own. This opens a page and
 * changes the entity while its answer is still on the way, because the figures of one company under
 * another's heading is what the guard is there to prevent.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { legalEntities, money } from '../testing/legal.mjs';

const after = (milliseconds, body) => () => new Promise((resolve) => setTimeout(() => resolve(body), milliseconds));

const position = (net) => ({
    data: {
        figures: Object.fromEntries(['tax_net', 'tax_collected', 'tax_paid', 'taxable_base', 'sales_base', 'tax_estimated',
            'estimate_difference', 'base_at_a_decided_rate', 'base_without_a_decided_rate'].map((key) => [key, money(net)])),
        basis: {
            companies_counted: 1, companies_excluded_unverified: 0, sale_shapes: 0, sale_shapes_decided: 0,
            sale_shapes_decided_without_a_value: 0, sale_shapes_undecided: 0, rates_in_force: [], rate_changed_on: [], rules_ambiguous: [], sale_attributes_read: [],
        },
        classification: { state: 'ok', shapes: [] },
    },
    meta: { recorded_note: '', base_note: '', estimate_note: '' },
});

test('the late answer of the entity just left is dropped', async () => {
    const page = await openPage('/legal/tax-position?entity=2', {
        answers: {
            '/legal/entities': legalEntities({ name: 'Harbour Trading' }, { name: 'Saltmarsh Trading' }),
            '/legal/entities/1/tax-position': after(60, position('111.111')),
            '/legal/entities/2/tax-position': after(5, position('222.222')),
        },
    });

    assert.match(page.text(), /222\.222/);

    // The slow one is asked for first and answered last.
    const left = page.fill('Legal entity', 1);
    await new Promise((resolve) => setTimeout(resolve, 10));
    assert.doesNotMatch(page.text(), /222\.222/, 'the figures of one entity stood under the name of another while the new ones came');
    await page.fill('Legal entity', 2);
    await left;

    assert.equal(page.asked.filter((request) => request.path === '/legal/entities/1/tax-position').length, 1, 'the slow answer was never asked for, so nothing was tried');
    assert.match(page.text(), /222\.222/);
    assert.doesNotMatch(page.text(), /111\.111/);
    page.close();
});
