/* What somebody typed in a dialog is not thrown away by a slip, nor by a way out without a question. */
import test from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';

const nothing = { otherwise: { data: [], meta: { total: 0, current_page: 1, last_page: 1, per_page: 25 } } };
const overlayOf = (page) => page.all('div').find((piece) => String(piece.props.class ?? '').split(' ').includes('overlay'));

/** Opens a form, with something typed in it or not, and hears what is asked. */
async function opened(typed) {
    const page = await openPage('/targets', nothing);
    await page.click('Set a target');
    const asked = [];
    let says = false;
    globalThis.confirm = (words) => { asked.push(words); return says; };

    if (typed) {
        const box = overlayOf(page).all('input').find((one) => [undefined, 'text', 'number'].includes(one.props.type));
        Object.assign(box, { value: '12345', _value: '12345' });
        await page.fire(box, 'input');
    }

    return {
        page,
        asked,
        answer: (yes) => { says = yes; },
        isOpen: () => overlayOf(page) !== undefined,
        beside: () => page.fire(overlayOf(page), 'click'),
        close: () => page.click('Close'),
    };
}

test('a press beside a form that holds something leaves it where it is', async () => {
    const form = await opened(true);
    await form.beside();
    assert.ok(form.isOpen());
    assert.deepEqual(form.asked, []);
    form.page.close();
});

test('closing a form that holds something asks first, and goes only when told to', async () => {
    const form = await opened(true);
    await form.close();
    assert.equal(form.asked.length, 1);
    assert.ok(form.isOpen());
    form.answer(true);
    await form.close();
    assert.ok(!form.isOpen());
    form.page.close();
});

test('a form nobody has written in goes at once', async () => {
    for (const way of ['beside', 'close']) {
        const form = await opened(false);
        await form[way]();
        assert.ok(!form.isOpen());
        assert.deepEqual(form.asked, []);
        form.page.close();
    }
});
