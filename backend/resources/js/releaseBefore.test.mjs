/*
 * What the web of the release before offered it offers still, and at the same right.
 *
 * `release_before.json` was written from that release by `tools/release/fixture.sh`, with the reader that
 * reads this application here: its pages with what each asks for, the entries of its menu, and every
 * address of the server it asked. What is different on purpose is named below with its reason, and a name
 * that is no difference any more fails as well. What the server and the phone app offer is held by
 * `ReleaseBeforeTest` and `release_before_test.dart`.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { offeredBy } from '../../../tools/release/pages.mjs';

const { createMemoryHistory, createRouter } = await import('vue-router');
const { routes } = await import('./router.js');

const before = JSON.parse(readFileSync(new URL('../../tests/Fixtures/release_before.json', import.meta.url), 'utf8')).web;
const now = await offeredBy(fileURLToPath(new URL('../..', import.meta.url)));

/** A page that stands somewhere else now, and where. Its old address leads there. */
const MOVED = {};

/**
 * A page that asks for something else than it did, and why. The owner divided tax into permissions of its
 * own: docs/UPGRADE.md, "Who may do what with tax".
 */
const DECIDED_SINCE = {
    // What its answer asks for. It asked for a permission of administration and then answered nobody who
    // could not read tax as well. Who changes something there is asked for `tax.manage_settings`, which
    // whoever could do it before was given.
    '/legal/tax': ['finance.view', 'finance.view_tax', 'tax.view_registrations'],
    // Amounts of tax. Given to whoever could read them, and what is not about tax asks for nothing more.
    '/legal/tax-position': ['legal.view', 'tax.view_exposure'],
    // What the page's own answer asked for already: with less, it opened on a refusal.
    '/outlook': ['dashboard.view', 'dashboard.view_forecasts'],
    '/subscriptions': ['sales.view', 'dashboard.view', 'sales.view_subscriptions'],
    '/cash-flow': ['finance.view', 'dashboard.view'],
    '/what-if': ['finance.view', 'dashboard.view', 'finance.view_simulations'],
    '/reorder': ['inventory.view', 'dashboard.view'],
};

/** What is not asked any more. Both were written down in `api/endpoints.js` and no page ever asked them. */
const NEVER_ASKED = ['delete /analytics/cash-flow/assumptions/{}', 'get /legal/tasks'];

/** Of what stands here, only what stood there: what came since is no difference. */
const still = (all, of) => Object.fromEntries(Object.keys(of).filter((name) => name in all).map((name) => [name, all[name]]));

test('every page is there and asks for what it asked, but for what was moved or decided', () => {
    assert.ok(Object.keys(before.pages).length > 50);
    assert.deepEqual(still(now.pages, before.pages), {
        ...before.pages,
        ...Object.fromEntries(Object.entries(MOVED).map(([at, to]) => [at, { leads: to }])),
        ...Object.fromEntries(Object.entries(DECIDED_SINCE).map(([at, asks]) => [at, { ...before.pages[at], asks }])),
    });

    for (const at of [...Object.keys(MOVED), ...Object.keys(DECIDED_SINCE)]) {
        assert.notDeepEqual(now.pages[at], before.pages[at], `${at} is named as different and is not`);
    }
});

test('an address that leads elsewhere takes with it what stood behind it', async () => {
    // The same addresses with nothing drawn at them.
    const bare = (all) => all.map(({ component, children, ...rest }) => ({
        ...rest,
        ...(component && { component: { render: () => null } }),
        ...(children && { children: bare(children) }),
    }));
    const router = createRouter({ history: createMemoryHistory(), routes: bare(routes) });
    const leading = Object.keys(before.pages).filter((at) => now.pages[at].leads);

    assert.ok(leading.length > 0);

    for (const at of leading) {
        await router.push(`${at}?company=7#rates`);
        assert.equal(router.currentRoute.value.fullPath, `${now.pages[at].leads}?company=7#rates`, at);
    }
});

test('every entry of the menu is offered to the same readers', () => {
    assert.ok(Object.keys(before.menu).length > 40);
    // An entry is offered to whoever may open its page. The parts of the center have a menu of their own.
    const decided = Object.fromEntries(Object.entries(DECIDED_SINCE).filter(([at]) => at in before.menu));
    assert.deepEqual(still(now.menu, before.menu), { ...before.menu, ...decided });
});

test('whatever a page asked the server for is asked for still', () => {
    assert.ok(before.asks.length > 200);
    assert.deepEqual(before.asks.filter((one) => !now.asks.includes(one)), NEVER_ASKED);
});
