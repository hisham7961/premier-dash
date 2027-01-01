/*
 * The cells for a code from a telephone belong to that code alone; every other number and mark is typed whole.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../../testing/openPage.mjs'; // reads a .vue file, and gives it what it looks for in a browser

const { createSSRApp, h } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const FormFields = (await import('./FormFields.vue')).default;

const drawn = (field, value) => renderToString(createSSRApp({ render: () => h(FormFields, { fields: [{ key: 'it', label: 'It', ...field }], modelValue: { it: value } }) }));

test('a barcode and the mark of an item stand whole in one box', async () => {
    const barcode = await drawn({ type: 'code' }, '6291041500213');
    assert.match(barcode, /value="6291041500213"/);
    assert.doesNotMatch(barcode, /code__cell/);
    assert.match(await drawn({ type: 'code' }, 'A-1'), /value="A-1"/);
});

test('a record that stands in a form without its name is told as one, and not by its number alone', async () => {
    const search = async () => [];
    assert.match(await drawn({ type: 'pick', search, options: [{ value: 1911, label: null }] }, 1911), /مسجل برقم 1911، واسمه غير معروف/);
    const named = await drawn({ type: 'pick', search, options: [{ value: 1911, label: 'Cedarline' }] }, 1911);
    assert.match(named, />Cedarline</);
    assert.doesNotMatch(named, /1911/);
});

test('a code that holds once has a cell for each digit', async () => {
    const once = await drawn({ type: 'code', oneTime: true }, '123456');
    assert.equal(once.match(/class="code__cell[ "]/g).length, 6);
    assert.match(once, /autocomplete="one-time-code"/);
});
