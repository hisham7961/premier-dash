import { strict as assert } from 'node:assert';
import test from 'node:test';
import { DASHES, MARKERS, REMAINDER, SERIES, seriesColour, seriesDash, seriesMarker } from './chartPalette.js';
import { MAX_SERIES } from './series.js';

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
        assert.notEqual(tone.light, tone.dark, 'a mid tone that works on white disappears on #0B1120');
        assert.match(tone.light, /^#[0-9a-f]{6}$/);
        assert.match(tone.dark, /^#[0-9a-f]{6}$/);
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
