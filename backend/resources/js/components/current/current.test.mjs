/*
 * What the living current owes its reader beyond what is drawn: the arrow keys reach every part of it, nothing takes a width without a
 * figure, a pile with a hole in it is not drawn as a whole one, and what is a lot of things in a wide place is a list in a narrow one.
 */
import assert from 'node:assert/strict';
import { readdirSync } from 'node:fs';
import test from 'node:test';
import { ref } from 'vue';
import { show } from '../../testing/drawings.mjs';
import { useParts } from './parts.js';
import { riverOf } from './river.js';
import { banded, levelled, ordered, piled, stands } from './streams.js';

const part = async (name) => (await import(`./${name}.vue`)).default;
const heard = (page) => `${page.plain()} ${[page.root, ...page.every()].map(({ props }) => props?.['aria-label'] ?? '').join(' ')}`;
const press = (on, key) => { let isHeld = false; on.keydown({ key, preventDefault: () => { isHeld = true; } }); return isHeld; };
const months = ['January', 'فبراير', 'March', 'April'].map((name, key) => ({ key, name }));
const layers = [{ key: 'rest', name: 'Others', isRest: true, values: ['900', '900', '900', '900'] }, { key: 'small', name: 'Tests', values: ['10', '20', null, '5'] }, { key: 'large', name: 'العناية', values: ['60', '50', '40', '0'] }];

test('every drawing of the current is there', () => {
    assert.deepEqual(readdirSync(new URL('.', import.meta.url)).filter((name) => name.endsWith('.vue')).sort(), ['Falls.vue', 'Laps.vue', 'River.vue', 'Rose.vue', 'Shoal.vue', 'Streams.vue', 'Weave.vue']);
});

test('the parts of a drawing are one stop, read by the arrows in the direction of the page', () => {
    for (const isMirrored of [false, true]) {
        const near = ref(null), [forward, backward] = isMirrored ? ['ArrowLeft', 'ArrowRight'] : ['ArrowRight', 'ArrowLeft'];
        const { on, told } = useParts({ near, parts: () => [{ key: 'a' }, { key: 'b' }, { key: 'c' }], mirrored: () => isMirrored });
        assert.ok(press(on, forward)); assert.equal(near.value, 'a');
        press(on, forward); press(on, forward); press(on, forward);
        assert.equal(told.value.key, 'c', 'the last one is the last');
        press(on, backward); assert.equal(near.value, 'b');
        press(on, 'Home'); assert.equal(near.value, 'a');
        press(on, 'End'); assert.equal(near.value, 'c');
        press(on, 'Escape'); assert.equal(near.value, null);
        assert.equal(press(on, 'x'), false, 'every other key is left to the page');
        assert.equal(near.value, null);
    }
    const none = ref(null);
    press(useParts({ near: none, parts: () => [] }).on, 'ArrowRight');
    assert.equal(none.value, null);
});

test('Streams: the largest lies at the foot, the rest on top, and no two edges cross', () => {
    const all = ordered(layers);
    assert.deepEqual(all.map(({ key }) => key), ['large', 'small', 'rest']);
    const { edges, runs, gaps } = piled(all, 4);
    assert.deepEqual([runs, gaps], [[[0, 1], [3]], [2]], 'a month with a part nobody knows has no pile');
    assert.deepEqual(edges[0], [0, 60, 70, 970]);
    assert.deepEqual(edges[2], []);
    for (const edge of edges) edge.forEach((at, i) => assert.ok(i === 0 || at >= edge[i - 1]));
    assert.equal(stands([{ values: ['-1'] }], 0), false, 'what is under nought has no place in a pile');
    assert.equal(stands([], 0), false);
});

test('Streams: an edge goes through its points and is level at each of them', () => {
    assert.equal(levelled([[0, 10], [20, 4]]), '0 10C10 10 10 4 20 4');
    assert.equal(banded([[0, 1], [2, 1]], [[0, 5], [2, 5]]), 'M0 1C1 1 1 1 2 1L2 5C1 5 1 5 0 5Z');
});

test('Streams: every part of every month is said, and the one nobody knows as that', async () => {
    for (const locale of ['en', 'ar']) {
        const page = await show(await part('Streams'), { label: 'Made of', steps: months, parts: layers, open: 1, currency: 'KWD', decimals: 3 }, { locale });
        const all = heard(page);
        for (const word of ['January', 'فبراير', 'Tests', 'العناية', 'Others', '60.000 KWD', locale === 'en' ? 'Not available' : 'غير متاح']) assert.ok(all.includes(word), `${locale}: ${word}`);
        assert.equal(page.marks('streams__gap').length, 1);
        for (const piece of page.every()) for (const value of Object.values(piece.props ?? {})) assert.doesNotMatch(String(value), /NaN|Infinity|undefined undefined/);
        page.close();
    }
});

test('River and Falls: what is nothing takes no width, and what is small can still be seen', () => {
    const sources = [{ key: 'a', value: '1000000' }, { key: 'b', value: '0' }], left = [{ key: 'c', value: '1' }, { key: 'd', value: '0.000' }];
    const river = riverOf({ sources, branches: left, goal: { key: 'g', value: '999999' }, total: '1000000' }, { width: 900, height: 300 });
    const thick = Object.fromEntries([...river.inflows, ...river.out].map(({ key, thick: own }) => [key, own]));
    assert.deepEqual([thick.b, thick.d], [0, 0]);
    assert.ok(thick.c >= 1.5 && thick.a > 50);
});

test('a word on the falling water keeps to the water, and where it falls does not hang on the names beneath', async () => {
    const { fallsOf } = await import('./falls.js');
    const drops = [90, 40, 12, 5].map((value, key) => ({ key, value })), given = { sources: [{ key: 's', value: 1000 }], drops, total: 1000 };
    const [low, high] = [40, 160].map((foot) => fallsOf(given, { width: 760, height: 320, start: 110, end: 40, most: 160, foot }));
    assert.deepEqual(low.lanes.map(({ mid }) => Math.round(mid)), high.lanes.map(({ mid }) => Math.round(mid)));
    const edges = [0, 10, 20, 60].map(low.edgeAt);
    assert.equal(edges[0], low.xNet);
    edges.slice(1).forEach((x, n) => assert.ok(x > edges[n], 'the water is wider the further down'));
    assert.ok(low.edgeAt(1e6) <= low.goal.mid + low.goal.thick / 2 + 0.01, 'and never wider than what falls');
});
