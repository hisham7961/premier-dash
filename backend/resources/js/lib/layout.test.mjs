/*
 * Four rules in the stylesheet that were each written after something was measured and found
 * wrong. None of them is visible in a screenshot taken at the wrong size, which is why they
 * are read out of the real stylesheet here rather than trusted to a later look.
 *
 *  - A chart's hidden text equivalent is a `<table>`, and a table takes its width from its
 *    content whatever `width` says. At 390px every charted page was 392px wide: a horizontal
 *    scrollbar on a phone with nothing to scroll to.
 *  - `transform-origin` takes no logical keyword. `inline-start` is not invalid-looking, it
 *    is silently discarded, and the recording meter grew outward from its middle for a day
 *    before anyone measured the computed value.
 *  - Arabic is never uppercased and never letter-spaced, whatever the Latin token does.
 *  - `clip: rect(0,0,0,0)` is deprecated; `clip-path` is what holds hidden content hidden.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const css = readFileSync(new URL('../../css/app.css', import.meta.url), 'utf8');

/** The declarations of one rule, as a single string. */
function rule(selector) {
    const at = css.indexOf(`${selector} {`);
    assert.notEqual(at, -1, `${selector} is not in app.css`);
    return css.slice(css.indexOf('{', at), css.indexOf('\n}', at));
}

test('a chart\'s hidden table cannot widen the page it is on', () => {
    // `width: 1px` is a minimum for a table and nothing more. Fixed layout is what binds it.
    assert.match(rule('table.sr-only'), /table-layout:\s*fixed/);
    assert.match(rule('.sr-only'), /position:\s*absolute/);
    assert.match(rule('.sr-only'), /overflow:\s*hidden/);
});

test('hidden content is hidden by the property that still works', () => {
    assert.match(rule('.sr-only'), /clip-path:\s*inset\(50%\)/);
});

test('no logical keyword is given to transform-origin', () => {
    // It is not an error the browser reports. It computes to the centre, silently.
    for (const bad of ['inline-start', 'inline-end', 'block-start', 'block-end']) {
        assert.ok(
            !new RegExp(`transform-origin:[^;]*${bad}`).test(css),
            `transform-origin is given ${bad}, which browsers discard`,
        );
    }
});

test('the one figure a screen is about can give way to the screen', () => {
    // A three-decimal currency in the billions is 443px at a fixed 40px, on a 390px phone.
    assert.match(rule('.t-display'), /font-size:\s*clamp\(/);
});

test('a table becomes a list of cards on a phone', () => {
    // Read out of the component, because the rules live in its own scoped block. Without the
    // labels the cards are a column of unexplained values; without the display switch the
    // table stays a table and a seven-column row is a sideways scroll on a 390px screen.
    const table = readFileSync(new URL('../components/DataTable.vue', import.meta.url), 'utf8');
    assert.match(table, /:data-label="column\.label"/);
    const narrow = table.slice(table.indexOf('@media (max-width: 640px)'));
    assert.notEqual(narrow.length, 0, 'DataTable.vue has no phone breakpoint');
    assert.match(narrow, /\.table td::before\s*\{[^}]*content:\s*attr\(data-label\)/);
    assert.match(narrow, /\.table,[\s\S]{0,120}display:\s*block/);

    // The label must not inherit the reference column's monospace face. A monospace font has
    // no Arabic cursive, and the first render of these cards read "ا لـفا تورة" — the joins
    // broken, the letters pushed apart — where it should read "الفاتورة".
    assert.match(narrow, /\.table td::before\s*\{[^}]*font-family:\s*var\(--font-sans\)/);
    assert.match(narrow, /html\[lang\^='ar'\] \.table td::before\s*\{[^}]*var\(--font-arabic\)/);
});

test('Arabic is never uppercased and never letter-spaced', () => {
    const arabic = rule("html[lang^='ar'] .t-overline");
    assert.match(arabic, /text-transform:\s*none/);
    assert.match(arabic, /letter-spacing:\s*0/);
});

test('a filter that is sitting on its default still says so', () => {
    // No reporting-currency override is the normal state, and null matches no <option>, so
    // the select drew as an empty box under its label — a control that reads as a value the
    // page failed to load. The placeholder names the default rather than leaving the gap.
    const sheet = readFileSync(
        new URL('../components/DateFilterSheet.vue', import.meta.url),
        'utf8',
    );
    const select = sheet.slice(sheet.indexOf('id="range-currency"'));
    assert.match(select.slice(0, 400), /:placeholder="t\('filters\.currencyDefault'/);
    assert.match(select.slice(0, 400), /code: auth\.reportingCurrency/);
});
