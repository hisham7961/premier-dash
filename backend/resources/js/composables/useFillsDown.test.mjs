/*
 * What stands under something that is coming waits: the parts of the columns it stands in are marked for as long as it is on its way, and no longer than patience lasts.
 */
import assert from 'node:assert/strict';
import test, { mock } from 'node:test';
import { createRenderer, defineComponent, h, nextTick, ref } from 'vue';
import { partsHolding, useFillsDown } from './useFillsDown.js';

/** So much of a document as is asked: a line of nodes from the page down, each called by its class. */
function lineOf(...names) {
    const nodes = [];
    for (const name of names) {
        const parent = nodes.at(-1) ?? null;
        const marks = new Set();
        const isIt = (selector) => selector.split(',').some((one) => one.trim() === name);
        nodes.push({
            name, parentElement: parent, marks, matches: isIt,
            closest(selector) { for (let node = this; node; node = node.parentElement) if (node.matches(selector)) return node; return null; },
            setAttribute: (mark) => marks.add(mark), removeAttribute: (mark) => marks.delete(mark),
        });
    }

    return nodes;
}
globalThis.requestAnimationFrame = (act) => setTimeout(act, 0);
/** What has come is laid out, and then the rest is seen. */
const itStands = async () => { for (let i = 0; i < 3; i += 1) await new Promise((then) => { setTimeout(then, 0); }); };
const marked = (nodes) => nodes.filter(({ marks }) => marks.has('data-coming')).map(({ name }) => name);
const nodes = { createElement: () => ({}), createText: () => ({}), createComment: () => ({}), insert() {}, remove() {}, patchProp() {}, setText() {}, setElementText() {}, parentNode: () => null, nextSibling: () => null };
/** A part that asks for what `host` holds. What it draws is of no matter: what is held is given by hand. */
async function holding(host) {
    const app = createRenderer(nodes).createApp(defineComponent({ setup: () => { useFillsDown(host); return () => h('i'); } }));
    app.mount({});
    await nextTick();

    return app;
}

test('it and the parts of the columns it stands in are found, from the nearest up to the page', () => {
    const line = lineOf('main', '.body', 'the register', '.reg', 'its rows', 'the state');
    assert.deepEqual(partsHolding(line.at(-1)).map(({ name }) => name), ['the state', 'its rows', 'the register']);
    assert.deepEqual(partsHolding(lineOf('main', '.body', '.gripping:not(.is-gripping)', 'its lead', 'the state').at(-1)).map(({ name }) => name), ['the state', 'its lead', '.gripping:not(.is-gripping)'], 'a pair in one column is a column');
    assert.deepEqual(partsHolding(lineOf('main', '.body', 'grid', 'piece', 'the state').at(-1)).map(({ name }) => name), ['the state', 'grid'], 'the pieces beside its own in a grid are held back by nothing');
});

test('in a hand everything stands under each other, so every part of the page it stands in is one', () => {
    globalThis.matchMedia = () => ({ matches: true });
    try {
        assert.deepEqual(partsHolding(lineOf('main', '.body', 'grid', 'piece', 'the state').at(-1)).map(({ name }) => name), ['the state', 'piece', 'grid', '.body']);
    } finally { delete globalThis.matchMedia; }
});

test('what opens over the page holds nothing of it back, and neither does what stands in no page', () => {
    assert.deepEqual(partsHolding(lineOf('main', '.body', 'dialog', 'the state').at(-1)), []);
    assert.deepEqual(partsHolding(lineOf('.body', 'the state').at(-1)), []);
    assert.deepEqual(partsHolding(null), []);
});

test('it is held while the answer is on its way and let go with it, once for each that waits', async () => {
    const line = lineOf('main', '.body', 'the part', 'the state');
    const [one, other] = [ref(line.at(-1)), ref(null)];
    const apps = [await holding(one), await holding(other)];
    one.value = null; await nextTick(); await itStands();
    assert.deepEqual(marked(line), []);
    one.value = line.at(-1); other.value = line.at(-1); await nextTick();
    assert.deepEqual(marked(line), ['the part', 'the state']);
    one.value = null; await nextTick(); await itStands();
    assert.deepEqual(marked(line), ['the part', 'the state'], 'the other one is still coming');
    apps[1].unmount();
    assert.deepEqual(marked(line), ['the part', 'the state'], 'what comes in its place is laid out first');
    await itStands();
    assert.deepEqual(marked(line), [], 'and then the rest is seen');
    apps[0].unmount();
});

test('what has been seen stays when something over it is asked anew', async () => {
    const line = lineOf('main', '.body', 'the part', 'the state');
    [line[2].nextElementSibling] = lineOf('what stands under it');
    const host = ref(null);
    const app = await holding(host);
    host.value = line.at(-1); await nextTick();
    assert.deepEqual(marked(line), ['the part', 'the state'], 'while the page opens it waits');
    host.value = null; await nextTick(); await itStands();
    host.value = line.at(-1); await nextTick();
    assert.deepEqual(marked(line), ['the state'], 'and once it stood it is not taken away');
    [line[2].nextElementSibling] = lineOf('another part that is new');
    host.value = null; await nextTick(); await itStands();
    app.unmount();
});

test('after a while the rest is seen without it', async () => {
    mock.timers.enable({ apis: ['setTimeout'] });
    const line = lineOf('main', '.body', 'the part', 'the state');
    const host = ref(null);
    const app = await holding(host);
    host.value = line.at(-1); await nextTick();
    assert.deepEqual(marked(line), ['the part', 'the state']);
    mock.timers.tick(4000); mock.timers.tick(1); mock.timers.tick(1);
    assert.deepEqual(marked(line), []);
    app.unmount();
    mock.timers.reset();
});

test('what followed a part that goes with its answer waits until what has come in its place is laid out', async () => {
    const line = lineOf('main', '.body', 'the state');
    const [after] = lineOf('what follows');
    line.at(-1).nextElementSibling = after;
    const host = ref(null);
    const app = await holding(host);
    host.value = line.at(-1); await nextTick();
    assert.equal(after.marks.has('data-waits'), false, 'the mark before it holds it already');
    app.unmount();
    assert.equal(after.marks.has('data-waits'), true);
    await itStands();
    assert.equal(after.marks.has('data-waits'), false);
});
