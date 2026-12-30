// A step stands in its place while the answer that allows it is on its way, for whoever has the right by their role; the answer has the last word.
import assert from 'node:assert/strict';
import test from 'node:test';
import { createPinia, setActivePinia } from 'pinia';
import { ref } from 'vue';

globalThis.window ??= globalThis;
globalThis.localStorage ??= { getItem: () => null, setItem() {}, removeItem() {} };
globalThis.sessionStorage ??= globalThis.localStorage;
const { useAuthStore } = await import('../stores/auth.js');
const { useMayHere } = await import('./useMayHere.js');

function page(permissions, right) {
    setActivePinia(createPinia());
    useAuthStore().user = { permissions };
    const resource = { state: ref('loading'), data: ref(null) };

    return { ...useMayHere(resource, () => resource.data.value?.may, right), says: (may) => { resource.data.value = { may }; resource.state.value = 'ready'; }, fails: () => { resource.state.value = 'error'; } };
}

test('whoever has the right finds the step there, not to be pressed until the answer is', () => {
    const { may, waits, says } = page(['workforce.knowledge'], 'workforce.knowledge');
    assert.deepEqual([may.value, waits.value], [true, true]);
    says(true);
    assert.deepEqual([may.value, waits.value], [true, false]);
});

test('whoever has not finds none, before the answer and after it', () => {
    const { may, says } = page(['workforce.view'], 'workforce.knowledge');
    assert.equal(may.value, false);
    says(false);
    assert.equal(may.value, false);
});

test('what the server says holds: a right that is none here takes the step away, and so does an answer that did not come', () => {
    const one = page(['workforce.knowledge'], 'workforce.knowledge');
    one.says(false);
    assert.equal(one.may.value, false);
    const other = page(['workforce.knowledge'], 'workforce.knowledge');
    other.fails();
    assert.equal(other.may.value, false);
});

test('a step that is everybody’s who may open the page needs no right', () => {
    assert.equal(page([]).may.value, true);
});
