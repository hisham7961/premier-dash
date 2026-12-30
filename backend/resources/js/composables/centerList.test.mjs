import assert from 'node:assert/strict';
import { test } from 'node:test';
import { createApp, ref } from 'vue';
import { routeLocationKey, routerKey } from 'vue-router';
import { listOver } from './centerList.js';

/** What a list with two parts asks for and shows as open, for one address. */
function over(query) {
    const app = createApp({});
    app.provide(routeLocationKey, { path: '/meetings', query });
    app.provide(routerKey, { replace: () => {} });
    let asked = null;
    const list = app.runWithContext(() => listOver(() => ({ scope: ref({}) }), (ask) => { asked = ask; return { data: ref(null) }; })(
        (ask, params) => params, ['part', 'q'], { among: { part: ['coming', 'past'] } },
    ));

    return { filters: list.filters.value, isNarrowed: list.isNarrowed.value, sent: asked(() => {}, null) };
}

test('a part the page does not have is as if none were named, on the page and for the server', async () => {
    const held = over({ part: 'held' });
    assert.deepEqual(held.filters, { part: '', q: '' });
    assert.equal(held.isNarrowed, false);
    assert.deepEqual(await held.sent, {});
});

test('a part it has stands, and what was searched for is never judged', async () => {
    const past = over({ part: 'past', q: 'held' });
    assert.deepEqual(past.filters, { part: 'past', q: 'held' });
    assert.deepEqual(await past.sent, { part: 'past', q: 'held' });
});
