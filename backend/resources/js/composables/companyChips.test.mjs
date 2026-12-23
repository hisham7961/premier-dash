/*
 * The company label: the colour it is drawn in, and whether it is drawn at all.
 *
 * Note 6 is one sentence of the owner's — put a label with the company's name, in the colour I
 * already chose, on the records — and two things in it can go quietly wrong.
 *
 * The first is contrast. `companies.accent_color` is any `#rrggbb` the owner likes, and there
 * are two themes and three card surfaces for it to land on. Painting the name in the raw
 * accent would have shipped #fde047 at 1.3:1 on a white card: a label the owner chose a colour
 * for and then could not read. So the derivation measures, and so does this file — with its
 * own luminance arithmetic rather than the module's, the way `lib/contrast.test.mjs` does, so
 * that a wrong formula cannot agree with itself on both sides.
 *
 * The second is noise. A chip on every row of a list that covers one company is the same word
 * fifty times. The rule for when a chip appears is one function precisely so that it can be
 * held here rather than re-read out of fifteen templates.
 *
 * There is no DOM — the web suite is `node --test` — so the pure functions are called directly
 * and the components are checked for calling them, which is the half that unit tests of the
 * functions can never catch: a correct rule that nothing is wired to.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

/*
 * `stores/filters.js`, reached through this module, reads the address bar and the session
 * store as it loads. Nothing here creates a store, but the globals are set before the import
 * all the same: a test that only passes because of what it did not touch is not a test.
 */
globalThis.window = { location: { search: '' } };
globalThis.sessionStorage = {
    _v: null,
    getItem() { return this._v; },
    setItem(_key, value) { this._v = value; },
};

const {
    CHIP_SURFACES,
    CHIP_TINT,
    FALLBACK_ACCENTS,
    companyAccent,
    companyChipColours,
    companyChipStyle,
    companyChipsVisible,
    scopeSummary,
} = await import('./companyChips.js');

const HERE = dirname(fileURLToPath(import.meta.url));
const JS = join(HERE, '..');
const CSS = readFileSync(join(JS, '..', 'css', 'app.css'), 'utf8');
const CHIP = readFileSync(join(JS, 'components', 'CompanyChip.vue'), 'utf8');
const SCOPE_PILL = readFileSync(join(JS, 'components', 'ScopePill.vue'), 'utf8');
const PAGE_HEADER = readFileSync(join(JS, 'components', 'PageHeader.vue'), 'utf8');
const SHEET = readFileSync(join(JS, 'components', 'DateFilterSheet.vue'), 'utf8');

/* ------------------------------------------------------------------ *
 * This file's own colour arithmetic, deliberately not the module's.
 * ------------------------------------------------------------------ */

function channels(hex) {
    const clean = hex.replace('#', '');
    assert.equal(clean.length, 6, `${hex} is not a six-digit hex colour`);
    return [0, 2, 4].map((at) => parseInt(clean.slice(at, at + 2), 16));
}

/** WCAG 2.1 relative luminance, as `lib/contrast.test.mjs` computes it. */
function luminance(hex) {
    const linear = channels(hex)
        .map((value) => value / 255)
        .map((unit) => (unit <= 0.03928 ? unit / 12.92 : ((unit + 0.055) / 1.055) ** 2.4));

    return 0.2126 * linear[0] + 0.7152 * linear[1] + 0.0722 * linear[2];
}

function ratio(foreground, background) {
    const a = luminance(foreground);
    const b = luminance(background);
    const [hi, lo] = a > b ? [a, b] : [b, a];

    return (hi + 0.05) / (lo + 0.05);
}

/** `color-mix(in srgb, <ink> <share>, <surface>)`, which is what the stylesheet asks for. */
function mixed(surface, ink, share) {
    const a = channels(surface);
    const b = channels(ink);

    return `#${a
        .map((value, index) => Math.round(value + (b[index] - value) * share))
        .map((value) => value.toString(16).padStart(2, '0'))
        .join('')}`;
}

/** The custom properties declared in one block of `app.css`, by selector. */
function palette(selector) {
    const start = CSS.indexOf(selector);
    assert.notEqual(start, -1, `${selector} is not in app.css`);
    const open = CSS.indexOf('{', start);
    const body = CSS.slice(open, CSS.indexOf('\n}', open));
    const out = {};
    for (const [, name, value] of body.matchAll(/(--[a-z0-9-]+):\s*([^;]+);/g)) out[name] = value.trim();

    return out;
}

/*
 * The accents the derivation has to survive. Three owner-plausible brand colours, the two
 * extremes, the two theme surfaces themselves — an owner who picks the exact colour of the card
 * is the case where a chip disappears entirely — a pale pastel and a near-black navy, plus
 * every fallback in the palette.
 */
const ACCENTS = [
    '#1d4ed8', '#16a34a', '#ef4444',
    '#ffffff', '#000000',
    '#f1f5f9', '#111a2e',
    '#fde047', '#0f172a',
    ...FALLBACK_ACCENTS,
];

test('the surfaces the ink is measured against are the stylesheet\'s own', () => {
    /*
     * The module cannot read the stylesheet — it runs before any CSS is parsed in the browser,
     * and there is no document in this runner — so the values are copied, and a copy drifts.
     * A drift here is silent: the chips keep rendering, in colours measured against a card
     * colour the app no longer has.
     */
    const tokens = { light: palette(':root {'), dark: palette(":root[data-theme='dark'] {") };

    for (const [theme, declared] of Object.entries(tokens)) {
        const surfaces = ['--surface', '--surface-raised', '--surface-sunken']
            .map((token) => declared[token])
            .filter(Boolean);

        assert.equal(surfaces.length, 3, `${theme} does not declare all three card surfaces`);
        assert.deepEqual(
            [...new Set(surfaces)].sort(),
            [...CHIP_SURFACES[theme]].sort(),
            `the ${theme} chip surfaces no longer match app.css`,
        );
    }
});

test('the tint the ink was measured against is the tint the chip draws', () => {
    // The derivation measures each candidate against the background that candidate produces at
    // `CHIP_TINT`. If the stylesheet mixes a different share, every ratio proved below is a
    // ratio of a pair that never renders.
    const shares = [...CHIP.matchAll(/color-mix\(in srgb, var\(--company-ink-[a-z]+\) (\d+)%, var\(--surface\)\)/g)]
        .map(([, percent]) => Number(percent));

    assert.equal(shares.length, 2, 'the chip no longer mixes one background per theme');
    assert.deepEqual([...new Set(shares)], [Math.round(CHIP_TINT * 100)]);
});

test('every accent an owner can pick is readable in both themes, on every card surface', () => {
    const failures = [];

    for (const accent of ACCENTS) {
        const { inkLight, inkDark } = companyChipColours(accent);

        for (const [theme, ink] of [['light', inkLight], ['dark', inkDark]]) {
            for (const surface of CHIP_SURFACES[theme]) {
                const background = mixed(surface, ink, CHIP_TINT);
                const measured = ratio(ink, background);

                if (measured < 4.5) {
                    failures.push(`${accent} → ${ink} on ${background} (${theme}) is ${measured.toFixed(2)}:1`);
                }
            }
        }
    }

    assert.deepEqual(failures, [], 'these chips print their company name below 4.5:1');
});

test('an accent that is already readable is used exactly as the owner chose it', () => {
    // The search starts at the accent itself and stops at the first candidate that passes, so
    // a well-chosen colour is not darkened "for safety". The owner said "I picked a colour for
    // the company — make the label that colour", and this is the half of that promise the
    // derivation can keep without qualification.
    assert.equal(companyChipColours('#1d4ed8').inkLight, '#1d4ed8');
    assert.equal(companyChipColours('#06b6d4').inkDark, '#06b6d4');
});

test('an accent that is not readable is moved, and keeps its hue while it is', () => {
    // #fde047 is 1.26:1 on a white card. Darkened towards black the channels keep their
    // ratios, so it is still recognisably the same yellow rather than a generic grey.
    const { inkLight } = companyChipColours('#fde047');

    assert.notEqual(inkLight, '#fde047', 'a 1.26:1 label would have shipped');

    const [r, g, b] = channels(inkLight);
    assert.ok(r > b && g > b, `${inkLight} is no longer a yellow`);
    assert.ok(ratio(inkLight, mixed('#ffffff', inkLight, CHIP_TINT)) >= 4.5);
});

test('the derivation is deterministic', () => {
    // The same company must be the same colour on every page and on every load: the whole
    // value of the mark is that the owner learns it. Nothing here may depend on order, on a
    // counter or on the clock.
    for (const accent of ACCENTS) {
        assert.deepEqual(companyChipColours(accent), companyChipColours(accent));
    }
});

test('a company with no colour still gets one, and always the same one', () => {
    const company = { id: 12, name: 'Anything', accent_color: null };

    assert.ok(FALLBACK_ACCENTS.includes(companyAccent(company)));
    assert.equal(companyAccent(company), companyAccent({ id: 12, name: 'Renamed' }),
        'the id is the seed, so the owner renaming a company does not change its colour');
});

test('the fallback is taken from the id, and from the name only when there is no id', () => {
    /*
     * The id governs where there is one: it is the only thing about a company that the owner
     * cannot change, and a colour that moved when they renamed a company would undo the
     * learning the mark exists for. The name is the seed for a caller that holds a name and no
     * id, and it is a seed and not a tiebreak — a company with an id is coloured identically
     * whatever it is called.
     */
    assert.equal(companyAccent({ id: 5, name: 'Nahda Trading' }), companyAccent({ id: 5, name: 'Renamed' }));
    assert.equal(companyAccent({ name: 'Nahda Trading' }), companyAccent({ name: 'Nahda Trading' }));
    assert.notEqual(
        companyAccent({ name: 'Nahda Trading' }),
        companyAccent({ id: 5, name: 'Nahda Trading' }),
        'the name was used as the seed even though an id was given',
    );
});

test('uncoloured companies are told apart, not all given one colour', () => {
    // Four uncoloured companies landing on one colour would leave the owner exactly where note
    // 6 found him. This is not a promise of no collisions — eight colours and a hash cannot
    // make one — only that the common small cases spread.
    const colours = new Set([1, 2, 3, 4, 5].map((id) => companyAccent({ id })));

    assert.ok(colours.size >= 4, `five companies took ${colours.size} colours`);
});

test('a stored value that is not a colour is treated as no colour', () => {
    // The server validates `#rrggbb`, so this is defence against an older row or a hand-edited
    // one rather than against the current write path. A chip must not render `background:
    // color-mix(in srgb, red; 14%, …)`, which drops the whole declaration.
    for (const broken of ['red', '#abc', 'rgb(1,2,3)', '', '#12345g']) {
        assert.ok(
            FALLBACK_ACCENTS.includes(companyAccent({ id: 3, accent_color: broken })),
            `${broken} was taken for a colour`,
        );
    }

    // And a hex the owner wrote in capitals is the colour they meant.
    assert.equal(companyAccent({ id: 3, accent_color: '#1D4ED8' }), '#1d4ed8');
});

test('the style binding carries one ink per theme and nothing else', () => {
    const style = companyChipStyle({ id: 1, accent_color: '#1d4ed8' });

    assert.deepEqual(Object.keys(style).sort(), ['--company-ink-dark', '--company-ink-light']);
    // A property that is set and never read is how an unmeasured colour gets hung on a border
    // later; `lib/tokens.test.mjs` checks the other direction, that every property read exists.
    for (const property of Object.keys(style)) {
        assert.ok(CHIP.includes(`var(${property})`), `${property} is set and the chip never reads it`);
    }
});

/* ------------------------------------------------------------------ *
 * When a chip earns its place.
 * ------------------------------------------------------------------ */

/** Companies as `auth.companies` holds them; only the id is in play for the rule. */
const granted = (count) => Array.from({ length: count }, (_, index) => ({ id: index + 1 }));

test('a reader granted one company never sees a chip', () => {
    // It would be the same word on every row, and nothing could be told apart by it.
    assert.equal(companyChipsVisible(granted(1), []), false);
    assert.equal(companyChipsVisible(granted(1), [1]), false);
    assert.equal(companyChipsVisible([], []), false, 'the grant has not arrived yet');
    assert.equal(companyChipsVisible(null, null), false);
});

test('rows keep their label until it is known which companies are shown', () => {
    assert.equal(companyChipsVisible(granted(3), []), true);
    assert.equal(companyChipsVisible(granted(2), []), true);
});

test('narrowing to a single company suppresses the chip again', () => {
    assert.equal(companyChipsVisible(granted(3), [2]), false, 'every row would carry the same chip');
    assert.equal(companyChipsVisible(granted(3), [2, 3]), true);
    assert.equal(companyChipsVisible(granted(3), [1, 2, 3]), true);
});

/* ------------------------------------------------------------------ *
 * What the scope pill says.
 * ------------------------------------------------------------------ */

test('the scope pill names all, one, or a count', () => {
    assert.deepEqual(scopeSummary(granted(3), [1, 2, 3]), { kind: 'all', id: null, count: 3 });
    assert.deepEqual(scopeSummary(granted(3), [2]), { kind: 'one', id: 2, count: 1 });
    assert.deepEqual(scopeSummary(granted(3), [2, 3]), { kind: 'several', id: null, count: 2 });
});

test('a selection that is not known yet is not called every company', () => {
    assert.deepEqual(scopeSummary(granted(3), []), { kind: 'none', id: null, count: 0 });
    assert.match(SCOPE_PILL, /scope\.kind === 'none'">\{\{ t\('filters\.companies'\) \}\}/);
});

test('a selection is not "all" of a grant that has not arrived', () => {
    /*
     * A selection stands while `auth.companies` is still empty between a reload and the first
     * `/auth/me`, and it is not "all" of nothing.
     */
    assert.deepEqual(scopeSummary([], [7]), { kind: 'one', id: 7, count: 1 });
    assert.deepEqual(scopeSummary([], [7, 8]), { kind: 'several', id: null, count: 2 });
});

/* ------------------------------------------------------------------ *
 * The wiring. Correct rules that nothing calls are the other half of this.
 * ------------------------------------------------------------------ */

test('the chip always prints the company name', () => {
    // Colour is reinforcement and never the signal: a colour-blind reader, a monochrome print
    // and a chip whose accent had to be moved a long way all have to read the same.
    assert.match(CHIP, /<bdi class="company__name">\{\{ name \}\}<\/bdi>/);
    assert.match(CHIP, /v-if="name"/, 'a company that cannot be named draws nothing at all');
});

test('the chip keeps a name written in the other script the right way round', () => {
    // The `DateRangePill` precedent: an Arabic name inside a Latin table, or the reverse, has
    // its trailing punctuation moved to the other end without this.
    assert.match(CHIP, /unicode-bidi: isolate/);
});

test('the scope pill opens the sheet on the companies, not on the period', () => {
    assert.match(SCOPE_PILL, /<DateFilterSheet :open="open" section="companies"/);
    assert.match(SCOPE_PILL, /scopeSummary\(auth\.companies, filters\.companies\)/);
    assert.match(SCOPE_PILL, /<CompanyChip v-if="namedOne"/, 'one company carries its colour');
    // And when that one company cannot be named, the pill counts rather than emptying itself.
    assert.match(SCOPE_PILL, /scope\.value\.kind === 'one' && auth\.companies\.some/);
});

test('the scope pill draws nothing where it would say something untrue', () => {
    // One company is no choice; an administration screen has no figures for the pill to
    // describe, and "All companies" beside "Users" reads as a filter on the list below it.
    assert.match(SCOPE_PILL, /auth\.companies\.length > 1/);
    assert.match(SCOPE_PILL, /startsWith\('\/admin'\)/);
    assert.match(SCOPE_PILL, /v-if="shown"/);
});

test('the page header carries the scope pill on every page, not only the ranged ones', () => {
    /*
     * Note 1's "the right to change which companies are shown from anywhere, not only on the
     * home page". A record list has no period and therefore no `showRange`, and its rows are
     * exactly the ones whose company the owner could not tell — so a scope control gated on
     * `showRange` would be absent from the screens that needed it most.
     *
     * It is there unless a page says that the companies chosen do not decide what it shows, and
     * only the pages of a group say so: a group is made of the companies named in it.
     */
    assert.match(PAGE_HEADER, /<ScopePill v-if="showScope" \/>/);
    assert.match(PAGE_HEADER, /showScope: \{ type: Boolean, default: true \}/);
    assert.doesNotMatch(PAGE_HEADER, /<ScopePill v-if="showRange"/);

    const without = ['components', 'pages'].flatMap((folder) => readdirSync(join(JS, folder), { recursive: true })
        .filter((name) => name.endsWith('.vue') && /show-scope=|:showScope=/.test(readFileSync(join(JS, folder, name), 'utf8')))
        .map((name) => `${folder}/${name}`));
    assert.deepEqual(without.filter((name) => !/^(components|pages)\/consolidation\//.test(name)), []);
    assert.ok(without.length > 0);
    assert.match(PAGE_HEADER, /<DateRangePill v-if="showRange"/, 'the date pill keeps its contract');
});

test('the sheet takes the section it should open on, and reveals it', () => {
    assert.match(SHEET, /section: \{ type: String, default: 'range' \}/);
    assert.match(SHEET, /if \(props\.section === 'companies'\) revealCompanies\(\);/);
    assert.match(SHEET, /ref="companySection"/, 'the section it scrolls to is the companies one');
    // A frame, not a tick: `UiModal` focuses the dialog panel one tick after it opens, and
    // anything queued in that same flush is undone by it.
    assert.match(SHEET, /requestAnimationFrame\(/);
});
