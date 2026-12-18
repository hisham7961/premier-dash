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
import { readdirSync, readFileSync } from 'node:fs';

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

test('no script compares the locale ref to a string, which is always false', () => {
    /*
     * `useI18n()` hands back `locale` as a `computed` ref. Vue unwraps a top-level ref in a
     * template, so `locale === 'ar'` reads correctly there — and in a `<script setup>` block
     * it compares a ref object to a string, which is never equal. The Arabic branch becomes
     * dead code and the reader of the Arabic interface is served the English value.
     *
     * Four pages had it: the stock thresholds page printed its precedence sentence and its
     * brand names in English under an Arabic interface, the users page its role names, the
     * exports page its fallback report names, and the tax settings page its return-line
     * labels — the last of which is how this was found, in a rendered Arabic screenshot.
     */
    const offenders = [];

    /*
     * Two halves, and the first one matters more than it looks.
     *
     * WHERE: a bare `locale` is only wrong where `locale` is a ref. In a template Vue unwraps
     * it; in `lib/analysis.js`, `lib/metric.js` and `core/voice.js` it is a function parameter
     * holding a plain string; in `i18n/index.js` it is a property of a reactive object. All of
     * those compare correctly, and a guard that flagged them would be turned off within a week.
     * So a file is read only where it makes `locale` a ref: a `<script setup>` that destructures
     * it from `useI18n()`, or a module that imports it from the i18n entry.
     *
     * WHAT: any comparison operator, either side, any spacing. The first version of this guard
     * matched `locale === '` and nothing else, so `locale !== 'ar'`, `'ar' === locale` and
     * `locale  ===  'ar'` walked past it. A guard that catches one spelling of a mistake teaches
     * people the other spellings.
     */
    const COMPARISON = new RegExp(
        String.raw`(?<!\.value\s{0,4})\blocale\s*[=!]==?\s*['"\`]`
        + String.raw`|['"\`][a-zA-Z-]{2,5}['"\`]\s*[=!]==?\s*\blocale\b(?!\.value)`,
    );
    const MAKES_A_REF = [
        /\{[^}]*\blocale\b[^}]*\}\s*=\s*useI18n\(\)/,
        /import\s*\{[^}]*\blocale\b[^}]*\}\s*from\s*['"][^'"]*i18n/,
    ];

    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) {
                walk(at);
                continue;
            }

            const vue = entry.name.endsWith('.vue');
            if (!vue && !entry.name.endsWith('.js')) continue;

            const source = readFileSync(at, 'utf8');
            // In a `.vue` file only the script block: a template is Vue's own scope.
            const script = vue ? /<script setup>([\s\S]*?)<\/script>/.exec(source)?.[1] : source;
            if (!script || !MAKES_A_REF.some((p) => p.test(script))) continue;

            script.split('\n').forEach((line, i) => {
                const trimmed = line.trimStart();
                if (trimmed.startsWith('//') || trimmed.startsWith('*')) return;
                if (COMPARISON.test(line)) offenders.push(`${entry.name}:${i + 1} ${trimmed}`);
            });
        }
    };

    // All of resources/js, App.vue and the lib callers included — not two directories of it.
    walk(new URL('../', import.meta.url));

    assert.deepEqual(offenders, [], 'Compare locale.value in a script, not locale.');
});

test('the tax settings screen is reachable: a route, a nav entry, and a label in both languages', () => {
    /*
     * The four `tax.*` routes existed from the day the tax work landed and nothing called
     * them: no page, no route, no entry in the sidebar, and `grep tax backend/resources/js/api/`
     * returned nothing. `tax_category_assignments` therefore had exactly one writer — the
     * controller — and no way for the owner to reach it, so *Tax by return line* could only
     * ever answer `unknown` (TAX-02).
     *
     * A screenshot cannot prove the nav entry: the sidebar's own scroll region ends at the
     * viewport, so a full-page capture of a long page crops the administration group. This
     * reads the source instead.
     */
    const router = readFileSync(new URL('../router.js', import.meta.url), 'utf8');
    assert.match(router, /path: '\/admin\/tax'[^}]*TaxPage\.vue'\)[^}]*permission: 'admin\.manage_settings'/);

    const nav = readFileSync(new URL('../components/SideNav.vue', import.meta.url), 'utf8');
    const admin = nav.slice(nav.indexOf("key: 'admin'"), nav.indexOf("key: 'admin'") + 1400);
    assert.match(admin, /to: '\/admin\/tax'.*permission: 'admin\.manage_settings'/);

    // And the four routes that had no caller now have one.
    const endpoints = readFileSync(new URL('../api/endpoints.js', import.meta.url), 'utf8');
    for (const call of [
        "api.get('/tax/settings')",
        "api.get('/tax/consistency'",
        'api.put(`/tax/settings/${company}`',
        'api.put(`/tax/taxes/${taxId}/category`',
    ]) {
        assert.ok(endpoints.includes(call), `endpoints.js does not call ${call}`);
    }

    const page = readFileSync(new URL('../pages/admin/TaxPage.vue', import.meta.url), 'utf8');
    for (const call of ['taxApi.settings()', 'taxApi.consistency(', 'taxApi.updateSettings(', 'taxApi.assignCategory(']) {
        assert.ok(page.includes(call), `TaxPage.vue does not call ${call}`);
    }
});
