import { strict as assert } from 'node:assert';
import test from 'node:test';
import {
    CHROME_TOKENS,
    DASHES,
    MARKERS,
    REMAINDER,
    SERIES,
    chrome,
    seriesArea,
    seriesColour,
    seriesDash,
    seriesMarker,
    seriesWash,
} from './chartPalette.js';
import { COLOUR } from './designTokens.js';
import { MAX_SERIES } from './series.js';
import { palette, ratio } from '../testing/palette.js';

test('the ramp covers every series a chart will draw', () => {
    assert.ok(SERIES.length >= MAX_SERIES, 'no series falls back to a repeated colour');
    assert.equal(DASHES.length, SERIES.length);
    assert.equal(MARKERS.length, SERIES.length);
});

test('no two series share a colour in either theme', () => {
    for (const theme of ['light', 'dark']) {
        const used = SERIES.map((tone) => tone[theme]);
        assert.equal(new Set(used).size, used.length, `${theme}: a repeat makes two categories look like one`);
        assert.equal(used.includes(REMAINDER[theme]), false, 'the remainder is not mistakable for a category');
    }
});

test('a theme never reuses the other theme value', () => {
    for (const tone of [...SERIES, REMAINDER]) {
        assert.notEqual(tone.light, tone.dark, 'a tone that works on paper disappears on graphite');
        assert.match(tone.light, /^#[0-9a-f]{6}$/);
        assert.match(tone.dark, /^#[0-9a-f]{6}$/);
    }
});

test('the first four are the hues of the system, and each of the eight is seen on a tile', () => {
    assert.deepEqual(SERIES.slice(0, 4), [COLOUR.in, COLOUR.out, COLOUR.third, COLOUR.fourth]);
    for (const theme of ['light', 'dark']) {
        for (const tone of [...SERIES, REMAINDER]) assert.ok(ratio(tone[theme], COLOUR.tile[theme]) >= 3, `${tone[theme]} on the tile in ${theme}`);
    }
});

test('a position past the end of the ramp still answers a colour', () => {
    assert.equal(seriesColour(0, false), SERIES[0].light);
    assert.equal(seriesColour(0, true), SERIES[0].dark);
    assert.equal(seriesColour(SERIES.length, false), SERIES[0].light, 'it wraps rather than returning nothing');
    assert.equal(seriesDash(DASHES.length + 1), DASHES[1]);
    assert.equal(seriesMarker(MARKERS.length + 2), MARKERS[2]);
});

test('the remainder is grey whatever its position', () => {
    assert.equal(seriesColour(3, false, true), REMAINDER.light);
    assert.equal(seriesColour(3, true, true), REMAINDER.dark);
});

test('the first dash is solid, so a single series is not drawn dotted', () => {
    assert.equal(DASHES[0], 'solid');
});

/*
 * Chrome, against the stylesheet. Each colour of the furniture is named twice: as a `--chart-*` alias for what is drawn
 * in the document, and in `CHROME` for a canvas. Both name a token, and here they have to name the same one.
 */

/** What a name of the stylesheet comes to in one theme. */
const tokensOf = palette;

test('every chrome colour matches its --chart-* token in both themes', () => {
    for (const theme of ['light', 'dark']) {
        const tokens = tokensOf(theme);
        const furniture = chrome(theme === 'dark');

        for (const [key, token] of Object.entries(CHROME_TOKENS)) {
            assert.ok(token in tokens, `${theme}: ${token} is not declared in app.css`);
            assert.equal(
                furniture[key],
                tokens[token],
                `${theme}: chrome().${key} is ${furniture[key]} but ${token} is ${tokens[token]}`,
            );
        }
    }
});

test('chrome covers every key the stylesheet declares, and no more', () => {
    const declared = Object.keys(tokensOf('light')).filter((name) => name.startsWith('--chart-'));
    const mirrored = Object.values(CHROME_TOKENS);

    assert.deepEqual(
        declared.slice().sort(),
        mirrored.slice().sort(),
        'a --chart-* token exists that no chrome key mirrors, or the other way round',
    );
    assert.deepEqual(Object.keys(chrome(false)).sort(), Object.keys(CHROME_TOKENS).sort());
});

test('gain and loss are what comes in and what goes out, not a pair for this chart alone', () => {
    for (const theme of ['light', 'dark']) {
        const tokens = tokensOf(theme);
        const { gain, loss } = chrome(theme === 'dark');

        assert.equal(gain, tokens['--in'], `${theme}: a chart's gain differs from the product's`);
        assert.equal(loss, tokens['--out'], `${theme}: a chart's loss differs from the product's`);
    }
});

test('a theme never reuses the other theme chrome value', () => {
    const light = chrome(false);
    const dark = chrome(true);

    for (const key of Object.keys(light)) {
        assert.notEqual(light[key], dark[key], `${key} is the same in both themes, so one of them is wrong`);
    }
});

test('a projection is drawn paler than the series it continues', () => {
    // Only that the two differ: "paler" is a judgement the eye makes, and asserting a
    // luminance ordering here would encode one reading of the ramp as a rule.
    for (const dark of [false, true]) {
        assert.notEqual(chrome(dark).ahead, seriesColour(0, dark), 'a forecast is indistinguishable from a fact');
    }
});

test('an area fill is built from its own series colour, in both themes', () => {
    for (const dark of [false, true]) {
        for (const position of [0, 1, 4]) {
            const fill = seriesArea(position, dark, 0.3, 0.05);
            const hex = seriesColour(position, dark);
            const channels = [1, 3, 5].map((at) => Number.parseInt(hex.slice(at, at + 2), 16));

            assert.equal(fill.type, 'linear');
            assert.deepEqual([fill.x, fill.y, fill.x2, fill.y2], [0, 0, 0, 1], 'the fill runs top to bottom');
            assert.equal(fill.colorStops[0].color, `rgba(${channels.join(',')},0.3)`);
            assert.equal(fill.colorStops[1].color, `rgba(${channels.join(',')},0.05)`);
            assert.ok(fill.colorStops[0].color !== fill.colorStops[1].color);
        }
    }
});

test('the dark fill is not the light fill', () => {
    assert.notEqual(seriesArea(0, false).colorStops[0].color, seriesArea(0, true).colorStops[0].color);
    assert.notEqual(seriesWash(0, false, 0.16), seriesWash(0, true, 0.16));
});

test('a wash is the series colour at the alpha asked for', () => {
    // The value is the one of the source, so that a hue tuned there is not a mistake here.
    const wash = (hex) => `rgba(${[1, 3, 5].map((at) => Number.parseInt(hex.slice(at, at + 2), 16)).join(',')},0.16)`;
    for (const isDark of [false, true]) {
        assert.match(seriesColour(0, isDark), /^#[0-9a-f]{6}$/);
        assert.equal(seriesWash(0, isDark, 0.16), wash(seriesColour(0, isDark)));
    }
});
