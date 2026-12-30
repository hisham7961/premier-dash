/* What somebody typed in a dialog is not thrown away by a slip, nor by a way out without a question. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const nothing = { otherwise: { data: [], meta: { total: 0, current_page: 1, last_page: 1, per_page: 25 } } };
const overlaysOf = (page) => page.all('div').filter((piece) => String(piece.props.class ?? '').split(' ').includes('overlay'));

/** Opens a form, with something typed in it or not, and hears what is asked. */
async function opened(typed) {
    const page = await openPage('/targets', nothing);
    await page.click('Set a target');
    const overlayOf = () => overlaysOf(page)[0];

    if (typed) {
        const box = overlayOf().all('input').find((one) => [undefined, 'text', 'number'].includes(one.props.type));
        Object.assign(box, { value: '12345', _value: '12345' });
        await page.fire(box, 'input');
    }

    return {
        page,
        isAsking: () => /Leave without saving\?\nWhat you wrote in “Set a target” is not saved/.test(page.text()),
        isOpen: () => overlayOf() !== undefined,
        beside: () => page.fire(overlayOf(), 'click'),
        close: () => page.click('Close'),
    };
}

test('a press beside a form that holds something leaves it where it is', async () => {
    const form = await opened(true);
    await form.beside();
    assert.ok(form.isOpen());
    assert.ok(!form.isAsking());
    form.page.close();
});

test('closing a form that holds something asks first, and goes only when told to', async () => {
    const form = await opened(true);
    await form.close();
    assert.ok(form.isAsking());
    await form.page.click('Keep writing');
    assert.ok(form.isOpen() && !form.isAsking());
    await form.close();
    await form.page.click('Leave without saving');
    assert.ok(!form.isOpen());
    form.page.close();
});

test('a form nobody has written in goes at once', async () => {
    for (const way of ['beside', 'close']) {
        const form = await opened(false);
        await form[way]();
        assert.ok(!form.isOpen());
        assert.ok(!form.isAsking());
        form.page.close();
    }
});

for (const [path, press, title] of [['/admin/brands', 'Add a brand', 'Add a brand'], ['/admin/thresholds', 'Add a threshold', 'Add a threshold']]) {
    test(`a form of ${path} that was only looked at goes without a question`, async () => {
        const page = await openPage(path, nothing);
        await page.click(press);
        assert.equal(overlaysOf(page).length, 1, `${title} opens`);
        await page.click('Close');
        assert.equal(overlaysOf(page).length, 0);
        assert.ok(!page.text().includes('Leave without saving?'));
    });
}
