/*
 * One way of writing a figure (components/ui/FigureText.vue): the decimal the server sent, letter for letter, with its places
 * after the point set apart, its currency beside it, and the way from an old value to a new one drawn but never told.
 */
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import '../testing/openPage.mjs';

const { createSSRApp, effectScope, h, nextTick, ref } = await import('vue');
const { renderToString } = await import('vue/server-renderer');
const { i18nPlugin, setLocale } = await import('../i18n/index.js');
const { default: FigureText } = await import('./ui/FigureText.vue');
const { useRunningFigure } = await import('../composables/useRunningFigure.js');

const drawn = async (props, locale = 'en') => {
    const app = createSSRApp({ render: () => h(FigureText, props) }).use(i18nPlugin);
    setLocale(locale, true);

    return (await renderToString(app)).replace(/<!--.*?-->/gs, '');
};
const words = (html) => html.replace(/<[^>]*>/g, '').replace(/[\u2060\u2066-\u2069]/g, '').trim();

test('an amount reads as it was sent, with its currency after it, in both languages', async () => {
    const dinars = { metric: { state: 'ok', value: '-1234567.500', currency: 'KWD', decimals: 3 } };

    assert.equal(words(await drawn(dinars)), '−1,234,567.500 KWD');
    assert.equal(words(await drawn(dinars, 'ar')), '−1,234,567.500 KWD');
    assert.equal(words(await drawn({ ...dinars, showCurrency: false })), '−1,234,567.500');
    assert.equal(words(await drawn({ value: '99999999999999.995', decimals: 3 })), '99,999,999,999,999.995', 'no digit is lost to a binary number');
    assert.equal(words(await drawn({ metric: { state: 'ok', value: '12.5' }, kind: 'percent', signed: true })), '+12.50%');
    assert.equal(words(await drawn({ metric: { state: 'ok', value: '3269.000000' }, kind: 'quantity' })), '3,269');
});

test('what follows the point stands apart from what precedes it, and what a row lacks is kept free and told to nobody', async () => {
    const html = await drawn({ value: '1234.50', currency: 'AED' });

    assert.match(html, /1,234<span class="fig__after">\.50<\/span>/);
    assert.match(await drawn({ value: '0.0846', currency: 'USD', decimals: 4 }), /0<span class="fig__after fig__after--told">\.0846<\/span>/, 'of less than one nothing after the point is quiet');
    assert.match(await drawn({ value: '0.00', currency: 'USD' }), /0<span class="fig__after">\.00<\/span>/);
    assert.match(html, /class="fig__free" data-free="0" aria-hidden="true"/);
    assert.match(html, /class="fig__code"[^>]*>\s*AED</);
    assert.match(await drawn({ value: '1500', currency: 'JPY', decimals: 0 }), /data-free="\.000"/);
    assert.doesNotMatch(await drawn({ value: '1234.500', currency: 'KWD' }), /fig__free/);
});

test('only the run of digits is isolated, and the block follows the page', () => {
    const style = readFileSync(new URL('./ui/FigureText.vue', import.meta.url), 'utf8').split('<style')[1];

    assert.doesNotMatch(style, /unicode-bidi|direction: ltr/, 'the run has `num`, and nothing round it has a direction outside of a column');
    assert.match(style, /:is\(td, \.figure-column\) \.fig \{\s+direction: rtl;/, 'in a column the points stand under each other in both languages');
});

test('nothing known is said in words and never as nought', async () => {
    assert.equal(words(await drawn({ metric: { state: 'unavailable', value: null, reason: 'x' } })), 'Not available');
    assert.equal(words(await drawn({ metric: null, value: null }, 'ar')), 'غير متاح');
    assert.match(words(await drawn({ metric: { state: 'range', low: '10.000', high: '20.000', currency: 'KWD', decimals: 3, value: null } })), /10\.000 KWD.*20\.000 KWD/);
});

test('a figure runs from the value that stood there, and from nothing it does not run', async () => {
    const frames = [];
    const before = [globalThis.requestAnimationFrame, globalThis.matchMedia];
    globalThis.requestAnimationFrame = (then) => frames.push(then);
    let still = false;
    globalThis.matchMedia = () => ({ matches: still });
    const frame = (time) => frames.splice(0).forEach((then) => then(time));

    const value = ref(null);
    const kin = ref('money KWD');
    const scope = effectScope();
    const running = scope.run(() => useRunningFigure(() => value.value, () => kin.value));
    const becomes = async (to) => { value.value = to; await nextTick(); };

    try {
        await becomes('100.000');
        assert.deepEqual([running.value, frames.length], [null, 0], 'where nothing stood the figure is simply there');

        await becomes('200.000');
        frame(0);
        frame(120);
        assert.ok(Number(running.value) > 100 && Number(running.value) < 200);
        assert.match(running.value, /^\d+\.\d{3}$/, 'with the places the figure has');
        frame(240);
        assert.equal(running.value, null, 'it stands on what the server sent');

        value.value = '300.00';
        kin.value = 'money AED';
        await nextTick();
        assert.deepEqual([running.value, frames.length], [null, 0], 'between two currencies there is no way');

        still = true;
        await becomes('400.00');
        assert.deepEqual([running.value, frames.length], [null, 0], 'and none for a reader who asked for stillness');
    } finally {
        scope.stop();
        [globalThis.requestAnimationFrame, globalThis.matchMedia] = before;
    }
});
