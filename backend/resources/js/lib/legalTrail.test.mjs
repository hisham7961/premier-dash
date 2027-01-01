/*
 * The way back from a record: held in its address, one step and not a chain, and never a way to
 * another site or to a page its reader may not open.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
// What the router looks for as it loads stands here too.
import { openPage } from '../testing/openPage.mjs';
import { asksOf } from '../testing/pages.mjs';
import { visit } from '../testing/visit.mjs';
import { holdWayBack, nameOfPlace, trailOf } from './legalTrail.js';
import en from '../i18n/en.js';
import ar from '../i18n/ar.js';

const { createMemoryHistory, createRouter } = await import('vue-router');
const { routes } = await import('../router.js');

const center = routes.find(({ path }) => path === '/legal').children;
const everything = () => true;
const drawn = ({ component, children, ...route }) => ({ ...route, ...(component && { component: { render: () => null } }), ...(children && { children: children.map(drawn) }) });

/** The app's own table with nothing to load, opened at an address as a browser opens one. */
async function at(address) {
    const router = createRouter({ history: createMemoryHistory(), routes: routes.map(drawn) });
    router.beforeResolve(holdWayBack(router));
    await router.push(address);

    return {
        router,
        go: async (to) => { await router.push(to); return router.currentRoute.value.fullPath; },
        address: () => router.currentRoute.value.fullPath,
        trail: (can = everything) => trailOf(router, router.currentRoute.value, can).map(({ to, name, isBefore }) => [isBefore ? 'before' : 'list', to, name]),
        async back() {
            router.back();
            for (let turn = 0; turn < 5; turn += 1) await new Promise((resolve) => setTimeout(resolve, 0));
        },
    };
}

test('a record says which list it belongs to, and nobody who opens the record is refused the list', () => {
    const tabs = ['legal.taxLedger.register'];
    const records = center.filter(({ path, name }) => path.includes(':') && !tabs.includes(name));

    assert.ok(records.length > 35, `only ${records.length} records were found`);
    assert.deepEqual(records.filter(({ meta }) => !meta.within).map(({ name }) => name), []);

    for (const { name, meta } of records) {
        const list = center.find((route) => route.name === (meta.within.name ?? meta.within));
        assert.ok(list, `${name} is within a page that is not there`);
        assert.deepEqual(asksOf(list.name).filter((key) => !asksOf(name).includes(key)), [], name);
    }
});

test('every page somebody can come from has a name in both languages', async () => {
    const { router } = await at('/legal');
    const pages = routes.flatMap((route) => [route, ...(route.children ?? [])])
        .filter(({ name, redirect }) => name && !redirect && !['login', 'password', 'forbidden', 'not-found'].includes(name));
    const examples = { register: 'credits', check: 'payment_status', module: 'licences_permits', year: '2025', scenarios: '7,8' };
    const names = pages.flatMap((route) => {
        const wanted = [...route.path.matchAll(/:(\w+)/g)].map(([, part]) => part);
        const place = (over) => nameOfPlace(router.resolve({ name: route.name, params: Object.fromEntries(wanted.map((part) => [part, over ?? examples[part] ?? '5'])) }));

        return route.name === 'legal.taxLedger.register' ? ['credits', 'provisions', 'results'].map(place) : [place()];
    });

    assert.ok(names.length > 120);
    for (const words of [en, ar]) {
        assert.deepEqual([...new Set(names)].filter((key) => typeof key.split('.').reduce((node, part) => node?.[part], words) !== 'string'), []);
    }
});

test('a list is returned to as it was left, and a reload keeps the way', async () => {
    const reader = await at('/legal/risks?severity=high&page=2');
    const address = await reader.go('/legal/risks/5?entity=3');
    const expected = [['list', '/legal/risks?severity=high&page=2', 'legal.modules.risks']];

    assert.deepEqual(reader.trail(), expected);
    assert.deepEqual((await at(address)).trail(), expected, 'after a reload');

    // Opened by itself, it leads to the list of the same company.
    assert.deepEqual((await at('/legal/risks/5?entity=3')).trail(), [['list', '/legal/risks?entity=3', 'legal.modules.risks']]);
});

test('from elsewhere both are offered: the list, and the page before', async () => {
    const reader = await at('/legal');
    await reader.go('/legal/status/16');
    assert.deepEqual(reader.trail(), [['list', '/legal/status', 'legal.modules.status'], ['before', '/legal', 'legal.modules.overview']]);

    const outside = await at('/products/8');
    await outside.go('/legal/products/8');
    assert.deepEqual(outside.trail().at(-1), ['before', '/products/8', 'legal.trail.before']);

    // A page that is no record keeps nothing.
    assert.equal(await outside.go('/legal/risks'), '/legal/risks');
    assert.deepEqual(outside.trail(), []);
});

test('one step is kept and not a chain, and going back is not coming from anywhere', async () => {
    const reader = await at('/legal');
    await reader.go('/legal/risks/5');
    await reader.go('/legal/cases/9');
    assert.deepEqual(reader.trail().at(-1), ['before', '/legal/risks/5', 'legal.trail.risk']);

    assert.equal(await reader.go('/legal/risks/5'), '/legal/risks/5');
    assert.deepEqual(reader.trail(), [['list', '/legal/risks', 'legal.modules.risks']]);

    // From a company's own page to who may open it, and back up to the company.
    const company = await at('/legal/entities/12/people');
    await company.go('/legal/entities/12/access');
    assert.deepEqual(company.trail(), [['list', '/legal/entities/12/people', 'legal.trail.company']]);
    assert.equal(await company.go('/legal/entities/12'), '/legal/entities/12');
});

test('another part or filter of a record keeps its way back, and a form hands it on', async () => {
    const entering = await at('/legal/entities');
    await entering.go('/legal/onboarding/4/people');
    assert.equal(await entering.go('/legal/onboarding/4/tax'), '/legal/onboarding/4/tax?back=/legal/entities');
    assert.equal(await entering.go('/legal/onboarding/4/tax?view=all'), '/legal/onboarding/4/tax?view=all&back=/legal/entities');

    const writing = await at('/legal/guardrails?posture=block');
    await writing.go('/legal/guardrails/policies/new/write');
    assert.equal(await writing.go('/legal/guardrails/policies/13'), '/legal/guardrails/policies/13?back=/legal/guardrails?posture=block');

    const changing = await at('/legal/guardrails/policies/13');
    await changing.go('/legal/guardrails/policies/13/write');
    assert.equal(await changing.go('/legal/guardrails/policies/13'), '/legal/guardrails/policies/13');

    // The form of a record is never offered as the page before the record it wrote, in the connected companies neither.
    for (const [form, record] of [['/enterprise/excellence/procedures/new', '/enterprise/excellence/procedures/13'], ['/enterprise/excellence/improvements/new', '/enterprise/excellence/improvements/5']]) {
        const begun = await at('/legal/entities');
        await begun.go(form);
        assert.equal(await begun.go(record), `${record}?back=/legal/entities`);
    }
});

test('the browser\'s own back button finds every address as it was', async () => {
    const reader = await at('/legal');
    await reader.go('/legal/risks/5');
    const held = reader.address();
    await reader.go('/legal/calendar');
    await reader.back();
    assert.equal(reader.address(), held);
    await reader.back();
    assert.equal(reader.address(), '/legal', 'the reader is not held on the record');

    // One that was typed by hand holds no way back, and gains none on the way through the history.
    const typed = await at('/legal/risks/5');
    await typed.go('/legal/calendar');
    await typed.back();
    assert.equal(typed.address(), '/legal/risks/5');
});

test('another site, a page that is not there and the record itself are never offered', async () => {
    const refused = [
        '//example.org/legal', '/\\example.org', 'https://example.org', 'javascript:alert(1)', 'legal/risks', '', '/no/such/page',
        '/login', '/forbidden', '/admin/tax', '/legal/risks/5?view=other',
    ];

    for (const back of refused) {
        const reader = await at({ path: '/legal/risks/5', query: { back } });
        assert.deepEqual(reader.trail(), [['list', '/legal/risks', 'legal.modules.risks']], back);
    }

    const twice = await at('/legal/risks/5?back=/legal&back=/products');
    assert.deepEqual(twice.trail(), [['list', '/legal/risks', 'legal.modules.risks']]);
});

test('a page the reader may not open is not offered, and its address asks for the permission again', async () => {
    const reader = await at('/legal/risks/5?back=/products');
    const mayReadTheCenter = (place) => asksOf(place.name).every((key) => key === 'legal.view');

    assert.equal(reader.trail().length, 2);
    assert.deepEqual(reader.trail(mayReadTheCenter), [['list', '/legal/risks', 'legal.modules.risks']]);

    // The step is an ordinary address, so the one guard of every page stands before it.
    assert.deepEqual(asksOf(reader.router.resolve(reader.trail().at(-1)[1]).name), ['products.view']);

    const page = await openPage('/products', { permissions: ['legal.view'] });
    assert.equal(page.where().name, 'forbidden');
    page.close();
});

test('it stands over a record, under the name of the page, in the reader\'s language', async () => {
    const gone = { '/legal/closing/periods/11': () => new Response('{}', { status: 404 }) };
    const address = '/legal/closing/11?back=/legal/calendar?span=own';

    assert.match(await visit(address, gone), /^\s*[^\n]+\n[^]*Financial closing\s*Back to Calendar\n\s*This closing period is not here/);
    assert.match(await visit(address, gone, { locale: 'ar' }), /الإقفال المالي\s*العودة إلى التقويم\n/);
    assert.doesNotMatch(await visit('/legal/closing/11?back=/products', gone, { permissions: ['legal.view'] }), /Back to/);

    await visit(address, gone, {}, (page) => {
        const step = page.all('a').find((link) => link.text() === 'Back to Calendar');
        assert.equal(step.props.href, '/legal/calendar?span=own');
    });
});
