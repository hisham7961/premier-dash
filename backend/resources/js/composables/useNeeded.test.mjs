import { test } from 'node:test';
import assert from 'node:assert/strict';

globalThis.window ??= {};
const { createRenderer, defineComponent, nextTick, ref } = await import('vue');
const { leadTo, useNeeded } = await import('./useNeeded.js');

const node = () => ({ children: [], parentNode: null });
const nodes = {
    createElement: node, createText: node, createComment: node, setText() {}, setElementText() {}, patchProp() {}, nextSibling: () => null,
    parentNode: (el) => el.parentNode, insert(el, parent) { el.parentNode = parent; parent.children.push(el); }, remove() {},
};
const FIELDS = [
    { key: 'subject', type: 'text', label: 'Subject', required: true },
    { key: 'aim', type: 'long', label: 'Aim', required: true },
    { key: 'agenda', type: 'long', label: 'Agenda' },
    { key: 'starts_at', type: 'moment', label: 'Begins', required: true, when: ({ when }) => when === 'later' },
];

function form(held, errors) {
    const values = ref({ subject: '', aim: '', agenda: '', when: 'now', starts_at: '', ...held });
    let needed;
    createRenderer(nodes).createApp(defineComponent({ setup() { needed = useNeeded(() => FIELDS, values, errors); return () => null; } })).mount(node());

    return { values, needed, at: () => Object.keys(needed.errors.value) };
}

test('each empty box that is needed says so itself, and one that nobody has to fill says nothing', () => {
    const { needed, at } = form();
    assert.deepEqual(at(), []);
    assert.equal(needed.ask(), true);
    assert.deepEqual(at(), ['subject', 'aim']);
    assert.ok(needed.errors.value.subject.length > 3);
});

test('what a box said goes once something stands in it, and only there', async () => {
    const { values, needed, at } = form();
    needed.ask();
    values.value.subject = 'Shelves of the shop';
    await nextTick();
    assert.deepEqual(at(), ['aim']);
    values.value.aim = 'To agree on them';
    await nextTick();
    assert.deepEqual(at(), []);
    assert.equal(needed.ask(), false);
});

test('a box that is asked for by another answer is needed with it', () => {
    const { needed, at } = form({ subject: 'Shelves', aim: 'To agree', when: 'later' });
    assert.equal(needed.ask(), true);
    assert.deepEqual(at(), ['starts_at']);
    needed.forget();
    assert.deepEqual(at(), []);
});

test('one press leads the keyboard to the first box alone, whatever other lists say after it', async () => {
    const led = [];
    const box = (name) => ({ focus: () => led.push(name) });
    leadTo(undefined);
    leadTo(box('name'));
    leadTo(box('from'));
    assert.deepEqual(led, ['name']);
    await new Promise((done) => { setTimeout(done, 5); });
    leadTo(box('from'));
    assert.deepEqual(led, ['name', 'from']);
});
