/*
 * The design system document and the stylesheet say the same thing.
 *
 * `docs/DESIGN_SYSTEM.md` is what §43 calls the authoritative design system, and what a person
 * reads before building a screen. It had already drifted twice by the time this test was
 * written: the chart series list named eight colours the code had not used for months, and
 * `--text-muted` was published one value darker than the stylesheet actually shipped. A
 * document that is wrong about a token is worse than no document, because it is believed.
 *
 * So every row of every token table in §2 is checked against `app.css`. Prose is not checked —
 * only rows whose first cell is a backticked `--token`.
 */
import { strict as assert } from 'node:assert';
import test from 'node:test';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const HERE = dirname(fileURLToPath(import.meta.url));
const CSS = join(HERE, '..', '..', 'css', 'app.css');
const DOC = join(HERE, '..', '..', '..', '..', 'docs', 'DESIGN_SYSTEM.md');

/** `#E2E8F0` and `rgba(255,255,255,.70)` written one way, so the two files may differ in style. */
function normalise(value) {
    const flat = value.trim().toLowerCase().replace(/\s+/g, '');
    const parts = flat.match(/^rgba?\(([^)]*)\)$/);
    if (!parts) return flat;

    const numbers = parts[1].split(',').map((n) => Number.parseFloat(n));
    const alpha = numbers.length > 3 ? numbers[3] : 1;

    return `rgba(${numbers.slice(0, 3).join(',')},${alpha})`;
}

function themeTokens(theme) {
    const css = readFileSync(CSS, 'utf8');
    const head = theme === 'dark' ? ":root\\[data-theme='dark'\\]" : ':root';
    const out = {};
    for (const [, body] of readFileSync(CSS, 'utf8').matchAll(new RegExp(`^${head}\\s*\\{([^}]*)\\}`, 'gm'))) {
        for (const [, name, value] of body.matchAll(/(--[a-z0-9-]+)\s*:\s*([^;]+);/g)) out[name] = value.trim();
    }
    assert.ok(Object.keys(out).length, `no ${theme} tokens parsed from app.css`);
    assert.ok(css.length, 'app.css is empty');

    return out;
}

/** Every `| \`--token\` | value | value |` row of the document, with its cells. */
function documentedRows() {
    const doc = readFileSync(DOC, 'utf8');

    return [...doc.matchAll(/^\|\s*`(--[a-z0-9-]+)`\s*\|(.+)$/gm)].map(([, token, rest]) => ({
        token,
        cells: rest
            .split('|')
            .map((cell) => cell.trim())
            .filter((cell, index, all) => !(index === all.length - 1 && cell === '')),
    }));
}

/** A cell that is a colour, rather than the "For" prose column. */
const isColour = (cell) => /^`(#[0-9a-f]{3,8}|rgba?\([^)]*\))`$/i.test(cell);
const valueOf = (cell) => normalise(cell.replace(/`/g, ''));

test('the document names tokens, and enough of them to be worth checking', () => {
    const rows = documentedRows();
    assert.ok(rows.length >= 40, `only ${rows.length} token rows found — the parser or the doc moved`);
});

test('every token the document names exists in the stylesheet', () => {
    const light = themeTokens('light');

    for (const { token } of documentedRows()) {
        assert.ok(token in light, `${token} is documented but not declared in app.css`);
    }
});

test('every value the document publishes is the value the stylesheet ships', () => {
    const light = themeTokens('light');
    const dark = { ...light, ...themeTokens('dark') };

    for (const { token, cells } of documentedRows()) {
        const colours = cells.filter(isColour);
        if (colours.length === 0) continue; // a row of prose, e.g. the series ramp's name column

        assert.equal(
            valueOf(colours[0]),
            normalise(light[token]),
            `${token}: the document says ${colours[0]} in light, app.css says ${light[token]}`,
        );

        // One colour cell means a token declared once and inherited by the dark theme.
        const expected = colours.length > 1 ? colours[1] : colours[0];
        assert.equal(
            valueOf(expected),
            normalise(dark[token]),
            `${token}: the document says ${expected} in dark, app.css says ${dark[token]}`,
        );
    }
});

test('the documented series ramp is the ramp the charts draw', async () => {
    const { SERIES, REMAINDER } = await import('./chartPalette.js');
    const doc = readFileSync(DOC, 'utf8');

    SERIES.forEach((tone, index) => {
        const row = new RegExp(`^\\|\\s*${index + 1}\\s*\\|\\s*\`(#[0-9A-Fa-f]{6})\`\\s*\\|\\s*\`(#[0-9A-Fa-f]{6})\``, 'm');
        const found = doc.match(row);
        assert.ok(found, `series ${index + 1} has no row in the document's ramp table`);
        assert.equal(found[1].toLowerCase(), tone.light, `series ${index + 1} light`);
        assert.equal(found[2].toLowerCase(), tone.dark, `series ${index + 1} dark`);
    });

    assert.ok(
        doc.includes(REMAINDER.light.toUpperCase()) && doc.includes(REMAINDER.dark.toUpperCase()),
        'the remainder grey is not the one the document publishes',
    );
});
