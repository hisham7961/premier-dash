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

test('every browser can be signed out while the list of them does not answer', async () => {
    const page = await openPage('/settings', { answers: { '/auth/sessions': wrong }, otherwise: { data: [], meta: {} } });
    const text = page.text();
    page.close();

    assert.match(text, /Sign out everywhere|Sign out of every/i);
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
