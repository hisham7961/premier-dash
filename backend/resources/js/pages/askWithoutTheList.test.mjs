/* A list that does not come takes no act with it: what could be begun beside it in the release before is begun there now. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const wrong = () => { throw new Error('the list does not answer'); };

test('a file can be asked for while the list of files does not answer', async () => {
    const page = await openPage('/exports', { answers: { '/exports': wrong, '/reports': { data: [{ key: 'sales', name: 'Sales', name_ar: 'المبيعات' }] } }, otherwise: { data: [], meta: {} } });
    const text = page.text();
    page.close();

    assert.match(text, /Generate/);
    assert.match(text, /Try again|Retry/i);
});

test('a target can be set while the list of targets does not answer, by whoever may set one and by nobody else', async () => {
    const open = async (permissions) => {
        const page = await openPage('/targets', { answers: { '/targets': wrong }, otherwise: { data: [], meta: {} }, permissions });
        const text = page.text();
        page.close();

        return text;
    };

    assert.match(await open(['dashboard.view', 'targets.view', 'targets.manage']), /Set (a )?target/);
    assert.doesNotMatch(await open(['dashboard.view', 'targets.view']), /Set (a )?target/);
});

test('a register whose list does not come keeps what it is narrowed by, so that the narrowing it failed over can be taken away', async () => {
    for (const path of ['/orders', '/purchase-orders', '/deliveries']) {
        const page = await openPage(`${path}?search=Nothing`, { answers: { [path]: wrong }, otherwise: { data: [], meta: {} } });
        const text = page.text();
        page.close();

        assert.match(text, /Search/, path);
        assert.match(text, /Try again|Retry/i, path);
    }
});

test('the other ways to look at the stock are there while one of them does not answer', async () => {
    const page = await openPage('/stock', { answers: { '/inventory/by-item': wrong, '/inventory/lots': { data: [], meta: { total: 0 } } }, otherwise: { data: [], meta: {} } });
    const text = page.text();
    page.close();

    assert.match(text, /By location/);
    assert.match(text, /Batches/);
    assert.match(text, /Try again|Retry/i);
});

test('the way back to everything worth ordering is there while one kind of it does not answer', async () => {
    const row = { company_id: 1, product_id: 4, product: 'Gauze', risk: 'critical', actionable: true, suggested_quantity: '3', unit: 'box' };
    let asked = 0;
    const page = await openPage('/reorder', { answers: { '/analytics/reorder': () => { asked += 1; if (asked > 1) wrong(); return { data: [row], meta: { recommendations: 1, actionable: 1, products_asked: 2, by_risk: { critical: 1, at_risk: 1 } } }; } }, otherwise: { data: [], meta: {} } });
    await page.click('1Critical');
    const text = page.text();
    page.close();

    assert.match(text, /Show every suggestion/);
    assert.match(text, /Try again|Retry/i);
});

test('every browser can be signed out while the list of them does not answer', async () => {
    const page = await openPage('/settings', { answers: { '/auth/sessions': wrong }, otherwise: { data: [], meta: {} } });
    const text = page.text();
    page.close();

    assert.match(text, /Sign out everywhere|Sign out of every/i);
});

test('the browsers that are signed in are asked for again where their list did not come', async () => {
    const page = await openPage('/settings', { answers: { '/auth/sessions': wrong }, otherwise: { data: [], meta: {} } });
    const asked = () => page.asked.filter(({ path }) => path === '/auth/sessions').length;
    const before = asked();
    await page.click('Try again');
    assert.equal(asked(), before + 1);
    page.close();
});

test('a brand can be written while the list of brands does not answer', async () => {
    const page = await openPage('/admin/brands', { answers: { '/admin/brands': wrong }, otherwise: { data: [], meta: {} } });
    try {
        await page.click('Add a brand');
        assert.match(page.text(), /After saving, add a rule/);
    } finally {
        page.close();
    }
});

test('the archived products can be had together with any of the narrowings, as both switches could be on', async () => {
    const product = { id: 4, name: 'Gauze', brand: null, active: false, list_price: '2.000', currency: 'KWD', company_id: null };
    const page = await openPage('/products?unbranded=1&include_archived=1', { answers: { '/products': { data: [product], meta: { total: 1 } } }, otherwise: { data: [], meta: {} } });
    const sent = () => Object.fromEntries(page.asked.filter(({ path, query }) => path === '/products' && query.get('per_page') === '25').at(-1)?.query ?? []);
    assert.equal(sent().include_archived, '1');
    assert.equal(sent().unbranded, '1');
    await page.click('Stocked');
    assert.equal(sent().storable_only, '1');
    assert.equal(sent().include_archived, '1', 'another narrowing leaves them in the list');
    assert.equal(sent().unbranded, undefined);
    page.close();
});

test('a list with a second figure at its head is drawn once and not over and over', async () => {
    const row = { id: 1, company_id: 1, name: 'OUT-1', number: 'OUT-1', reference: 'OUT-1', partner: 'Gulf Medical', state: 'draft' };
    for (const path of ['/deliveries', '/purchase-orders']) {
        const page = await openPage(path, { otherwise: { data: [row], meta: { total: 1, current_page: 1, last_page: 1, per_page: 25 } } });
        assert.match(page.text(), /OUT-1/, path);
        page.close();
    }
});
