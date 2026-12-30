// A drawing with a file of its own is asked for before its figures are there, and once.
import assert from 'node:assert/strict';
import test from 'node:test';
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
