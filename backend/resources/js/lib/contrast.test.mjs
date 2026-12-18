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
import { readFileSync } from 'node:fs';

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
