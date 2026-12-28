/*
 * The cells for a code from a telephone belong to that code alone; every other number and mark is typed whole.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import '../../testing/openPage.mjs'; // reads a .vue file, and gives it what it looks for in a browser

const { createSSRApp, h } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const { createI18n } = await import('vue-i18n');
const FormFields = (await import('./FormFields.vue')).default;

const drawn = (field, value) => {
    const app = createSSRApp({ render: () => h(FormFields, { fields: [{ key: 'it', label: 'It', ...field }], modelValue: { it: value } }) });
    app.use(createI18n({ legacy: false, locale: 'en', missingWarn: false, fallbackWarn: false, messages: { en: {} } }));
    return renderToString(app);
};

test('a barcode and the mark of an item stand whole in one box', async () => {
    const barcode = await drawn({ type: 'code' }, '6291041500213');
    assert.match(barcode, /value="6291041500213"/);
    assert.doesNotMatch(barcode, /code__cell/);
    assert.match(await drawn({ type: 'code' }, 'A-1'), /value="A-1"/);
});

test('a code that holds once has a cell for each digit', async () => {
    const once = await drawn({ type: 'code', oneTime: true }, '123456');
    assert.equal(once.match(/class="code__cell[ "]/g).length, 6);
    assert.match(once, /autocomplete="one-time-code"/);
});
