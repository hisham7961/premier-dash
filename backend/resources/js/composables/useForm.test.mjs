import { test } from 'node:test';
import assert from 'node:assert/strict';

globalThis.window ??= {};
globalThis.localStorage ??= { getItem: () => null, setItem() {}, removeItem() {} };
const { createRenderer, defineComponent } = await import('vue');
const { createPinia } = await import('pinia');
const { useForm } = await import('./useForm.js');

const node = () => ({ children: [], parentNode: null });
const nodes = {
    createElement: node, createText: node, createComment: node, setText() {}, setElementText() {}, patchProp() {}, nextSibling: () => null,
    parentNode: (el) => el.parentNode, insert(el, parent) { el.parentNode = parent; parent.children.push(el); }, remove() {},
};
const FIELDS = [
    { key: 'text', type: 'text', label: 'Text' },
    { key: 'proofs', type: 'rows', label: 'Proofs', of: [{ key: 'id', type: 'choice', label: 'Proof', options: [] }, { key: 'state', type: 'choice', label: 'State', options: [] }] },
];

function form(held) {
    let made;
    createRenderer(nodes).createApp(defineComponent({ setup() { made = useForm({ fields: FIELDS, held, send: () => null, said: null }); return () => null; } })).use(createPinia()).mount(node());
    made.open();

    return made;
}
const held = () => ({ text: 'As it stood', proofs: [{ id: 'a', state: 'open' }, { id: 'b', state: 'settled' }] });

test('a window that only took something out, or holds a row still empty, has nothing written that would be lost', () => {
    const one = form(held());
    assert.equal(one.wrote(), false);
    one.values.value.proofs[0].id = '';
    one.values.value.proofs.push({ id: '', state: '' });
    assert.equal(one.wrote(), false);
    one.values.value.proofs.splice(0, 1);
    assert.equal(one.wrote(), false);
    assert.equal(one.changed(), true, 'on a page of its own it is still a change');
});

test('what was filled in is asked about, also where the same words stand in another row', () => {
    const typed = form(held());
    typed.values.value.text = 'As it stands now';
    assert.equal(typed.wrote(), true);
    const chosen = form(held());
    chosen.values.value.proofs[0].state = 'settled';
    assert.equal(chosen.wrote(), true);
});
