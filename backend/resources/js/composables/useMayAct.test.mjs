import { test } from 'node:test';
import assert from 'node:assert/strict';
import { openPage } from '../testing/openPage.mjs';
import { routes } from '../router.js';
import { itIsTheirs, mayActIn, sayWhoMayAct } from './useMayAct.js';

const { defineComponent, h } = await import('vue');
const [{ default: Tile }, { default: NeedsYou }] = await Promise.all([import('../components/layout/Tile.vue'), import('../components/layout/NeedsYou.vue')]);
let isTheirs = false;
const Frame = defineComponent({ setup(props, { slots }) { sayWhoMayAct(); return () => slots.default(); } });
const Page = defineComponent({ setup(props, { slots }) { if (isTheirs) itIsTheirs(); return () => slots.default(); } });
routes.push({ path: '/legal/probe-lime', component: defineComponent({ setup: () => () => h(Frame, null, () => h(Page, null, () => [
    h(Tile, { title: 'Passed and not settled', rank: 'signal' }),
    h(NeedsYou, { title: 'What waits', nothing: 'Nothing waits.', items: [{ key: 1, title: 'Return of tax on sales' }] }),
])) }) });

/** The blocks of the page, by the hue they stand on. */
async function hues(permissions) {
    const page = await openPage('/legal/probe-lime', { permissions });
    const words = page.all('section').concat(page.all('article')).map((piece) => String(piece.props.class ?? '')).join(' ');
    page.close();

    return { lime: (words.match(/block--lime/g) ?? []).length, graphite: (words.match(/block--graphite/g) ?? []).length };
}

test('whoever may only look at a center has nothing to take there', () => {
    assert.equal(mayActIn(['legal.view', 'legal.view_privileged', 'finance.approve_consolidation'], 'legal'), false);
    assert.equal(mayActIn(['strategy.view', 'strategy.use_ai', 'strategy.view_sources'], 'strategy'), false);
    assert.equal(mayActIn([], 'workforce'), false);
});

test('one right to do something in a center is enough, and tax belongs to the law', () => {
    assert.equal(mayActIn(['legal.view', 'legal.manage_documents'], 'legal'), true);
    assert.equal(mayActIn(['legal.view', 'tax.prepare_returns'], 'legal'), true);
    assert.equal(mayActIn(['finance.view', 'books.approve'], 'finance'), true);
});

test('a center that knows no act leaves its pages as they are', () => {
    for (const center of ['overview', 'sales', 'customers', 'tools']) assert.equal(mayActIn(['sales.view'], center), true, center);
});

test('what waits stands on lime for whoever can take it on, and on graphite for whoever may only look', async () => {
    assert.deepEqual(await hues(['legal.view', 'legal.manage_obligations']), { lime: 2, graphite: 0 });
    assert.deepEqual(await hues(['legal.view']), { lime: 0, graphite: 2 });
    assert.deepEqual(await hues(undefined), { lime: 2, graphite: 0 });
});

test('on a page of their own work what waits is on lime for everybody', async () => {
    isTheirs = true;
    assert.deepEqual(await hues(['legal.view']), { lime: 2, graphite: 0 });
    isTheirs = false;
});
