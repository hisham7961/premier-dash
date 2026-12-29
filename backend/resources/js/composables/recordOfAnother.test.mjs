/*
 * A record belongs to one company. Whoever chooses another one beside it comes to that company's register
 * of such records, and nobody is told that the record is not there.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { createMemoryHistory, createRouter } from 'vue-router';
import { registerOf } from '../lib/legalTrail.js';
import { openPage } from '../testing/openPage.mjs';
import { legalEntities } from '../testing/legal.mjs';

test('the register of a record lies past the record its page is a step of, and names no company', () => {
    const page = { template: '<i />' };
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/papers', name: 'papers', component: page },
            { path: '/papers/:paper(\\d+)', name: 'paper', component: page, meta: { within: 'papers' } },
            { path: '/papers/:paper(\\d+)/copy', name: 'copy', component: page, meta: { within: 'paper' } },
            { path: '/work/:part', name: 'part', component: page },
            { path: '/work/:part/:one(\\d+)', name: 'one', component: page, meta: { within: 'part' } },
        ],
    });
    const from = (path) => registerOf(router, router.resolve(path)).fullPath;

    assert.equal(from('/papers/12?entity=7&company=3'), '/papers');
    assert.equal(from('/papers/12/copy?entity=7'), '/papers');
    assert.equal(from('/work/controls/4?entity=7'), '/work/controls');
});
