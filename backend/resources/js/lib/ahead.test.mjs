// A drawing with a file of its own is asked for before its figures are there, and once.
import assert from 'node:assert/strict';
import test from 'node:test';
import { createRenderer, h, nextTick } from 'vue';
import { ahead } from './ahead.js';

const soon = () => new Promise((then) => { setTimeout(then, 5); });

test('its file is asked for at once and not again when it is drawn', async () => {
    let times = 0;
    const Drawing = ahead(async () => { times += 1; return { name: 'Falls', render: () => null }; });
    await soon();
    assert.equal(times, 1, 'asked for while nobody draws it yet');
    assert.equal((await Drawing.__asyncLoader()).name, 'Falls');
    assert.equal(times, 1);
});

test('what did not come is asked for again', async () => {
    let times = 0;
    const Drawing = ahead(async () => { times += 1; if (times === 1) throw new Error('no net'); return { name: 'Rose', render: () => null }; });
    await soon();
    assert.equal(times, 1);
    assert.equal((await Drawing.__asyncLoader()).name, 'Rose');
    assert.equal(times, 2);
});

test('its place is kept until it is there, and goes with it', async () => {
    const make = (name) => ({ name, props: {}, kids: [], parent: null });
    const { createApp } = createRenderer({
        createElement: make, createText: (text) => ({ ...make('text'), text }), createComment: () => make('comment'),
        insert: (el, parent, anchor) => { el.parent = parent; const at = parent.kids.indexOf(anchor); parent.kids.splice(at < 0 ? parent.kids.length : at, 0, el); },
        remove: (el) => { el.parent?.kids.splice(el.parent.kids.indexOf(el), 1); }, patchProp: (el, key, _, value) => { el.props[key] = value; },
        setText() {}, setElementText() {}, parentNode: (el) => el.parent, nextSibling: (el) => el.parent?.kids[el.parent.kids.indexOf(el) + 1] ?? null,
    });
    let come;
    const Drawing = ahead(() => new Promise((then) => { come = () => then({ name: 'Falls', render: () => h('svg') }); }));
    await soon();
    const root = make('root');
    createApp({ render: () => h(Drawing) }).mount(root);
    assert.deepEqual(root.kids.map(({ name, props }) => [name, props.class, props.style?.blockSize]), [['span', 'skeleton', '240px']]);
    come();
    await soon(); await nextTick();
    assert.deepEqual(root.kids.map(({ name }) => name), ['svg']);
});
