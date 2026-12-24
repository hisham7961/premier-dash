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
import { engagementFor, isInTheirPart, mayFollow, wayIn } from './outsider.js';

const { routes } = await import('../router.js');
const all = (list) => list.flatMap((route) => [route, ...all(route.children ?? [])]);
const pages = new Map(all(routes).filter(({ name }) => name).map((route) => [route.name, route]));

/** With the pages the server says each of its areas opens, for the names that were given. */
const engaged = (id, state, areas, pages = []) => ({ entity: { id }, state, areas, pages, ...pagesEngagedFor(areas, state === 'standing' ? pages : null) });
const tax = engaged(1, 'standing', ['tax'], ['tax_position']);
const papers = engaged(2, 'standing', ['documents', 'reports'], ['report:registers']);
const over = engaged(3, 'ended', ['tax']);
/** Every name a page about the whole entity is given under. */
const NAMES = [...new Set([...PAGES.values()].map(({ given_as: as }) => as).filter(Boolean))];
const engagements = [tax, papers, over];
const to = (name, query = {}) => ({ name, meta: pages.get(name)?.meta ?? {}, path: '/page', query, params: {}, hash: '' });

test('every part an engagement can open has pages, and each of them is one page of this client', () => {
    const engagement = readFileSync(new URL('../../../app/Domain/Access/Engagement.php', import.meta.url), 'utf8');
    const areas = [...engagement.match(/const AREAS = \[([^\]]+)\]/)[1].matchAll(/'(\w+)'/g)].map(([, area]) => area);
    const { open_pages: opened } = pagesEngagedFor(areas, NAMES);
    assert.deepEqual(areas.filter((area) => !opened[area]), []);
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

test('a page about the whole entity opens where it was given by its name, and the lists of records with their part', () => {
    const areas = [...new Set([...PAGES.values()].map(({ engaged_for: area }) => area).filter(Boolean))];
    const everything = engaged(1, 'standing', areas);

    for (const given of NAMES) {
        for (const { id: name } of [...PAGES.values()].filter(({ given_as: as }) => as === given)) {
            assert.equal(mayFollow(everything, to(name)), false, name);
            assert.equal(mayFollow(engaged(1, 'standing', areas, [given]), to(name)), true, name);
            // The part it is in is still what the engagement names, so they are told that it was not assigned.
            assert.equal(isInTheirPart(everything, name), true, name);
        }
    }
    for (const name of ['legal.documents', 'legal.document', 'legal.duty', 'legal.calendar', 'legal.risks', 'legal.case', 'legal.rule', 'legal.filings']) assert.equal(mayFollow(everything, to(name)), true, name);
    assert.equal(mayFollow(engaged(2, 'standing', ['documents'], ['tax_position']), to('legal.taxPosition')), false);

    // The names are the server's.
    const registers = readFileSync(new URL('../../../app/Domain/Access/AdviserAssignments.php', import.meta.url), 'utf8').match(/const REGISTERS = \[([\s\S]*?)\n    \];/)[1];
    const known = [...registers.matchAll(/^        '(\w+)' =>/gm)].map(([, one]) => one);
    assert.deepEqual([...NAMES, 'risk_picture'].sort(), known.sort());
});

test('a page about one record is followed where the engagement opens that record, and the law opens every rule', () => {
    const areas = ['obligations', 'filings', 'documents', 'cases', 'rules', 'tax'];
    const open = { obligation: [7], filing: [31], document: [5], letter: [6], case: [2], risk: [9], rule_version: [3], data_room: [4] };
    const given = { ...engaged(1, 'standing', areas, ['tax_position']), open_records: open };
    const about = (name, id) => ({ ...to(name), params: { [pages.get(name).meta.record.in]: String(id) } });
    const records = [...pages.values()].filter(({ meta }) => meta?.record);

    // Each kind that has a page is a kind the server gives by number, and its place is in the address.
    const kinds = readFileSync(new URL('../../../app/Models/AdviserAssignment.php', import.meta.url), 'utf8').match(/AREA_OF = \[([^\]]+)\]/)[1];
    assert.deepEqual(records.map(({ meta }) => meta.record.kind).sort(), Object.keys(open).sort());
    for (const { name, path, meta: { record } } of records) {
        assert.ok(kinds.includes(`'${record.kind}'`) && path.includes(`:${record.in}`), name);
        assert.equal(mayFollow(given, about(name, open[record.kind][0])), true, name);
        assert.equal(mayFollow(given, about(name, 99)), false, name);
        assert.equal(mayFollow({ ...given, open_records: {} }, about(name, open[record.kind][0])), false, name);
    }

    // One record opens no page about the whole entity, and what is worked out on such a page is part of it.
    assert.equal(mayFollow(given, to('legal.status')), false);
    assert.equal(mayFollow(given, { ...to('legal.taxWorking'), params: { working: '99' } }), true);
    assert.equal(mayFollow({ ...engaged(1, 'standing', areas, ['law']), open_records: {} }, about('legal.rule', 99)), true);
    // The part has to be one the engagement names as well.
    assert.equal(mayFollow({ ...engaged(1, 'standing', ['tax']), open_records: open }, about('legal.duty', 7)), false);
});

test('an address that names no entity is given the one whose engagement opens it, the last one read before the others', () => {
    assert.deepEqual(wayIn(to('legal.documents', { page: '2' }), engagements, 1), { path: '/page', query: { page: '2', entity: 2 }, hash: '' });

    const both = [tax, engaged(2, 'standing', ['tax'], ['tax_position'])];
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
