/*
 * The frame of the strategic center: which company is in view, what an address may say about it, and
 * what stands there while no page can.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { NOT_YET, openPage } from '../../testing/openPage.mjs';
import { routes } from '../../router.js';
import { strategyCompanies } from '../../testing/strategy.mjs';

const { h, defineComponent } = await import('vue');
const { useStrategyApi, useStrategyResource } = await import('../../composables/useStrategyView.js');
const { default: ResourceState } = await import('../../components/ResourceState.vue');

/* Two pages of no piece, so that the frame is held to its contract whichever pages are built. */
const probe = (title) => defineComponent({
    setup() {
        const rows = useStrategyResource((ask) => ask('/probe', { page: 1 }));
        const center = useStrategyApi();

        return () => h('div', [title, h(ResourceState, { resource: rows }, () => h('p', rows.data.value.data.said)), h('button', { onClick: () => center.post('/probe', { done: true }) }, 'Act')]);
    },
});
const list = routes.find(({ path }) => path === '/strategy').children;
const page = (name, of, takes) => list.push({ path: `/strategy/probe-${name}`, component: probe(`Probe ${name}`), meta: { page: { id: undefined, of, takes } } });
page('one', 'company', ['days', 'brand', 'country']);
page('either', 'either', ['days', 'brand', 'country']);

const said = (asked) => ({ data: { said: `Answer for ${asked.path} ${asked.query.get('brand') ?? 'every brand'}` } });
const world = (over = {}) => ({
    '/strategy/center/companies': strategyCompanies(over),
    '/strategy/companies/7/probe': said,
    '/strategy/companies/8/probe': said,
    '/strategy/group/probe': said,
    '/strategy/companies/7/choices': { data: { activity: [], product: [], category: [], market: [], brand: [{ value: 'brand:1', name: 'Rosalie', name_ar: 'روزالي' }] } },
    '/strategy/companies/8/choices': { data: { activity: [], brand: [], product: [], category: [], market: [] } },
});
const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const open = (path, answers = {}, over = {}) => openPage(path, { companies, selected: [1], answers: { ...world(), ...answers }, invented: /\/probe$/, ...over });
const probes = (page) => page.asked.filter(({ path }) => path.endsWith('/probe'));

test('a page asks behind the door of the company in view, with the filters it takes and no other', async () => {
    const page = await open('/strategy/probe-one?entity=7&brand=brand:1&country=OM&market=market:1&range=this_year');
    const [asked] = probes(page);

    assert.equal(asked.path, '/strategy/companies/7/probe');
    assert.deepEqual(['brand', 'country', 'range', 'page', 'market'].map((name) => asked.query.get(name)), ['brand:1', 'OM', 'this_year', '1', null]);
    assert.equal(probes(page).length, 1, 'asked once');
    assert.match(page.text(), /Answer for \/strategy\/companies\/7\/probe brand:1/);
    // By its name, and not by its key.
    assert.match(page.text(), /This year, Rosalie, Oman/);
    page.close();
});

test('an address that names nobody is written out, so that it can be handed on', async () => {
    const page = await open('/strategy/probe-one');

    assert.deepEqual({ ...page.where().query }, { entity: '7', range: 'last_30_days' });
    page.close();
});

test('another company is asked for anew, and a brand of the first does not come along', async () => {
    const page = await open('/strategy/probe-one?entity=7&brand=brand:1&country=OM');
    await page.fill('Company', 8);

    assert.equal(probes(page).at(-1).path, '/strategy/companies/8/probe');
    assert.equal(probes(page).at(-1).query.get('brand'), null);
    assert.equal(probes(page).at(-1).query.get('country'), 'OM', 'a country is no company’s');
    assert.equal(page.where().query.entity, '8');
    assert.equal(page.where().query.brand, undefined);
    assert.deepEqual(page.companies(), [2], 'its books come into view everywhere else');
    page.close();
});

test('an answer about the company that was left is dropped when it comes late', async () => {
    let late;
    const page = await open('/strategy/probe-one?entity=7', { '/strategy/companies/8/probe': () => new Promise((resolve) => { late = () => resolve({ data: { said: 'LATE' } }); }) });
    const leaving = page.fill('Company', 8);
    // Until it has been asked for, however busy the machine is.
    while (late === undefined) await new Promise((resolve) => { setTimeout(resolve, 2); });
    const back = page.fill('Company', 7);
    await new Promise((resolve) => { setTimeout(resolve, 30); });
    late();
    await Promise.all([leaving, back]);

    assert.match(page.text(), /companies\/7/);
    assert.doesNotMatch(page.text(), /LATE/);
    page.close();
});

test('nothing of the first company stays while the second is still thinking', async () => {
    const page = await open('/strategy/probe-one?entity=7', { '/strategy/companies/8/probe': NOT_YET });
    assert.match(page.text(), /companies\/7/);
    await page.fill('Company', 8);
    assert.doesNotMatch(page.text(), /companies\/7/);
    page.close();
});

test('a company that is not in the list is not opened, whatever the address says', async () => {
    const page = await open('/strategy/probe-one?entity=99');

    assert.deepEqual(probes(page), []);
    assert.match(page.text(), /cannot open|not yours|do not have/i);
    page.close();
});

test('several companies are named, cost their permissions, and are never taken from what is chosen elsewhere', async () => {
    const page = await open('/strategy/probe-either?entities=8,7,99', { 'POST /strategy/group/probe': { data: {} } });
    const [asked] = probes(page);
    assert.equal(asked.path, '/strategy/group/probe');
    assert.equal(asked.query.get('entities'), '7,8', 'one that is not theirs is not asked for');
    assert.equal(page.where().query.entity, undefined);

    await page.click('Act');
    const sent = page.asked.at(-1);
    assert.deepEqual([sent.method, sent.path, sent.query.get('entities'), sent.query.get('range')], ['POST', '/strategy/group/probe', '7,8', null]);
    page.close();
});

test('whoever was chosen and is not open is asked for with the others, and with none open nothing is', async () => {
    const some = await open('/strategy/probe-either?entities=7,8', { '/strategy/center/companies': strategyCompanies({ off: [8] }) });
    assert.equal(probes(some)[0].query.get('entities'), '7,8', 'the server says why one is not in the answer');
    some.close();

    const none = await open('/strategy/probe-either?entities=7,8', { '/strategy/center/companies': strategyCompanies({ off: [7, 8] }) });
    assert.ok(probes(none).every(({ path }) => !path.startsWith('/strategy/group')));
    none.close();
});

test('somebody who may not compare is offered one company at a time', async () => {
    const page = await open('/strategy/probe-either', {}, { permissions: ['strategy.view'] });
    assert.doesNotMatch(page.text(), /Compare side by side/);
    assert.equal(probes(page)[0].path, '/strategy/companies/7/probe');
    page.close();
});

test('off, off for this company, and held in part are told apart, and nothing is asked for', async () => {
    for (const [over, words] of [
        [{ isOn: false }, /The center is off/],
        [{ off: [7] }, /The center is off for Rosalie Trading/],
        [{ part: [7] }, /Rosalie Trading is not open to you here/],
        [{ none: true }, /No company is open to you here/],
    ]) {
        const page = await open('/strategy/probe-one?entity=7', { '/strategy/center/companies': strategyCompanies(over) });
        assert.match(page.text(), words);
        assert.deepEqual(probes(page), []);
        page.close();
    }
});

test('what a page is narrowed to is taken up by the button, together, and stands in its address', async () => {
    const page = await open('/strategy/probe-one?entity=7&page=3');
    await page.click('Last 30 days▾').catch(() => page.click('Last 30 days'));
    await page.fill('Brand', 'brand:1');
    assert.equal(probes(page).length, 1, 'half a choice asks nothing');
    await page.click('Show');

    assert.equal(probes(page).at(-1).query.get('brand'), 'brand:1');
    assert.equal(page.where().query.brand, 'brand:1');
    assert.equal(page.where().query.page, undefined, 'another choice begins at the first page');
    page.close();
});

test('a view is saved with its page and what it is narrowed to, and opened at its address', async () => {
    const kept = [{ id: 4, name: 'Oman', page: 'strategy.settings', view: { country: 'OM' } }, { id: 5, name: 'Old', page: 'strategy.gone', view: {} }];
    const page = await open('/strategy/probe-one?entity=7&country=OM', {
        '/strategy/companies/7/views': { data: kept },
        'POST /strategy/companies/7/views': { data: kept[0] },
    });
    await page.click('Saved views');
    assert.match(page.text(), /Old\s*Its page is not open to you now/);
    await page.fill('Name', 'Ours in Oman');
    await page.click('Save this view');
    assert.deepEqual(page.asked.find(({ method }) => method === 'POST').body, { name: 'Ours in Oman', view: { range: 'last_30_days', country: 'OM' } });
    page.close();
});
