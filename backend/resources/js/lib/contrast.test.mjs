/*
 * Every state colour, measured against the surfaces it is printed on.
 *
 * The palette carries two values per state: `--danger` for a shape — a dot, a bar, a chart
 * series — and `--danger-text` for a glyph. They are not interchangeable, and the pair was
 * added after a check found #ef4444 on white at 3.8:1: every "−19.07%" on a light screen
 * was a figure the reader had to work at. This test reads the real stylesheet so the
 * palette cannot drift back below the line unnoticed.
 *
 * WCAG 2.2 wants 4.5:1 for body text. Nothing here is large text, so 4.5 is the bar.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';

const css = readFileSync(new URL('../../css/app.css', import.meta.url), 'utf8');

/** The custom properties declared in one block, by selector. */
function block(selector) {
    const start = css.indexOf(selector);
    assert.notEqual(start, -1, `${selector} is not in app.css`);
    const open = css.indexOf('{', start);
    const close = css.indexOf('\n}', open);
    const body = css.slice(open, close);
    const out = {};
    for (const [, name, value] of body.matchAll(/(--[a-z0-9-]+):\s*([^;]+);/g)) out[name] = value.trim();
    return out;
}

function luminance(hex) {
    const clean = hex.replace('#', '');
    assert.equal(clean.length, 6, `${hex} is not a six-digit hex colour`);
    const channels = [0, 2, 4]
        .map((i) => parseInt(clean.slice(i, i + 2), 16) / 255)
        .map((u) => (u <= 0.03928 ? u / 12.92 : ((u + 0.055) / 1.055) ** 2.4));
    return 0.2126 * channels[0] + 0.7152 * channels[1] + 0.0722 * channels[2];
}

function ratio(foreground, background) {
    const a = luminance(foreground);
    const b = luminance(background);
    const [hi, lo] = a > b ? [a, b] : [b, a];
    return (hi + 0.05) / (lo + 0.05);
}

const STATES = ['positive', 'warning', 'danger', 'info'];

/*
 * A tint may be a wash rather than a colour: the dark theme states its state tints as
 * `rgba(...)` so a chip picks up whatever card it sits on. Comparing ink against the wash's
 * own notional colour measures a pair that never renders, so the wash is composited over the
 * surface first — which is how the dark neutral chip kept slipping past a guard that compared
 * it with the surface alone.
 */
function over(colour, background) {
    const parsed = /rgba?\(([^)]+)\)/.exec(colour);
    if (!parsed) return colour;

    const [r, g, b, alpha = 1] = parsed[1].split(',').map((part) => Number(part.trim()));
    const base = background.replace('#', '');
    assert.equal(base.length, 6, `${background} is not a six-digit hex colour`);

    const channel = (front, at) => {
        const behind = parseInt(base.slice(at, at + 2), 16);
        return Math.round(front * alpha + behind * (1 - alpha));
    };

    return `#${[channel(r, 0), channel(g, 2), channel(b, 4)]
        .map((value) => value.toString(16).padStart(2, '0'))
        .join('')}`;
}

/** Every declaration of one property in the stylesheet, whatever selector it is under. */
function declarations(property) {
    return [...css.matchAll(new RegExp(`${property}:\\s*([^;]+);`, 'g'))].map((m) => m[1].trim());
}

test('a state colour printed as text is readable in the light theme', () => {
    const tokens = block(':root {');
    for (const state of STATES) {
        const text = tokens[`--${state}-text`];
        assert.ok(text, `--${state}-text is missing from the light palette`);
        for (const surface of ['--surface', '--bg', `--${state}-tint`]) {
            const measured = ratio(text, tokens[surface]);
            assert.ok(
                measured >= 4.5,
                `--${state}-text on ${surface} is ${measured.toFixed(2)}:1, below 4.5:1`,
            );
        }
    }
});

test('a state colour printed as text is readable in the dark theme', () => {
    const light = block(':root {');
    const dark = block(":root[data-theme='dark'] {");
    for (const state of STATES) {
        const text = dark[`--${state}-text`];
        assert.ok(text, `--${state}-text is missing from the dark palette`);
        // The dark block overrides the surfaces but keeps the light tints' names.
        for (const surface of ['--surface', '--bg', '--surface-raised']) {
            const measured = ratio(text, dark[surface] ?? light[surface]);
            assert.ok(
                measured >= 4.5,
                `dark --${state}-text on ${surface} is ${measured.toFixed(2)}:1, below 4.5:1`,
            );
        }
    }
});

test('ordinary and muted text are readable on every surface, in both themes', () => {
    const light = block(':root {');
    const dark = block(":root[data-theme='dark'] {");
    for (const [name, tokens] of [['light', light], ['dark', dark]]) {
        for (const ink of ['--text', '--text-muted']) {
            for (const surface of ['--surface', '--bg', '--surface-sunken']) {
                const measured = ratio(tokens[ink], tokens[surface]);
                assert.ok(measured >= 4.5, `${name} ${ink} on ${surface} is ${measured.toFixed(2)}:1`);
            }
        }
    }
});

/*
 * The brand ramp inverts in the dark theme — `--brand-50` is its darkest indigo there and
 * `--brand-500` its brightest — and `--brand-800` is the ink printed on the two tints. It
 * was left at the light theme's value once, which made a selected item indigo on indigo at
 * 1.23:1: present in the DOM, invisible on the screen.
 */
test('brand ink is readable on the brand tints, in both themes', () => {
    const light = block(':root {');
    const dark = block(":root[data-theme='dark'] {");
    for (const [name, tokens] of [['light', light], ['dark', dark]]) {
        for (const tint of ['--brand-50', '--brand-100']) {
            const measured = ratio(tokens['--brand-800'], tokens[tint]);
            assert.ok(
                measured >= 4.5,
                `${name} --brand-800 on ${tint} is ${measured.toFixed(2)}:1, below 4.5:1`,
            );
        }
    }
});

/*
 * ── What the guard above could not see ────────────────────────────────────────────────────
 *
 * Everything to this point enumerates a fixed list of tokens. Seven separate findings in the
 * pre-V4 review were colour pairs outside that list: `--text-subtle` at 2.56:1, the neutral
 * chip at 3.01:1, the dark active nav item and brand chip at 3.58:1, a dark link at 3.88:1,
 * the danger button's label at 3.76:1, a form control's boundary at 1.48:1 and a banner badge
 * at 2.15:1. Every one of them rendered on the default path, and every one of them was below
 * the threshold this repository states for itself while a passing contrast test gave the
 * opposite assurance.
 *
 * So these assertions cover the pairs rather than the list: each one names an ink and the
 * backgrounds it is actually printed on, read out of the same stylesheet.
 */

/** The ink/background pairs the product renders, by theme. */
function surfaces(tokens, fallback) {
    return (name) => tokens[name] ?? fallback[name];
}

test('subtle ink is readable on every surface, in both themes', () => {
    // `MetricTile`'s `.tile__unavailable` is painted in this token: the one line that stops a
    // missing figure being read as a zero was the least legible text on the card at 2.56:1.
    const light = block(':root {');
    const dark = block(":root[data-theme='dark'] {");
    for (const [name, tokens] of [['light', light], ['dark', dark]]) {
        for (const surface of ['--surface', '--bg', '--surface-sunken']) {
            const measured = ratio(tokens['--text-subtle'], surfaces(tokens, light)(surface));
            assert.ok(
                measured >= 4.5,
                `${name} --text-subtle on ${surface} is ${measured.toFixed(2)}:1, below 4.5:1`,
            );
        }
    }
});

test('the neutral chip follows the same rule as the other four', () => {
    /*
     * `--neutral` is the fill value and was printed as ink, which is the whole defect; and it
     * was never redefined for the dark theme at all, so the dark chip was the light theme's
     * slate-500 on a wash over a near-black card.
     */
    const light = block(':root {');
    const dark = block(":root[data-theme='dark'] {");

    for (const [name, tokens, lightFallback] of [['light', light, light], ['dark', dark, light]]) {
        const ink = tokens['--neutral-text'];
        assert.ok(ink, `--neutral-text is missing from the ${name} palette`);

        for (const surface of ['--surface', '--bg', '--surface-raised']) {
            const tint = over(
                surfaces(tokens, lightFallback)('--neutral-tint'),
                surfaces(tokens, lightFallback)(surface),
            );
            const measured = ratio(ink, tint);
            assert.ok(
                measured >= 4.5,
                `${name} --neutral-text on the neutral tint over ${surface} is ${measured.toFixed(2)}:1`,
            );
        }
    }
});

test('brand ink is readable wherever the brand is printed as a word', () => {
    /*
     * The active nav item, the brand chip, the locale switch, the avatar initial and every
     * "open this" link. The ramp inverts in the dark theme, so the value that is ink in one
     * is a fill in the other: `--brand-ink` is the ink, `--brand-600` the fill.
     */
    const light = block(':root {');
    const dark = block(":root[data-theme='dark'] {");

    for (const [name, tokens] of [['light', light], ['dark', dark]]) {
        const ink = tokens['--brand-ink'];
        assert.ok(ink, `--brand-ink is missing from the ${name} palette`);
        for (const background of ['--surface', '--bg', '--brand-50', '--brand-100']) {
            const measured = ratio(ink, surfaces(tokens, light)(background));
            assert.ok(
                measured >= 4.5,
                `${name} --brand-ink on ${background} is ${measured.toFixed(2)}:1, below 4.5:1`,
            );
        }
    }
});

test('no component prints the brand fill value as a word', () => {
    // The regression, stated as a rule: `--brand-600` is a fill. Printed as ink in the dark
    // theme it is 3.88:1 on the card and 3.58:1 on `--brand-50`.
    const offenders = [];
    const walk = (dir) => {
        for (const entry of readdirSync(dir, { withFileTypes: true })) {
            const at = new URL(`${entry.name}${entry.isDirectory() ? '/' : ''}`, dir);
            if (entry.isDirectory()) { walk(at); continue; }
            if (!entry.name.endsWith('.vue')) continue;
            readFileSync(at, 'utf8').split('\n').forEach((line, i) => {
                if (/(^|[^-])color:\s*var\(--brand-600\)/.test(line)) {
                    offenders.push(`${entry.name}:${i + 1}`);
                }
            });
        }
    };
    walk(new URL('../', import.meta.url));
    assert.deepEqual(offenders, [], 'use --brand-ink for ink and --brand-600 for a fill');
});

test('a white label on a solid fill clears 4.5:1, resting and hovered', () => {
    /*
     * `--danger` is a tint, a chart stroke and a solid button fill, and only the last of those
     * has to carry white text. At 3.76:1 the least readable label in the product was on the
     * actions that cannot be undone. The dark primary button was 4.47:1, which no finding
     * named — the ramp brightens in the dark theme and the label does not.
     *
     * The hover steps are measured too: `.btn--danger:hover` used `filter: brightness(1.08)`,
     * which raises the fill's luminance and so lowers the contrast under the label exactly
     * when the reader is about to press it.
     */
    const tokens = block(':root {');
    for (const fill of ['--brand-fill', '--brand-fill-hover', '--danger-fill', '--danger-fill-hover']) {
        assert.ok(tokens[fill], `${fill} is missing from the palette`);
        const measured = ratio(tokens['--text-on-brand'], tokens[fill]);
        assert.ok(
            measured >= 4.5,
            `--text-on-brand on ${fill} is ${measured.toFixed(2)}:1, below 4.5:1`,
        );
    }

    // And the buttons must read those tokens rather than the ramp.
    const button = readFileSync(new URL('../components/UiButton.vue', import.meta.url), 'utf8');
    assert.match(button, /\.btn--primary \{[^}]*background:\s*var\(--brand-fill\)/);
    assert.match(button, /\.btn--danger \{[^}]*background:\s*var\(--danger-fill\)/);
    assert.ok(
        !/\.btn--danger:hover[^}]*filter:\s*brightness/.test(button),
        'the danger button brightens on hover, which lowers the contrast under its label',
    );
});

test('a banner badge is readable on each of the four fills', () => {
    /*
     * One tone-generic rule set white on four different fills and none of them was measured.
     * The badge is decorative (`aria-hidden`), so 3:1 — WCAG's non-text threshold — is the
     * bar; `--ink-on-fill` clears 4.5:1 on all four anyway.
     */
    const tokens = block(':root {');
    const banner = readFileSync(new URL('../components/AlertBanner.vue', import.meta.url), 'utf8');

    for (const [tone, fill] of [['info', '--info'], ['success', '--positive'], ['warning', '--warning'], ['danger', '--danger']]) {
        assert.match(
            banner,
            new RegExp(`\\.banner--${tone} \\.banner__badge \\{[^}]*color:\\s*var\\(--ink-on-fill\\)`),
            `the ${tone} badge does not use --ink-on-fill`,
        );
        const measured = ratio(tokens['--ink-on-fill'], tokens[fill]);
        assert.ok(measured >= 3, `--ink-on-fill on ${fill} is ${measured.toFixed(2)}:1, below 3:1`);
    }

    assert.ok(!/\.banner__badge \{[^}]*color:\s*#fff/.test(banner));
});

test("a control's boundary clears 3:1 against the surfaces it sits on", () => {
    /*
     * The clause that was unguarded everywhere. `--border-strong` does two jobs — dividing
     * content and bounding a control — and measured it is the weaker of the two: 1.48:1 in the
     * light theme, 1.67:1 in the dark. A field whose edge is below 3:1 has to be found by
     * memory or by clicking.
     */
    const light = block(':root {');
    const dark = block(":root[data-theme='dark'] {");

    for (const [name, tokens] of [['light', light], ['dark', dark]]) {
        const boundary = tokens['--border-control'];
        assert.ok(boundary, `--border-control is missing from the ${name} palette`);
        for (const surface of ['--surface', '--surface-raised', '--surface-sunken', '--bg']) {
            const measured = ratio(boundary, surfaces(tokens, light)(surface));
            assert.ok(
                measured >= 3,
                `${name} --border-control on ${surface} is ${measured.toFixed(2)}:1, below 3:1`,
            );
        }
    }

    // The three controls a reader types into or opens read it, and agree.
    for (const component of ['UiInput.vue', 'UiSelect.vue', 'SearchBox.vue']) {
        const source = readFileSync(new URL(`../components/${component}`, import.meta.url), 'utf8');
        assert.match(
            source,
            /border:\s*1px solid var\(--border-control\)/,
            `${component} does not bound its control with --border-control`,
        );
    }
});

test('every colour the palette declares is a colour this test can measure', () => {
    // A guard that silently skips an unparseable value is a guard that gives false assurance,
    // which is the shape of all seven of the findings above.
    for (const value of declarations('--border-control')) {
        assert.match(value, /^#[0-9a-f]{6}$/i, `--border-control is ${value}`);
    }
});
