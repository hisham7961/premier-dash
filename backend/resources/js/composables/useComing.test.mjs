import assert from 'node:assert/strict';
import test from 'node:test';
import { ref } from 'vue';
import { useComing } from './useComing.js';

const answer = (state, data = null) => ({ state: ref(state), data: ref(data) });

test('a place is kept while an answer is on its way for the first time, and no longer', () => {
    const one = answer('loading'), other = answer('ready', {});
    const isComing = useComing(one, other);
    assert.equal(isComing.value, true);
    one.state.value = 'ready'; one.data.value = {};
    assert.equal(isComing.value, false);
    // Asked again with the former answer still standing there: nothing moves.
    one.state.value = 'loading';
    assert.equal(isComing.value, false);
});

test('what nobody asked for, and what was refused, is not on its way', () => {
    assert.equal(useComing(answer('idle'), answer('forbidden')).value, false);
    assert.equal(useComing({ isComing: ref(true) }).value, true);
});
