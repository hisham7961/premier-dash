/*
 * A rule on a category is chosen by the name of the category and its Odoo account, never by a number,
 * and one that names no account says that it is off and what to do.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';

const category = (account, name) => ({ odoo_connection_id: account, account: `Account ${account}`, number: '7', name });
const rule = (id, over) => ({ id, match_type: 'category', match_field: null, match_value: '7', priority: 100, is_active: true, needs_account: false, category: null, ...over });

const answers = {
    '/admin/brands': {
        data: [{
            id: 5, name: 'Aster', name_ar: null, slug: 'aster', product_count: 2,
            mappings: [rule(1, { category: category(1, 'Dressings') }), rule(2, { is_active: false, needs_account: true })],
        }],
        meta: { unassigned_products: 0, match_types: ['sku_prefix', 'category'], categories: [category(1, 'Dressings'), category(2, 'Paper')] },
    },
    'POST /admin/brands/5/mappings': { data: { id: 3 } },
};

test('a rule on a category names its account, and one without an account says it is off', async () => {
    const page = await openPage('/admin/brands', { answers });
    try {
        assert.match(page.text(), /Dressings \(Account 1\)/);
        assert.match(page.text(), /This rule is off/);

        await page.click('Add a rule: Aster');
        const choose = (value) => page.fire(Object.assign(page.all('select').find((one) => one.all('option').some((option) => option._value === value)), { value, _value: value }), 'change');
        await choose('category');
        await choose('2:7');
        await page.click('Save');

        const { body } = page.asked.find(({ method }) => method === 'POST');
        assert.deepEqual([body.match_type, body.match_value, body.odoo_connection_id], ['category', '7', 2]);
        assert.equal('category' in body, false);
    } finally {
        page.close();
    }
});
