/*
 * Who says when stock counts as low. A threshold that names no company holds for every company there
 * is, so the form offers that to the owner alone, and nobody else is offered to change one.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../../testing/openPage.mjs';

const threshold = (id, over) => ({
    id, scope: 'company', company_id: 1, company: 'First Trading', product_id: null, product: null, product_brand_id: null,
    supplier_id: null, supplier: null, low_stock_qty: '600.000000', expiry_warning_days: 30, priority: 70, is_active: true, ...over,
});

const answers = {
    '/admin/thresholds': {
        data: [threshold(1), threshold(2, { scope: 'all companies', company_id: null, company: null })],
        meta: { precedence: 'The most specific rule wins.', precedence_ar: 'تُطبَّق القاعدة الأكثر تحديداً.' },
    },
    '/admin/brands': { data: [] },
    'POST /admin/thresholds': { data: { id: 3, scope: 'company' } },
};

const open = async (options, look) => {
    const page = await openPage('/admin/thresholds', { answers, companies: [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }], ...options });
    try {
        await look(page);
    } finally {
        page.close();
    }
};

const ofCompanies = (page) => page.all('select').find((one) => one.all('option').some((option) => option._value === '2'));
const offered = (page) => ofCompanies(page).all('option').map((option) => [option.text(), Boolean(option.props.disabled)]);
const changeable = (page) => page.all('button').filter((button) => button.text() === 'Edit').length;
const sent = (page) => page.asked.find(({ method }) => method === 'POST').body.company_id;

test('only the owner is offered a threshold for every company, and everybody else says which company it is for', async () => {
    // Only somebody who may read several companies at once has two of them chosen at the top.
    const keeper = { permissions: ['admin.view', 'inventory.manage_thresholds', 'reports.view_combined'] };

    await open(keeper, async (page) => {
        assert.equal(changeable(page), 1);
        assert.match(page.text(), /Set by the owner/);

        await page.click('Add a threshold');
        assert.deepEqual(offered(page), [['Choose a company', true], ['First Trading', false], ['Second Trading', false]]);

        const field = ofCompanies(page);
        await page.fire(Object.assign(field, { value: '2', _value: '2' }), 'change');
        await page.click('Save');
        assert.equal(sent(page), 2);
    });

    // Where one company is all there is on the page, it is chosen already.
    await open({ ...keeper, selected: [2] }, async (page) => {
        await page.click('Add a threshold');
        assert.deepEqual(offered(page), [['Choose a company', true], ['Second Trading', false]]);
        await page.click('Save');
        assert.equal(sent(page), 2);
    });

    await open({}, async (page) => {
        assert.equal(changeable(page), 2);
        assert.doesNotMatch(page.text(), /Set by the owner/);

        await page.click('Add a threshold');
        assert.deepEqual(offered(page)[0], ['Any company', false]);
        await page.click('Save');
        assert.equal(sent(page), null);
    });
});

test('a figure typed in either set of digits is the same figure, and never none', async () => {
    await open({}, async (page) => {
        await page.click('Add a threshold');
        const type = (nth, words) => page.fire(Object.assign(page.all('input')[nth], { value: words }), 'input');
        await type(1, '٦٠٠٫٥');
        await type(2, '۳۰');
        await type(3, '٧٠');
        assert.deepEqual(page.all('input').slice(1, 4).map((box) => box.value), ['600.5', '30', '70']);
        await page.click('Save');

        const { low_stock_qty: least, expiry_warning_days: days, priority } = page.asked.find(({ method }) => method === 'POST').body;
        assert.deepEqual([least, days, priority], [600.5, 30, 70]);
    });
});
