/*
 * Motion is a correctness concern here, not a styling one, so it has tests.
 *
 * Two of the three assertions below exist because getting them wrong draws a figure the
 * business never had: a chart that re-animates on a data change tweens through amounts
 * nobody measured, and a duration scale that drifts apart between the stylesheet and the
 * canvas means the same figure changes at two different speeds on the two surfaces.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

import { MOTION, chartMotion, motionAllowed } from './motion.js';

const CSS = join(dirname(fileURLToPath(import.meta.url)), '..', '..', 'css', 'app.css');

test('the scale is the one the design system states', () => {
    assert.deepEqual({ ...MOTION }, { quick: 120, base: 180, settle: 240, reveal: 320 });
});

test('the stylesheet and the canvas agree on every duration', () => {
    const css = readFileSync(CSS, 'utf8');

    for (const [name, ms] of Object.entries(MOTION)) {
        const token = name === 'base' ? '--motion-base' : `--motion-${name}`;
        const found = new RegExp(`${token}\\s*:\\s*([0-9]+)ms`).exec(css);
        assert.ok(found, `${token} is not defined in app.css`);
        assert.equal(Number(found[1]), ms, `${token} is ${found[1]}ms in CSS and ${ms}ms in JS`);
    }
});

test('the easings are defined once, and only once', () => {
    const css = readFileSync(CSS, 'utf8');

    for (const token of ['--enter', '--exit']) {
        const definitions = [...css.matchAll(new RegExp(`^\\s*${token}\\s*:`, 'gm'))];
        assert.equal(definitions.length, 1, `${token} is defined ${definitions.length} times`);
    }
});

test('a chart animates when it arrives and never when its data changes', () => {
    const first = chartMotion(true);
    const later = chartMotion(false);

    assert.equal(first.animation, true);
    assert.equal(first.animationDuration, MOTION.reveal);
    assert.equal(later.animation, false);

    /*
     * The one that matters. ECharts reads `animationDurationUpdate` for every `setOption`
     * after the first, and its own default is 300ms: left alone, a changed period morphs one
     * series into the next and paints a dozen intermediate totals on the way.
     */
    assert.equal(first.animationDurationUpdate, 0);
    assert.equal(later.animationDurationUpdate, 0);
});

test('no stated preference means motion is allowed', () => {
    // Node has no `window`; a reader who has asked for nothing has asked for nothing.
    assert.equal(motionAllowed(), true);
});

test('a reader who asked for reduced motion gets none, even on a canvas', () => {
    const previous = globalThis.window;
    globalThis.window = { matchMedia: (query) => ({ matches: query.includes('reduce') }) };

    try {
        assert.equal(motionAllowed(), false);
        assert.equal(chartMotion(true).animation, false);
    } finally {
        if (previous === undefined) delete globalThis.window;
        else globalThis.window = previous;
    }
});
