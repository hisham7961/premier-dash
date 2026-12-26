/*
 * The frame of the AI Workforce Center: which office is in view, what an address may say about it, and what
 * stands there while no page can.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { NOT_YET, openPage } from '../../testing/openPage.mjs';
import { EVERY_PAGE } from '../../lib/workforce/center.js';
import { WORKFORCE_GROUPS } from '../../lib/workforce/sitemap.js';
import { routes } from '../../router.js';
import { GROUP, NOT_THERE_YET, holderOf, workforceOffices } from '../../testing/workforce.mjs';

const { h, defineComponent, ref } = await import('vue');
const { useWorkforceApi, useWorkforceResource, useWorkforceView } = await import('../../composables/useWorkforceView.js');
const { useWorkforceList } = await import('../../composables/useWorkforceList.js');
const { default: SinceWhen } = await import('../../components/workforce/shared/SinceWhen.vue');
const { formatDateTime } = await import('../../lib/format.js');
const { default: ResourceState } = await import('../../components/ResourceState.vue');

/* Pages of no piece, so that the frame is held to its contract whichever pages are built. */
let finish = null;
const probe = (title) => defineComponent({
    setup() {
        const rows = useWorkforceResource((ask) => ask('/probe'));
        const list = useWorkforceList((ask, params) => ask('/probe-list', params), ['state']);
        const office = useWorkforceApi();
        const { view, picked, pick } = useWorkforceView();
        const typed = ref('nothing typed');

        return () => h('div', [
            title, h(ResourceState, { resource: rows }, () => h('p', rows.data.value.data.said)), h('p', `Read as ${view.value}, picked ${picked.value}, ${typed.value}, state ${list.filters.value.state || 'any'}`), h(SinceWhen, { on: '2027-01-05T20:30:00+00:00' }),
            h('button', { onClick: () => { typed.value = 'a half filled form'; } }, 'Type'),
            h('button', { onClick: () => pick('d12') }, 'Pick'),
            h('button', { onClick: () => { finish = () => office.post('/probe-act', { done: true }); } }, 'Begin'),
        ]);
    },
});
const list = routes.find(({ path }) => path === '/workforce').children;
const page = (name, about, at = '') => list.push({ path: `/workforce/probe-${name}${at}`, name: `probe.${name}`, component: probe(`Probe ${name}`), meta: { page: { of: 'office', takes: [], drawn: false, ...about } } });
page('one', { takes: ['entity', 'department', 'role', 'days'], drawn: true });
page('plain', {});
page('record', { within: 'probe.one' }, '/:record(\\d+)');
page('mine', { of: 'mine', takes: ['days'] });

const PROBES = ['probe.one', 'probe.plain', 'probe.record', 'probe.mine', 'workforce.settings'];
const said = (asked) => ({ data: { said: `Answer for ${asked.path} ${asked.query.get('department') ?? 'every department'}` } });
const world = (over = {}) => ({
    '/auth/me': holderOf(PROBES),
    '/workforce/center/offices': workforceOffices(over),
    ...Object.fromEntries([21, 22, GROUP].flatMap((id) => [
        [`/workforce/offices/${id}/probe`, said],
        [`/workforce/offices/${id}/probe-list`, { data: [], meta: {} }],
        [`/workforce/offices/${id}/choices`, { data: { department: [{ value: 'finance', name: 'Finance', name_ar: 'المالية' }], role: [{ value: 'analyst', name: 'Analyst', name_ar: 'محلل' }] } }],
    ])),
    '/workforce/mine/probe': said,
    '/workforce/mine/probe-list': { data: [], meta: {} },
});
const open = (path, answers = {}, over = {}) => openPage(path, { answers: { ...world(), ...answers }, invented: /^\/workforce\/(mine\/|.*probe)/.test(path) ? /^\/workforce\// : NOT_THERE_YET, ...over });
const probes = (page) => page.asked.filter(({ path }) => path.endsWith('/probe'));
const query = (page) => ({ ...page.where().query });

test('a page asks behind the door of the office in view, with the filters it takes and no other', async () => {
    const page = await open('/workforce/probe-one?office=21&department=finance&range=this_year&country=OM');
    const [asked] = probes(page);

    assert.equal(asked.path, '/workforce/offices/21/probe');
    assert.deepEqual(['department', 'range', 'role', 'entity', 'country', 'view'].map((name) => asked.query.get(name)), ['finance', 'this_year', null, null, null, null]);
    assert.equal(probes(page).length, 1, 'asked once');
    assert.match(page.text(), /Finance, This year/, 'by its name, and not by its key');
    page.close();
});

test('the main menu has one entry for the center, and five groups stand behind it', () => {
    const entries = [...readFileSync(new URL('../../components/SideNav.vue', import.meta.url), 'utf8').matchAll(/\bto: '([^']+)'/g)].map(([, to]) => to);

    assert.deepEqual(entries.filter((to) => to.startsWith('/workforce')), ['/workforce']);
    assert.ok(['/legal', '/strategy', '/sales', '/finance'].every((to) => entries.includes(to)), 'and those that were there stay');
    assert.deepEqual(WORKFORCE_GROUPS, ['headquarters', 'workforce', 'operations', 'learning', 'governance']);
    assert.ok(EVERY_PAGE.every(({ to, group, within }) => to.startsWith('/workforce') && (group ? WORKFORCE_GROUPS.includes(group) : EVERY_PAGE.some(({ id }) => id === within))));
});

test('an address that names nobody is written out, so that it can be handed on', async () => {
    const page = await open('/workforce/probe-one');

    assert.deepEqual(query(page), { office: '21', range: 'last_30_days', view: 'office' });
    page.close();
});

test('a link that names a company leads to the office of that company', async () => {
    const page = await open('/workforce/probe-plain?entity=8');

    assert.deepEqual(probes(page).map(({ path }) => path), ['/workforce/offices/22/probe']);
    assert.deepEqual(query(page), { office: '22' });
    page.close();
});

test('another office is another page: nothing typed, picked or narrowed comes along, and what the page is read as does', async () => {
    const page = await open('/workforce/probe-one?office=21&department=finance&state=late&page=4');
    await page.click('Management view');
    await page.click('Pick');
    await page.click('Type');
    assert.match(page.text(), /Read as management, picked d12, a half filled form, state late/);
    assert.equal(probes(page).length, 1, 'reading it the other way asks nothing anew');

    await page.fill('Office', '22');

    assert.match(page.text(), /Read as management, picked null, nothing typed/);
    assert.deepEqual(query(page), { office: '22', range: 'last_30_days', view: 'management', state: 'late' }, 'the list begins again at its first page');
    assert.deepEqual([probes(page).length, probes(page)[1].path, probes(page)[1].query.get('department')], [2, '/workforce/offices/22/probe', null]);
    page.close();
});

test('an act that was begun in one office goes to that office and to no other', async () => {
    const page = await open('/workforce/probe-plain?office=21', { 'POST /workforce/offices/21/probe-act': { data: {} } });
    await page.click('Begin');
    await page.fill('Office', '22');
    await finish();

    assert.equal(page.asked.at(-1).path, '/workforce/offices/21/probe-act');
    page.close();
});

test('an answer about the office that was left is dropped when it comes late', async () => {
    let late;
    const page = await open('/workforce/probe-plain?office=21', { '/workforce/offices/22/probe': () => new Promise((resolve) => { late = () => resolve({ data: { said: 'LATE' } }); }) });
    const leaving = page.fill('Office', '22');
    // Until it has been asked for, however busy the machine is.
    while (late === undefined) await new Promise((resolve) => { setTimeout(resolve, 2); });
    assert.doesNotMatch(page.text(), /offices\/21/, 'nothing of the first office stays while the second is thinking');
    const back = page.fill('Office', '21');
    await new Promise((resolve) => { setTimeout(resolve, 30); });
    late();
    await Promise.all([leaving, back]);

    assert.match(page.text(), /offices\/21/);
    assert.doesNotMatch(page.text(), /LATE/);
    page.close();
});

test('from a record of one office the other opens at its list, and not at a record of the same number', async () => {
    const page = await open('/workforce/probe-record/12?office=21');
    await page.fill('Office', '22');

    assert.equal(page.where().path, '/workforce/probe-one');
    assert.equal(query(page).office, '22');
    assert.deepEqual(probes(page).map(({ path }) => path), ['/workforce/offices/21/probe', '/workforce/offices/22/probe']);
    page.close();
});

test('the office and its filters are kept from page to page, and a company of a group is offered in a group alone', async () => {
    const page = await open(`/workforce/probe-one?office=${GROUP}&entity=8&department=finance`);
    assert.equal(probes(page)[0].query.get('entity'), '8');
    assert.match(page.text(), /One office for Rosalie Trading, Gulf Harbour/);
    await page.go('/workforce/probe-plain');
    assert.deepEqual(query(page), { office: String(GROUP) });
    await page.go('/workforce/probe-one');
    assert.deepEqual([query(page).office, query(page).entity, query(page).department], [String(GROUP), '8', 'finance']);

    await page.fill('Office', '21');
    await page.click('Last 30 days');
    assert.match(page.text(), /Every department/);
    assert.doesNotMatch(page.text(), /Every company of the group/);
    page.close();
});

test('an office that is not in the list is not opened, whatever the address says, and the way back is offered', async () => {
    const page = await open('/workforce/probe-one?office=99');
    assert.deepEqual(probes(page), []);
    assert.match(page.text(), /A link never gives access by itself/);

    await page.click('Go to your own offices');
    assert.equal(query(page).office, '21');
    assert.equal(probes(page).length, 1);
    page.close();
});

test('off, off here, no office yet, held in part, not permitted and nobody’s are told apart, and nothing is asked for', async () => {
    for (const [over, words] of [
        [{ on: false }, /The center is off/],
        [{ off: [21] }, /Rosalie Trading is turned off/],
        [{ part: [21] }, /you hold only some of them/],
        [{ refused: [21] }, /asks for a permission of its own/],
        [{ none: true }, /No office is open to you/],
    ]) {
        const page = await open('/workforce/probe-one?office=21', { '/workforce/center/offices': workforceOffices(over) });
        assert.match(page.text(), words);
        assert.deepEqual(probes(page), []);
        page.close();
    }
    const page = await open('/workforce/probe-one');
    await page.fill('Office', 'company-9');
    assert.match(page.text(), /Dune Studio has no office yet/);
    assert.equal(query(page).office, undefined);
    page.close();
});

test('an office that is paused or stopped is read, and says so above the page', async () => {
    for (const [over, words] of [[{ paused: [21] }, /This office is paused/], [{ stopped: [21] }, /This office was stopped/]]) {
        const page = await open('/workforce/probe-plain?office=21', { '/workforce/center/offices': workforceOffices(over) });
        assert.match(page.text(), words);
        assert.equal(probes(page).length, 1);
        page.close();
    }
});

test('a page of one’s own asks over all offices and names none', async () => {
    const page = await open('/workforce/probe-mine?office=22');
    assert.deepEqual(probes(page).map(({ path }) => path), ['/workforce/mine/probe']);
    assert.equal(query(page).office, undefined);
    page.close();
});

test('a list of offices that could not be read is said, and asked for again', async () => {
    let isDown = true;
    const page = await open('/workforce/probe-plain', { '/workforce/center/offices': () => (isDown ? new Response('{}', { status: 503 }) : workforceOffices()) });
    assert.deepEqual(probes(page), []);
    isDown = false;
    await page.click('Try again');
    assert.equal(probes(page).length, 1);
    page.close();
});

test('while the second office is still thinking its page is waiting, under its own name', async () => {
    const page = await open('/workforce/probe-plain?office=21', { '/workforce/offices/22/probe': NOT_YET });
    await page.fill('Office', '22');
    assert.doesNotMatch(page.text(), /Answer for/);
    page.close();
});

test('a view is saved with its page, the way it is read and what it is narrowed to', async () => {
    const kept = [{ id: 4, name: 'Finance', page: 'workforce.settings', view: {} }, { id: 5, name: 'Old', page: 'workforce.gone', view: {} }];
    const page = await open('/workforce/probe-one?office=21&department=finance&view=management', {
        '/workforce/offices/21/views': { data: kept }, 'POST /workforce/offices/21/views': { data: kept[0] },
    });
    await page.click('Saved views');
    assert.match(page.text(), /Old\s*Its page is not open to you now/);
    await page.fill('Name', 'Ours');
    await page.click('Save this view');
    assert.deepEqual(page.asked.find(({ method }) => method === 'POST').body.view, { department: 'finance', range: 'last_30_days', view: 'management' });
    page.close();
});

test('a moment is told by the clock of the office in view, without a page handing it over, and by that of the business once the center is left', async () => {
    const page = await open('/workforce/probe-plain?office=21');
    const told = () => page.text().replace(/[\u2066-\u2069]/g, '');
    assert.match(told(), /5 Jan 2027, 23:30|Jan 5, 2027, 23:30/);
    await page.fill('Office', '22');
    assert.match(told(), /6 Jan 2027, 00:30|Jan 6, 2027, 00:30/);
    assert.match(formatDateTime('2027-01-05T20:30:00+00:00', 'en'), /00:30/);
    page.close();
    assert.match(formatDateTime('2027-01-05T20:30:00+00:00', 'en'), /23:30/);
});
