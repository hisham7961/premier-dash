/*
 * Movement is a matter of what is true here, not only of taste, so it has tests: a figure that runs up from nought says
 * amounts nobody measured, a time that is one thing in the stylesheet and another in JavaScript lets one figure change
 * at two speeds, and whoever asked for no movement gets none.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

import { EASING, SPRING, TIME, fades, glide, goesFrom, motionAllowed, move, remember, runs, sprung } from './motion.js';

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8');
const tokens = JSON.parse(read('../../../../design/tokens.json'));
const sheet = read('../../css/tokens.css');

/** Something that moves, and what it was asked to. */
const thing = (at = {}) => { const asked = []; return { asked, animate: (frames, options) => { asked.push({ frames, options }); return { cancel() {}, finished: Promise.resolve() }; }, getBoundingClientRect: () => ({ left: 0, top: 0, width: 10, height: 10, ...at }) }; };
/** A window whose reader asked for less movement, or for nothing. */
function withWindow(reduced, body) {
    const before = { window: globalThis.window, frame: globalThis.requestAnimationFrame, cancel: globalThis.cancelAnimationFrame };
    globalThis.window = { matchMedia: (query) => ({ matches: reduced && query.includes('reduce') }) };
    try { return body(); } finally {
        if (before.window === undefined) delete globalThis.window; else globalThis.window = before.window;
        globalThis.requestAnimationFrame = before.frame;
        globalThis.cancelAnimationFrame = before.cancel;
    }
}

test('times and spring are the ones of the design, in the stylesheet and here', () => {
    assert.deepEqual({ ...TIME }, tokens.time);
    for (const [name, ms] of Object.entries(TIME)) assert.match(sheet, new RegExp(`--time-${name}:\\s*${ms}ms`));
    assert.equal(EASING, tokens.spring);
    assert.ok(sheet.includes(`--spring: ${EASING}`), 'and so is the spring');
});

test('every time and easing is defined once, and only once', () => {
    // Whichever sheet comes later wins: a second one would leave the first, and the test above, saying what no page does.
    const styles = (folder) => readdirSync(new URL(folder, import.meta.url), { recursive: true }).filter((name) => /\.(?:css|vue)$/.test(name)).map((name) => read(`${folder}${name}`));
    const sheets = [...styles('../../css/'), ...styles('../')].join('\n').replace(/\/\*[\s\S]*?\*\//g, '');
    for (const name of ['--spring', '--enter', '--exit', ...Object.keys(TIME).map((one) => `--time-${one}`)]) {
        const definitions = [...sheets.matchAll(new RegExp(`(?<![\\w-])${name}['"]?\\s*:`, 'g'))];
        assert.equal(definitions.length, 1, `${name} is defined ${definitions.length} times`);
    }
});

test('the spring begins where it was, ends where it goes and never passes it', () => {
    assert.equal(sprung(0), 0);
    assert.equal(sprung(1), 1);
    assert.equal(SPRING.every((value, at) => at === 0 || value > SPRING[at - 1]), true);
});

test('what moves, moves by transform and opacity alone, and ends', () => withWindow(false, () => {
    const [column, line, ghost] = [thing(), thing(), thing()];
    Object.assign(ghost, { setAttribute() {}, remove() {} });
    Object.assign(line, { cloneNode: () => ghost, after() {}, parentNode: { querySelectorAll: () => [] } });
    goesFrom(column, { at: 0.8, length: 0.2 }, { at: 0.2, length: 0.8 });
    move(column, [{ transform: 'translateY(8px)' }, { transform: 'none' }]);
    fades(line)();

    assert.match(column.asked[0].frames[0].transform, /^translateY\(75\.000%\) scaleY\(0\.25000\)$/, 'it stands as tall as it did');
    const asked = [column, line, ghost].flatMap((one) => one.asked);
    assert.equal(asked.length, 4);
    for (const { frames, options } of asked) {
        for (const frame of [frames].flat()) for (const key of Object.keys(frame)) assert.ok(['transform', 'transformOrigin', 'opacity'].includes(key), `${key} is worked out again in every frame`);
        assert.ok((options.iterations ?? 1) === 1, 'nothing goes on without end');
        assert.ok(options.duration <= TIME.slow);
    }
}));

test('whoever asked for less movement gets none of it, and the figure is there at once', () => withWindow(true, () => {
    assert.equal(motionAllowed(), false);
    const column = thing();
    goesFrom(column, { at: 0.8, length: 0.2 }, { at: 0.2, length: 0.8 });
    fades(column)();
    move(column, [{ opacity: 0 }, { opacity: 1 }]);
    remember({ ...column, children: [thing()] })();
    assert.deepEqual(column.asked, []);

    const written = [];
    runs(100, 250, (value, isLast) => written.push([value, isLast]));
    assert.deepEqual(written, [[250, true]]);
}));

test('a figure runs from the one that stood there, and ends on the exact one', () => withWindow(false, () => {
    const frames = [];
    globalThis.requestAnimationFrame = (next) => { frames.push(next); return frames.length; };
    globalThis.cancelAnimationFrame = () => {};
    const written = [];
    runs(100, 250, (value, isLast) => written.push([value, isLast]));
    for (let at = 0, now = performance.now(); frames.length > 0 && at < 60; at += 1) frames.shift()(now += 16);

    assert.deepEqual(written.at(-1), [250, true]);
    assert.ok(written.length > 2 && written.every(([value]) => value >= 100 && value <= 250), 'never through nought, never past where it goes');
}));

test('a figure that had none before does not run: there is nothing it could come from', () => withWindow(false, () => {
    const written = [];
    globalThis.requestAnimationFrame = () => assert.fail('it ran');
    runs(null, 250, (value, isLast) => written.push([value, isLast]));
    assert.deepEqual(written, [[250, true]]);
}));

test('a column that came from nowhere, or from where it is, stands still', () => withWindow(false, () => {
    const column = thing();
    goesFrom(column, null, { at: 0.2, length: 0.8 });
    goesFrom(column, { at: 1, length: 0 }, { at: 0.2, length: 0.8 });
    goesFrom(column, { at: 0.2, length: 0.8 }, { at: 0.2, length: 0.8 });
    assert.deepEqual(column.asked, []);
}));

test('a window goes to a place in its page gliding, or at once for whoever asked for less movement, and never otherwise', () => {
    withWindow(false, () => assert.equal(glide(), 'smooth'));
    withWindow(true, () => assert.equal(glide(), 'auto'));

    // A browser that is told `smooth` by a script glides whatever was asked for: every page takes the word from here.
    const root = fileURLToPath(new URL('..', import.meta.url));
    const own = readdirSync(root, { recursive: true }).filter((name) => /\.(vue|js)$/.test(name) && !name.endsWith('lib/motion.js'));
    assert.ok(own.length > 500);
    assert.deepEqual(own.filter((name) => /behavior:[^,}]*smooth/.test(readFileSync(`${root}/${name}`, 'utf8'))), []);
});

test('no stated preference means movement is allowed', () => {
    // Node has no window; a reader who has asked for nothing has asked for nothing.
    assert.equal(motionAllowed(), true);
});
