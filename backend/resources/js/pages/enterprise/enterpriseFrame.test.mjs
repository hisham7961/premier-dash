/*
 * The frame of the connectivity center: one entry in the main menu, nine areas inside, which companies are in view,
 * and what stands there while no page can.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { openPage } from '../../testing/openPage.mjs';
import { enterpriseCenter } from '../../testing/enterprise.mjs';
import { routes } from '../../router.js';
import { addressIn, namedIn } from '../../api/enterprise.js';
import { EVERY_PAGE } from '../../lib/enterprise/center.js';
import { LISTS } from '../../lib/enterprise/pages/index.js';
import { AREAS, LEADS_TO } from '../../lib/enterprise/sitemap.js';
import en from '../../i18n/en.js';
import ar from '../../i18n/ar.js';

const { h, defineComponent } = await import('vue');
const { useEnterpriseApi, useEnterpriseResource } = await import('../../composables/useEnterpriseView.js');
const { default: ResourceState } = await import('../../components/ResourceState.vue');

/* A page of no piece, so that the frame is held to its contract whichever pages are built. */
const probe = defineComponent({
    setup() {
        const rows = useEnterpriseResource((ask) => ask('/views/probe', { page: 1 }));
        const center = useEnterpriseApi();

        return () => h('div', [h(ResourceState, { resource: rows }, () => h('p', rows.data.value.data.said)), h('button', { onClick: () => center.post('/sources/3/pause', { done: true }) }, 'Act')]);
    },
});
routes.find(({ path }) => path === '/enterprise').children.push({ path: '/enterprise/probe', component: probe, meta: { page: { id: undefined, of: 'either', takes: ['days', 'country'] } } });

const companies = [{ id: 1, name: 'First Trading' }, { id: 2, name: 'Second Trading' }];
const open = (path, told = {}, over = {}) => openPage(path, {
    companies, selected: [1], invented: /probe|pause/, ...over,
    answers: { '/enterprise/center': enterpriseCenter(told), '/enterprise/views/probe': (asked) => ({ data: { said: `Shown for ${asked.query.get('companies')}` } }), ...over.answers },
});
const probes = (page) => page.asked.filter(({ path }) => path.endsWith('/probe'));

test('the main menu has one line of it, with its name, and the nine areas stand inside with the tower first', async () => {
    const menu = readFileSync(new URL('../../components/SideNav.vue', import.meta.url), 'utf8');
    assert.deepEqual([...menu.matchAll(/to: '(\/enterprise[^']*)'/g)].map(([, to]) => to), ['/enterprise']);
    assert.equal(en.nav.enterprise, 'Enterprise Connectivity & Operational Intelligence');
    assert.equal(ar.nav.enterprise, 'التكاملات والذكاء التشغيلي المؤسسي');

    assert.deepEqual(EVERY_PAGE.filter(({ group }) => group === 'areas').map(({ key }) => key), AREAS);
    const page = await open('/enterprise');
    AREAS.forEach((key) => assert.ok(page.text().includes(en.enterprise.base.pages[key]), key));
    page.close();
});

test('what the areas are called is what the server calls them, and what is led to is what the server leads to', () => {
    for (const [locale, words] of [['en', en], ['ar', ar]]) {
        const said = readFileSync(new URL(`../../../../lang/${locale}/enterprise_base.php`, import.meta.url), 'utf8');
        AREAS.forEach((key) => assert.ok(said.includes(`'${key}' => ['title' => '${words.enterprise.base.pages[key]}'`), `${locale} ${key}`));
    }
    const php = readFileSync(new URL('../../../../app/Domain/Enterprise/Center/Areas.php', import.meta.url), 'utf8');
    const ids = [...php.match(/LEADS_TO = \[([^\]]+)\]/)[1].matchAll(/'([^']+)'/g)].map(([, id]) => id);
    const table = JSON.parse(readFileSync(new URL('../../testing/pages.json', import.meta.url), 'utf8'));
    assert.deepEqual(ids.map((id) => table.find((one) => one.id === id).address).sort(), ['/enterprise/settings', ...LEADS_TO.map(({ to }) => to)].sort());
});

test('a piece adds a file of pages and two of words, and stands in no list', () => {
    const files = readdirSync(new URL('../../lib/enterprise/pages/', import.meta.url)).filter((file) => file !== 'index.js').map((file) => file.slice(0, -3)).sort();
    assert.deepEqual(Object.keys(LISTS).sort(), files);

    const words = readdirSync(new URL('../../i18n/enterprise/', import.meta.url)).filter((file) => /\.(en|ar)\.js$/.test(file));
    for (const [locale, dictionary] of [['en', en], ['ar', ar]]) {
        assert.deepEqual(Object.keys(dictionary.enterprise).sort(), words.filter((file) => file.endsWith(`.${locale}.js`)).map((file) => file.split('.')[0]).sort());
    }
    EVERY_PAGE.forEach(({ name }) => assert.equal(typeof name.split('.').reduce((at, key) => at?.[key], en), 'string', name));
});

test('what the center does on the trail is called the same on the phone', () => {
    const phone = readFileSync(new URL('../../../../../mobile/lib/l10n/enterprise/acts.dart', import.meta.url), 'utf8');
    const flat = (words, under) => Object.entries(words).flatMap(([name, said]) => (typeof said === 'string' ? [[`${under}.${name}`, said]] : flat(said, `${under}.${name}`)));

    // Written by `node tools/v6/phone_words.mjs enterprise/acts`.
    for (const words of [en, ar]) {
        for (const [key, said] of flat(words.admin.audit.actions.enterprise, 'admin.audit.actions.enterprise')) {
            assert.ok(phone.includes(`'${key}'`) && phone.includes(said.replaceAll("'", "\\'")), key);
        }
    }
});

test('a question names its companies, one or several, with the filters the page takes and no other', async () => {
    const page = await open('/enterprise/probe?entity=8&country=OM&brand=brand:1&basis=including_tax&range=this_year');
    const [asked] = probes(page);

    assert.equal(probes(page).length, 1, 'asked once');
    assert.deepEqual(['companies', 'country', 'range', 'brand', 'tax_basis'].map((name) => asked.query.get(name)), ['8', 'OM', 'this_year', null, null]);
    assert.match(page.text(), /Shown for 8/);
    page.close();

    const several = await open('/enterprise/probe?entities=7,8');
    assert.equal(probes(several)[0].query.get('companies'), '7,8');
    several.close();
});

test('nothing of one company is asked while several are in view', () => {
    assert.deepEqual([addressIn({ kind: 'company', id: 7 }, '/sources'), addressIn({ kind: 'center' }, '/switch')], ['/enterprise/companies/7/sources', '/enterprise/center/switch']);
    assert.deepEqual(namedIn({ kind: 'company', id: 7 }, '/sources'), {});
    assert.throws(() => addressIn({ kind: 'group', ids: [7, 8] }, '/sources'), /several are in view/);
});

test('a company that is not the reader’s is never asked about', async () => {
    const page = await open('/enterprise/probe?entity=99');

    assert.deepEqual(probes(page), []);
    page.close();
});

test('while it is off nothing of it is asked, and whoever may turns it on from there', async () => {
    const page = await open('/enterprise/probe', { on: false });

    assert.deepEqual(probes(page), []);
    assert.match(page.text(), /The connectivity center is off/);
    page.close();
});

test('each company says for itself that it is off, held in part, or not to be viewed', async () => {
    for (const [state, said] of [['off', /The center is off for .?Rosalie Trading/], ['part_of_the_books', /Rosalie Trading.? is not open to you here/], ['not_permitted', /You may not view the center for .?Rosalie Trading/]]) {
        const page = await open('/enterprise/probe?entity=7', { states: { 7: state } });
        assert.deepEqual(probes(page), []);
        assert.match(page.text(), said);
        page.close();
    }
});

test('an area with nothing in it says which first step is missing, a closed one which right, and a stop is said and hides nothing', async () => {
    const empty = await open('/enterprise/marketing?entity=7');
    assert.match(empty.text(), /No system has been connected for .?Rosalie Trading/);
    empty.close();

    const connected = await open('/enterprise/marketing?entity=7', { sources: { 7: 2 }, states: { 7: 'stopped' } });
    assert.match(connected.text(), /nothing in this area is worked out from them yet/);
    assert.match(connected.text(), /Work for this company is stopped: .?Rosalie Trading/);
    connected.close();

    const closed = await open('/enterprise/treasury?entity=7', { areas: { treasury: { state: 'closed', needs: { en: 'You need to view the treasury.', ar: 'تحتاج إلى عرض الخزينة.' } } } });
    assert.match(closed.text(), /This area is not open to you.*You need to view the treasury/s);
    closed.close();
});

test('the tower says how many systems each company was given, and nothing of one that is closed', async () => {
    const page = await open('/enterprise?entity=7', { sources: { 7: 3 }, states: { 8: 'part_of_the_books' } });

    assert.match(page.text(), /Rosalie Trading.?\s+On\s+3 systems connected/);
    assert.doesNotMatch(page.text(), /Gulf Harbour[^]{0,40}No system connected/);
    page.close();
});

test('the center and a company are turned with a reason, by whoever may, and by nobody else', async () => {
    const turned = enterpriseCenter({ may: ['turn'], states: { 8: 'on' } });
    const page = await open('/enterprise/settings', { may: ['turn'], states: { 8: 'off' } }, { answers: { 'PUT /enterprise/companies/8/switch': turned } });
    await page.click('Turn on');
    await page.fill('Reason', 'We begin here');
    await page.click('Turn on');
    const [put] = page.asked.filter(({ method }) => method === 'PUT');
    assert.deepEqual([put.path, put.body], ['/enterprise/companies/8/switch', { on: true, reason: 'We begin here' }]);
    page.close();

    const reader = await open('/enterprise/settings', { states: { 8: 'off' } });
    assert.doesNotMatch(reader.text(), /Turn on|Turn off/);
    reader.close();
});

test('in Arabic it is Arabic', async () => {
    const page = await open('/enterprise?entity=7', {}, { locale: 'ar' });

    assert.match(page.text(), /برج المراقبة المؤسسي/);
    assert.match(page.text(), /لم يُربط أي نظام بعد/);
    page.close();
});
