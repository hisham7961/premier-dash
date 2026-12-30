/*
 * Four rules in the stylesheet that were each written after something was measured and found
 * wrong. None of them is visible in a screenshot taken at the wrong size, which is why they
 * are read out of the real stylesheet here rather than trusted to a later look.
 *
 *  - A chart's hidden text equivalent is a `<table>`, and a table takes its size from its
 *    content whatever `width` and `height` say. A long caption made a phone's page 95px wider
 *    than the phone, and the rows of a chart at the foot of a page added blank space below it.
 *  - `transform-origin` takes no logical keyword. `inline-start` is not invalid-looking, it
 *    is silently discarded, and the recording meter grew outward from its middle for a day
 *    before anyone measured the computed value.
 *  - Arabic is never uppercased and never letter-spaced, whatever the Latin token does.
 *  - `clip: rect(0,0,0,0)` is deprecated; `clip-path` is what holds hidden content hidden.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { asksOf } from '../testing/pages.mjs';
import { readdirSync, readFileSync } from 'node:fs';

const css = readFileSync(new URL('../../css/app.css', import.meta.url), 'utf8');

/** The declarations of one rule, as a single string. */
function rule(selector) {
    const at = css.indexOf(`${selector} {`);
    assert.notEqual(at, -1, `${selector} is not in app.css`);
    return css.slice(css.indexOf('{', at), css.indexOf('\n}', at));
}

test('a chart\'s hidden table cannot change the size of the page it is on', () => {
    assert.match(rule('.sr-only'), /position:\s*absolute/);
    assert.match(rule('.sr-only'), /overflow:\s*hidden/);

    // A box obeys those and a table does not, so it is a box around the table that is hidden.
    const components = new URL('../components/', import.meta.url);
    const bare = readdirSync(components, { recursive: true })
        .filter((name) => name.endsWith('.vue'))
        .filter((name) => /<table[^>]*sr-only/.test(readFileSync(new URL(name, components), 'utf8')));
    assert.deepEqual(bare, []);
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
    // One face is written for both languages, and the Arabic letters of it are Arabic ones.
    assert.match(css, /--font-sans:\s*var\(--face\)/);
    assert.match(readFileSync(new URL('../../css/tokens.css', import.meta.url), 'utf8'), /--face:[^;]*'Alexandria'/);
});

test('nothing is set in capitals and no letters are spaced, in either language', () => {
    assert.doesNotMatch(css, /text-transform:\s*(uppercase|capitalize)|letter-spacing:/);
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
    /*
     * V4 §3 moved the screen into the Legal & Compliance Center. The assertion follows it
     * rather than being relaxed, and gains the part §3 actually requires: the old deep link
     * still arrives.
     *
     * It asks for what its answer asks for: finance, tax in finance, and the permission to see
     * tax registrations and settings, which the owner has made one of its own. A reader without
     * one of the three would open a page that can only refuse. The server's half is held by
     * `LegalBoundaryTest::the_migrated_tax_routes_keep_their_own_gate`.
     */
    assert.match(router, /path: '\/legal\/tax',\s*name: 'legal\.tax',[^}]*TaxPage\.vue'\)/s);
    assert.deepEqual([...asksOf('legal.tax')].sort(), ['finance.view', 'finance.view_tax', 'tax.view_registrations']);

    /*
     * §3: "migrate navigation/deep links with compatibility redirects rather than removing
     * existing tax functionality". A saved bookmark, a link in an old email and the browser
     * history all still arrive — which is the whole difference between a migration and a move.
     */
    assert.match(router, /path: '\/admin\/tax', redirect: \{ name: 'legal\.tax' \}/);

    /*
     * And the sidebar has precisely one legal destination, which is §3's first sentence. The
     * tax entry is gone from the administration group because it is reached from inside the
     * center now; a second legal link in the sidebar is the thing §3 forbids by name.
     */
    const nav = readFileSync(new URL('./menu.js', import.meta.url), 'utf8');
    assert.ok(!nav.includes("to: '/admin/tax'"), 'the administration group still links to the tax screen');
    assert.match(nav, /to: '\/legal', label: t\('nav\.legal'\)/);
    assert.deepEqual(asksOf('legal.overview'), ['legal.view']);
    assert.equal(
        (nav.match(/to: '\/legal/g) ?? []).length,
        1,
        '§3 requires precisely one main navigation destination for legal functions',
    );

    /*
     * The center's own strip is where the tax module is reached. It names the address and no
     * permission: whose the page is comes from the server's table for the strip and the router alike.
     */
    const modules = readFileSync(new URL('../lib/legalModules.js', import.meta.url), 'utf8');
    assert.match(modules, /to: '\/legal\/tax'/);
    assert.ok(!modules.includes('permission:'), 'the strip would ask for something else than the page');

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

    const page = readFileSync(new URL('../pages/legal/TaxPage.vue', import.meta.url), 'utf8');
    for (const call of ['taxApi.settings()', 'taxApi.consistency(', 'taxApi.updateSettings(', 'taxApi.assignCategory(']) {
        assert.ok(page.includes(call), `TaxPage.vue does not call ${call}`);
    }
});

test('a weekday bar is sized against its own track, not against its labels', () => {
    /*
     * The length of a bar is a share of what encloses it. Where that also holds the name and the figure, what they take
     * is lost to the bar and the longest shares come out alike, which is the one thing this drawing is there to tell
     * apart. So the shares of the weekdays are drawn by `Bars`, where a track is a column of its own that holds nothing
     * but the bar, and one grid lays all rows out: the same share is the same length in each of them.
     */
    const source = (file) => readFileSync(new URL(`../components/${file}`, import.meta.url), 'utf8');
    assert.match(source('CalendarHeatmap.vue'), /emit\('week', week\)/, 'the calendar hands nobody the shares it worked out');
    const week = source('WeekShares.vue');
    assert.match(week, /<Bars [^>]*:items="week"/, 'the weekdays are not drawn by Bars');
    assert.doesNotMatch(week.slice(week.indexOf('<style scoped>')), /\.bars__(track|bar|row)[^{]*\{[^}]*(inline-size|width|flex)\b/, 'the page changes the measure of the bars');

    const bars = source('charts/Bars.vue');
    const track = bars.slice(bars.indexOf('class="bars__track"'), bars.indexOf('</span>', bars.indexOf('class="bars__track"')));
    assert.match(track, /class="bars__bar[ "]/, 'the track draws no bar');
    assert.doesNotMatch(track, /bars__(name|figure)|<slot/, 'the track holds more than the bar');

    const scoped = bars.slice(bars.indexOf('<style scoped>'));
    const rule = (selector) => scoped.slice(scoped.indexOf(`\n${selector} {`), scoped.indexOf('}', scoped.indexOf(`\n${selector} {`)));
    assert.match(rule('.bars__track'), /grid-column:\s*track/);
    assert.match(rule('.bars__track'), /position:\s*relative/);
    assert.match(rule('.bars__row'), /grid-template-columns:\s*subgrid/);
    assert.match(scoped, /\.bars__list \{ display: grid; grid-template-columns: [^;]*\[track\] minmax\(0, 1fr\)/);
});

test('a sentence with a figure in it is not forced left to right', () => {
    /*
     * `.num` carries two jobs: lining digits, and `direction: ltr; unicode-bidi: isolate`.
     * The second is right for a bare figure — it keeps a minus sign and a per-cent sign on
     * the correct side of their own digits — and wrong for a sentence. Applied to a
     * translated string it laid the whole sentence out left to right: "صفحة 2 من 7" read
     * "7 من 2 صفحة", with the words reversed and the figures at the wrong end.
     *
     * It was on the pager of five of the most-used tables (deliveries, invoices, orders,
     * payments, stock), on the dashboard's "previous" line, on the target period line, on
     * the Odoo key's expiry and on the session list — Arabic screens only, on the default
     * path, and the hardest bidi error there is for a reader to correct for themselves.
     *
     * `.figures` is the first job alone. This is the scan that would have caught it: a `num`
     * class on an element whose own content is a translated string.
     */
    const offenders = [];

    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at); continue; }
            if (!entry.name.endsWith('.vue')) continue;

            const lines = readFileSync(at, 'utf8').split('\n');
            lines.forEach((line, index) => {
                const classes = /class="([^"]*)"/.exec(line);
                if (!classes || !classes[1].split(/\s+/).includes('num')) return;

                /*
                 * The element's own content, which in this codebase is on the same line or
                 * the two beneath it. A `.num` wrapping a `<MoneyText>` or a sibling `<span
                 * class="num">` holding the figure alone is correct and must not be flagged,
                 * so only an interpolation that calls the translator counts.
                 */
                const body = lines.slice(index, index + 3).join('\n');
                const own = body.slice(classes.index);
                const nested = own.indexOf('<span');
                const inner = nested === -1 ? own : own.slice(0, own.indexOf('<span', own.indexOf('>')));
                // What stands after the element is closed is not in it.
                const tag = /<([\w-]+)[^<]*$/.exec(line.slice(0, classes.index))?.[1];
                const mine = tag && inner.includes(`</${tag}>`) ? inner.slice(0, inner.indexOf(`</${tag}>`)) : inner;

                for (const [, expression] of mine.matchAll(/\{\{(.*?)\}\}/gs)) {
                    if (!/\bt\(|\btn\(/.test(expression)) continue;
                    if (/isolateFigures\(/.test(expression)) continue;
                    offenders.push(`${entry.name}:${index + 1} ${expression.trim().slice(0, 70)}`);
                }
            });
        }
    };

    walk(new URL('../', import.meta.url));

    assert.deepEqual(
        offenders,
        [],
        'use .figures for a sentence and .num for a bare figure; isolate the figure inside it',
    );
});

test('the two roles are two classes, and the sentence one does not set a direction', () => {
    assert.match(rule('.num'), /direction:\s*ltr/);
    assert.match(rule('.num'), /unicode-bidi:\s*isolate/);
    assert.match(rule('.num'), /font-variant-numeric:\s*tabular-nums/);

    const figures = rule('.figures');
    assert.match(figures, /font-variant-numeric:\s*tabular-nums/);
    assert.ok(!/direction:/.test(figures), '.figures forces a direction, which is .num\'s job');
    assert.ok(!/unicode-bidi:/.test(figures), '.figures isolates the whole run, not the figure');
});

test('a numeric column of sentences keeps its digits and loses the override', () => {
    // `DataTable` coupled `numeric` to `.num` unconditionally, so /finance's "average days
    // late" column — which renders "3 days late" — was laid out left to right in Arabic.
    const table = readFileSync(new URL('../components/DataTable.vue', import.meta.url), 'utf8');
    assert.match(table, /num: column\.numeric && !column\.sentence/);
    assert.match(table, /figures: column\.numeric && column\.sentence/);

    const finance = readFileSync(new URL('../pages/FinancePage.vue', import.meta.url), 'utf8');
    for (const key of ['average_days', 'worst_days']) {
        const column = new RegExp(`key: '${key}'[^}]*sentence: true`);
        assert.match(finance, column, `${key} renders a sentence and is not marked as one`);
    }
});

test('no component declares an event nothing binds to', () => {
    /*
     * `DateFilterSheet` declared `applied` and emitted it, and no page bound a handler: the
     * store watchers do the work. Nothing at runtime was affected, and that is the point —
     * the cost is to the next person to read the component, who may reasonably treat the
     * declared event as the contract and wire correct work to a handler never called. This
     * repository has been bitten by the inverse, which is why the rule is worth a guard.
     *
     * Limited to the components in this tree binding to each other: an event declared for a
     * caller outside it would be a false positive, and there are none.
     */
    const declared = new Map();
    const bound = new Set();

    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at); continue; }
            if (!entry.name.endsWith('.vue')) continue;

            const source = readFileSync(at, 'utf8');

            const emits = /defineEmits\(\[([^\]]*)\]\)/.exec(source);
            if (emits) {
                for (const [, name] of emits[1].matchAll(/'([a-z][a-zA-Z-]*)'/g)) {
                    declared.set(`${entry.name}:${name}`, name);
                }
            }

            // `@thing="..."` and its `v-on:` spelling, anywhere in any template.
            for (const [, name] of source.matchAll(/(?:@|v-on:)([a-z][a-zA-Z-]*)\s*=/g)) bound.add(name);
        }
    };

    walk(new URL('../', import.meta.url));

    // `update:modelValue` and the native events a component re-emits are bound by `v-model`
    // and by the DOM, not by a `@` in this tree.
    const NATIVE = new Set(['click', 'input', 'change', 'submit', 'focus', 'blur', 'keydown', 'close']);

    const orphans = [...declared]
        .filter(([, name]) => !bound.has(name) && !NATIVE.has(name) && !name.startsWith('update:'))
        .map(([where]) => where);

    assert.deepEqual(orphans, [], 'these events are declared and emitted with no consumer');
});

/** Every component of the app: its name, its markup and its own stylesheet without the comments. */
function components(within = '../') {
    const found = [];
    const walk = (dir, under) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const name = `${under}${entry.name}`;
            if (entry.isDirectory()) walk(new URL(`${entry.name}/`, dir), `${name}/`);
            else if (name.endsWith('.vue')) {
                const source = readFileSync(new URL(entry.name, dir), 'utf8');
                const at = source.includes('<style') ? source.indexOf('<style') : source.length;
                found.push({ name, markup: source.slice(0, at), styles: source.slice(at).replace(/\/\*[\s\S]*?\*\//g, '') });
            }
        }
    };
    walk(new URL(within, import.meta.url), '');

    return found;
}

test('no stylesheet is written for one direction only', () => {
    // Arabic is the default here. `margin-left` is a layout that was only ever looked at in English.
    const physical = /(?<![-\w])(?:(?:margin|padding|border)-(?:left|right)(?:-\w+)?\s*:|text-align:\s*(?:left|right)|float:\s*(?:left|right))|^\s*(?:left|right)\s*:/gm;

    // A block of code runs left to right in either language. So do digits, and the side a column of them keeps to is
    // written once, in app.css.
    const deliberate = {};

    const found = components().map(({ name, styles }) => [name, (styles.match(physical) ?? []).length]).filter(([, count]) => count > 0);

    assert.deepEqual(Object.fromEntries(found), deliberate);
    assert.match(readFileSync(new URL('../../css/app.css', import.meta.url), 'utf8'), /--side-of-figures: right;/);
});

test('no page carries the marks of a generated dashboard', () => {
    // premier-ui-excellence, section 2. Never an uppercase or tracked-out label, which Arabic does not
    // have at all, nor a gradient for texture, a card that lifts, or an arrow after a link's words.
    const marks = /text-transform:\s*uppercase|letter-spacing:\s*0?\.(?:0[5-9]|[1-9])|gradient\(|translateY\(-/;

    const found = [...components('../pages/'), ...components('../components/legal/')]
        .filter(({ markup, styles }) => marks.test(styles) || /[→←]\s*<\//.test(markup))
        .map(({ name }) => name);

    assert.deepEqual(found, []);
});

/** Every sheet of styles: those of the whole and the block of each part, without what is only said in them. */
const sheets = [
    ...readdirSync(new URL('../../css/', import.meta.url)).filter((name) => name.endsWith('.css')).map((name) => [name, new URL(`../../css/${name}`, import.meta.url)]),
    ...readdirSync(new URL('../', import.meta.url), { recursive: true }).filter((name) => /\.(vue|css)$/.test(name)).map((name) => [name, new URL(name, new URL('../', import.meta.url))]),
].map(([name, at]) => {
    const text = readFileSync(at, 'utf8');
    return [name, (name.endsWith('.vue') ? [...text.matchAll(/<style[^>]*>([\s\S]*?)<\/style>/g)].map(([, own]) => own).join('\n') : text).replace(/\/\*[\s\S]*?\*\//g, '')];
});

test('a rule about what stands after something says what one of the two is', () => {
    // Between two that have neither a class nor an attribute (`summary:focus ~ *`, `> * + *`) the browser cannot tell whom a rule
    // is about, and styles everything beside it anew whenever something comes or goes, on every page. What is asked in `:has(…)` is
    // about the one that holds the two, and costs nothing beside it.
    const withoutHas = (selector) => {
        const from = selector.indexOf(':has(');
        if (from < 0) return selector;
        let [at, depth] = [from + 5, 1];
        for (; depth > 0 && at < selector.length; at += 1) depth += { '(': 1, ')': -1 }[selector[at]] ?? 0;
        return withoutHas(selector.slice(0, from) + selector.slice(at));
    };
    const nameless = (selector) => {
        const inner = [];
        let own = withoutHas(selector);
        while (/\([^()]*\)/.test(own)) own = own.replace(/\(([^()]*)\)/g, (_, one) => { inner.push(one); return ''; });
        const between = [...own.matchAll(/([^\s>~+,]+)\s*[~+]\s*([^\s>~+,]+)/g)].some(([, left, right]) => !/[.#[]/.test(left) && /^[*:]/.test(right) && !/[.#[]/.test(right));
        return between || inner.some(nameless);
    };
    assert.equal(nameless('details[open] > summary:focus ~ *'), true);
    assert.equal(nameless('.words > :deep(* + *)'), true);
    assert.equal(nameless('.words > :deep(:not(:first-child))'), false);
    assert.equal(nameless('.head--under ~ :not(.note), li + li'), false);
    assert.equal(nameless('.table td:has(> * + *)'), false);
    assert.equal(nameless('summary:has(> :is(b, i) + *) ~ *'), true);

    const found = sheets.flatMap(([name, text]) => [...text.matchAll(/([^{};]+)\{/g)].map(([, selector]) => selector.trim()).filter((selector) => !selector.startsWith('@') && nameless(selector)).map((selector) => `${name}: ${selector}`));
    assert.deepEqual(found, []);
});

test('what has arrived lets its movement go', () => {
    // `backwards` holds the first picture until the movement begins. `both` keeps hold of the last one too, for as long as the page
    // stands, and each part it holds is worked out by itself every time. Water that ran through and is gone is the one that must stay so.
    const stays = /^(river-gone|river-run|river-off|falls-run)\b/;
    const found = sheets.flatMap(([name, text]) => [...text.matchAll(/animation:\s*([^;}]*\b(?:both|forwards)\b[^;}]*)/g)].filter(([, said]) => !stays.test(said)).map(([, said]) => `${name}: ${said}`));
    assert.deepEqual(found, []);
});
