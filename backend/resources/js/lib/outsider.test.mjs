/*
 * Where somebody from outside the business can go on the screen, and under which engagement.
 *
 * The server refuses the rest by itself and writes every refusal down, in a log the business reads.
 * So what is let in here has to be what it answers for.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
// What the router looks for as it loads stands here.
import '../testing/openPage.mjs';
import { scopedParams, setRequestEntity, setRequestScope } from '../api/client.js';
import { PAGES, pagesEngagedFor } from '../testing/pages.mjs';
import { engagementFor, mayFollow, wayIn } from './outsider.js';

const { routes } = await import('../router.js');
const all = (list) => list.flatMap((route) => [route, ...all(route.children ?? [])]);
const pages = new Map(all(routes).filter(({ name }) => name).map((route) => [route.name, route]));

/** With the pages the server says each of its areas opens. */
const engaged = (id, state, areas) => ({ entity: { id }, state, areas, pages: pagesEngagedFor(areas) });
const tax = engaged(1, 'standing', ['tax']);
const papers = engaged(2, 'standing', ['documents', 'reports']);
const over = engaged(3, 'ended', ['tax']);
const engagements = [tax, papers, over];
const to = (name, query = {}) => ({ name, meta: pages.get(name)?.meta ?? {}, path: '/page', query, params: {}, hash: '' });

test('every part an engagement can open has pages, and each of them is one page of this client', () => {
    const engagement = readFileSync(new URL('../../../app/Domain/Access/Engagement.php', import.meta.url), 'utf8');
    const areas = [...engagement.match(/const AREAS = \[([^\]]+)\]/)[1].matchAll(/'(\w+)'/g)].map(([, area]) => area);
    const opened = pagesEngagedFor(areas);
    assert.deepEqual(areas.filter((area) => opened[area].length === 0), []);
    assert.deepEqual([...PAGES.values()].filter(({ engaged_for: area }) => area && !areas.includes(area)), []);

    const named = Object.values(opened).flat();
    assert.deepEqual(named.filter((name) => !pages.has(name)), []);
    assert.equal(new Set(named).size, named.length);
});

test('a page opens under the engagement its address names, and what the other one opened does not open it', () => {
    assert.equal(wayIn(to('legal.taxPosition', { entity: '1' }), engagements, null), true);
    assert.equal(wayIn(to('legal.taxPosition', { entity: '2' }), engagements, null), null);
    assert.equal(wayIn(to('legal.simulator'), engagements, null), null);

    // One that has ended is named on their own page of it.
    assert.deepEqual(wayIn(to('legal.taxPosition', { entity: '3' }), engagements, null), { name: 'legal.portal', query: { entity: 3 } });
});

test('an address that names no entity is given the one whose engagement opens it, the last one read before the others', () => {
    assert.deepEqual(wayIn(to('legal.documents', { page: '2' }), engagements, 1), { path: '/page', query: { page: '2', entity: 2 }, hash: '' });

    const both = [tax, engaged(2, 'standing', ['tax'])];
    assert.equal(wayIn(to('legal.taxPosition'), both, 2).query.entity, 2);
    assert.equal(wayIn(to('legal.taxPosition'), both, null).query.entity, 1);
});

test('they start at their engagement, and their own pages and account open whatever it opens', () => {
    for (const name of ['dashboard', 'legal.overview']) assert.equal(wayIn(to(name), engagements, null).name, 'legal.portal');
    for (const name of ['legal.portal', 'legal.portal.log', 'settings', 'notifications']) assert.equal(wayIn(to(name), [over], null), true, name);

    // Reports are among their own pages, and open to one whose engagement names them.
    assert.equal(wayIn(to('legal.portal.reports', { entity: '2' }), engagements, null), true);
    assert.equal(wayIn(to('legal.portal.reports', { entity: '1' }), engagements, null).name, 'legal.portal');
    assert.equal(mayFollow(papers, to('legal.portal.reports')), true);
    assert.equal(mayFollow(tax, to('legal.portal.reports')), false);
    assert.equal(mayFollow(over, to('legal.taxPosition')), false);
});

test('an entity they were never engaged for is nobody they are told of', () => {
    assert.equal(engagementFor(engagements, 9), null);
    assert.equal(engagementFor(engagements, null, 9), tax);
});

test('a request says which entity it is for, and says nothing of it for somebody who works here', () => {
    setRequestScope(() => []);
    setRequestEntity(() => 2);
    assert.deepEqual(scopedParams('/legal/status', { page: 2 }), { page: 2, entities: 2 });
    assert.deepEqual(scopedParams('/legal/packs/1'), { entities: 2 });

    // An address that names it already, a request that does, and what is about no entity stay as they are.
    for (const path of ['/legal/entities', '/legal/entities/1/tax-position', '/legal/portal', '/notifications', '/auth/me']) assert.equal(scopedParams(path, undefined), undefined, path);
    assert.deepEqual(scopedParams('/legal/documents', { entities: [1] }), { entities: [1] });
    assert.deepEqual(scopedParams('/legal/something', undefined, { legal_entity_id: 1 }), undefined);

    setRequestEntity(() => null);
    assert.equal(scopedParams('/legal/status', undefined), undefined);
});
