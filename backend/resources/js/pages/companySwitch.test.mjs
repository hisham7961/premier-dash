/*
 * Another company is chosen at the top while a page is open.
 *
 * Every page the router knows is opened on the first company, and then the second is chosen while its
 * answers are held back. Whatever the page had asked for the first is asked again for the second, and
 * nothing of the first is still readable. The pages come from the router's own list, so that a new
 * one is held to this by being there.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { NOT_YET, openPage } from '../testing/openPage.mjs';

const { routes } = await import('../router.js');

const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const MARK = 'Belonging-to-the-first';

/** A record with a word in every place a page is likely to read a name from. */
const row = Object.fromEntries(['name', 'title', 'number', 'reference', 'label', 'display_name', 'subject', 'code', 'origin', 'sku', 'partner', 'warehouse', 'product']
    .map((key) => [key, MARK]).concat([['id', 1], ['company_id', 1], ['state', 'draft'], ['is_active', true]]));
const meta = { total: 1, current_page: 1, last_page: 1, per_page: 25 };

/** From an answer with something to show, to a server that is down: the first the page can draw. */
const ANSWERS = [
    { data: [row], meta },
    { data: row, meta },
    { data: [], meta: { ...meta, total: 0 } },
    () => new Response(JSON.stringify({ message: 'down' }), { status: 503 }),
];

const chosenFor = (asked) => asked.query.getAll('companies[]').join();
const about = (asked) => asked.method === 'GET' && !asked.path.startsWith('/auth/');

/**
 * Asked once for the application and not for a company, or asked again by whoever needs it next.
 * Each with its reason: nothing here is a figure or a record.
 */
const NOT_OF_A_COMPANY = new Set([
    '/ai/status', // whether the assistant is switched on
    '/dashboards/1', // how one dashboard is arranged; its figures are `/dashboards/1/render`
]);

function addresses(list, above = '') {
    return list.flatMap(({ path, children, redirect, meta: about }) => {
        const whole = path.startsWith('/') ? path : `${above}/${path}`.replace(/\/$/, '');
        if (redirect || about?.guest || about?.layout === 'bare' || path.includes(':pathMatch') || path.includes('(.*)')) return children ? addresses(children, whole) : [];

        return [...(children ? addresses(children, whole) : [whole])];
    });
}

const paths = [...new Set(addresses(routes))].map((path) => path.replace(/:\w+(\([^)]*\))?\??/g, '1'));
let marked = 0;

async function opened(path, forTheSecond) {
    for (const answer of ANSWERS) {
        const said = (asked) => (typeof answer === 'function' ? answer(asked) : answer);
        try {
            return await openPage(path, {
                companies,
                selected: [1],
                otherwise: (asked) => (asked.path.startsWith('/auth/') ? { data: [] } : chosenFor(asked) === '2' ? forTheSecond(said(asked)) : said(asked)),
            });
        } catch { /* It reads an answer of a shape of its own. The next one is tried. */ }
    }
    throw new Error(`${path} could not be opened`);
}

for (const path of paths) {
    test(`${path} leaves nothing of the first company under the name of the second`, async () => {
        const page = await opened(path, () => NOT_YET);
        if (page.text().includes(MARK)) marked += 1;
        const soFar = page.asked.length;

        await page.choose([2]);

        assert.doesNotMatch(page.text(), new RegExp(MARK));
        assert.deepEqual(page.asked.slice(soFar).filter((one) => about(one) && chosenFor(one) !== '2').map((one) => one.path), [], 'asked for the company that was left');
        page.close();
    });

    test(`${path} asks for the second company what it asked for the first`, async () => {
        const page = await opened(path, (answer) => answer);
        const before = page.asked.filter((one) => about(one) && chosenFor(one) === '1').map((one) => one.path);
        const soFar = page.asked.length;

        await page.choose([2]);

        const again = new Set(page.asked.slice(soFar).filter((one) => chosenFor(one) === '2').map((one) => one.path));
        assert.deepEqual([...new Set(before)].filter((one) => !again.has(one) && !NOT_OF_A_COMPANY.has(one)), []);
        page.close();
    });
}

test('a list begins again from its first page, and out of a warehouse of the company that was left', async () => {
    const page = await openPage('/stock?page=3&warehouse_id=7', { companies, selected: [1], otherwise: { data: [], meta } });
    // The list itself; what is asked for one row only is asked for its count.
    const isList = (one) => one.path === '/inventory/by-item' && one.query.get('per_page') !== '1';
    const last = () => page.asked.findLast(isList).query;
    assert.equal(last().get('page'), '3');
    assert.equal(last().get('warehouse_id'), '7');
    const soFar = page.asked.length;

    await page.choose([2]);

    assert.equal(last().get('page'), '1');
    assert.equal(last().get('warehouse_id'), null);
    assert.equal(page.asked.slice(soFar).filter(isList).length, 1, 'asked once');
    page.close();
});

test('an answer about the company that was left is dropped when it comes late', async () => {
    let late;
    const order = (number) => ({ data: [{ ...row, number }], meta });
    const page = await openPage('/orders', {
        companies, selected: [1], otherwise: { data: [], meta },
        answers: { '/orders': (asked) => (chosenFor(asked) === '1' && asked.query.get('page') === '2'
            ? new Promise((resolve) => { late = () => resolve(order('LATE-1')); })
            : order(`OF-${chosenFor(asked)}`)) },
    });
    assert.match(page.text(), /OF-1/);
    const turning = page.click('Next').catch(() => null);
    // Until it has been asked for, however busy the machine is.
    while (late === undefined) await new Promise((resolve) => { setTimeout(resolve, 2); });
    const choosing = page.choose([2]);
    late();
    await Promise.all([turning, choosing]);
    assert.match(page.text(), /OF-2/);
    assert.doesNotMatch(page.text(), /LATE-1|OF-1/);
    page.close();
});

test('the same question asked again leaves its answer where it is, and one that failed is not shown as if it had not', async () => {
    const page = await openPage('/finance', { companies, selected: [1], otherwise: { data: [], meta } });
    page.close();
    const { effectScope } = await import('vue');
    const { useResource } = await import('../composables/useResource.js');
    const { ApiError } = await import('../api/client.js');
    const scope = effectScope();
    await scope.run(async () => {
        const answers = [];
        const resource = useResource(() => new Promise((resolve, reject) => { answers.push({ resolve, reject }); }));
        const first = resource.load();
        answers[0].resolve('the first');
        await first;
        const second = resource.load();
        assert.equal(resource.data.value, 'the first');
        answers[1].reject(new ApiError(503, {}));
        await second;
        assert.equal(resource.state.value, 'error');
        const third = resource.load();
        assert.equal(resource.data.value, null, 'what could not be refreshed is not drawn as if it had been');
        answers[2].resolve('the third');
        await third;
        const fourth = resource.load();
        answers[3].reject(new ApiError(403, {}));
        await fourth;
        assert.equal(resource.data.value, null, 'what may no longer be read is gone');
    });
    scope.stop();
});

test('an answer to the narrowing before stands dimmed until its own comes, and goes when the new one fails', async () => {
    const { createSSRApp, effectScope, h, ref } = await import('vue');
    const { renderToString } = await import('vue/server-renderer');
    const { createPinia, setActivePinia } = await import('pinia');
    const { useResource } = await import('../composables/useResource.js');
    const { default: ResourceState } = await import('../components/ResourceState.vue');
    const pinia = createPinia();
    setActivePinia(pinia);
    const drawn = (resource) => renderToString(
        createSSRApp({ render: () => h(ResourceState, { resource }, () => h('p', resource.data.value)) }).use(pinia),
    );
    const scope = effectScope();
    await scope.run(async () => {
        const answers = [];
        const status = ref('open');
        const resource = useResource(
            () => new Promise((resolve, reject) => { answers.push({ resolve, reject }); }),
            { also: () => status.value },
        );
        const first = resource.load();
        answers[0].resolve('the open ones');
        await first;
        assert.doesNotMatch(await drawn(resource), /aria-busy/);

        status.value = 'closed';
        const second = resource.load();
        assert.match(await drawn(resource), /aria-busy="true"[^]*the open ones/);
        answers[1].reject(new Error('down'));
        await second;
        assert.doesNotMatch(await drawn(resource), /the open ones/);
    });
    scope.stop();
});

test('enough of the pages had something of the first company to show', () => {
    assert.ok(paths.length > 100, `${paths.length} pages`);
    assert.ok(marked > 40, `${marked} pages showed the first company's record`);
});
