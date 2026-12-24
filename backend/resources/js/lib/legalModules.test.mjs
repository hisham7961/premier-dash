/*
 * The center's navigation: every page reachable, none that refuses, and the right one marked.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { PAGES } from '../testing/pages.mjs';
import { LEGAL_GROUPS, LEGAL_MODULES, PAGES_WITHIN, legalModuleAt, legalNavigation, wayIntoTheCenter } from './legalModules.js';
import en from '../i18n/en.js';
import ar from '../i18n/ar.js';

const router = readFileSync(new URL('../router.js', import.meta.url), 'utf8');
const tabsIn = new URL('../components/legal/', import.meta.url);
const everything = () => true;
/** Which addresses of the center are open to somebody who holds this, by the server's own table. */
const holding = (...held) => (address) => [...PAGES.values()].some((page) => page.address === address && page.all.every((key) => held.includes(key)));

test('every page is in a group the center draws, and nothing is listed twice', () => {
    for (const { to, group } of LEGAL_MODULES) assert.ok(LEGAL_GROUPS.includes(group), `${to} is in '${group}'`);

    assert.equal(new Set(LEGAL_MODULES.map((m) => m.to)).size, LEGAL_MODULES.length);
    assert.equal(new Set(LEGAL_MODULES.map((m) => m.key)).size, LEGAL_MODULES.length);
});

test('every page and every group has a name in both languages', () => {
    for (const words of [en, ar]) {
        for (const { key } of LEGAL_MODULES) assert.ok(words.legal.modules[key], `legal.modules.${key}`);
        for (const key of LEGAL_GROUPS) assert.ok(words.legal.groups[key], `legal.groups.${key}`);
    }
});

test('every page the center lists is a route of the center, and every route of it is listed', () => {
    // A detail address (`/legal/risks/:risk`) belongs to its list and is not an entry of its own.
    const routed = [...router.matchAll(/path: '(\/legal[^']*)'/g)].map((m) => m[1]).filter((path) => !path.includes(':'));
    // A module of several pages is one entry, and its own tabs lead to the rest of them.
    const tabbed = readdirSync(tabsIn, { recursive: true }).filter((file) => file.endsWith('Tabs.vue'))
        .flatMap((file) => [...readFileSync(new URL(file, tabsIn), 'utf8').matchAll(/to: '(\/legal[^']*)'/g)].map((m) => m[1]))
        .filter((path) => legalModuleAt(path) !== null);

    assert.deepEqual(LEGAL_MODULES.map((m) => m.to).filter((to) => !routed.includes(to)), []);
    assert.deepEqual(tabbed.filter((to) => !routed.includes(to)), []);
    // What stands behind one line of a page is reached from that page. Its route says which one, and something leads there.
    const root = new URL('../', import.meta.url);
    const sources = readdirSync(root, { recursive: true }).filter((file) => /\.(vue|js)$/.test(file) && file !== 'router.js').map((file) => readFileSync(new URL(file, root), 'utf8'));
    const behindALine = (path) => new RegExp(`path: '${path}'[^\\n]*\\bwithin: '`).test(router) && sources.some((source) => source.includes(`'${path}'`));

    assert.deepEqual([...new Set(routed)].filter((path) => !tabbed.includes(path) && !LEGAL_MODULES.some((m) => m.to === path) && !behindALine(path)), []);
});

test('an address belongs to its own page, and a record to the list it came from', () => {
    assert.equal(legalModuleAt('/legal')?.key, 'overview');
    assert.equal(legalModuleAt('/legal/')?.key, 'overview');
    assert.equal(legalModuleAt('/legal/tax')?.key, 'tax');
    assert.equal(legalModuleAt('/legal/tax-position')?.key, 'taxPosition');
    assert.equal(legalModuleAt('/legal/entities/7')?.key, 'entities');
    assert.equal(legalModuleAt('/legal/nowhere'), null, 'the overview does not claim every address under it');
});

test('the center has one inbox, and the notifications page is still its own', () => {
    const inboxes = LEGAL_MODULES.filter(({ key, to }) => /inbox|work$|tasks/.test(`${key} ${to}`));
    assert.deepEqual(inboxes.map(({ to }) => to), ['/legal/inbox']);
    assert.equal(router.match(/InboxPage\.vue/g).length, 1);

    // Being told of something and having to do it are two lists, each at its own address.
    assert.match(router, /path: '\/notifications',[^}]*NotificationsPage\.vue/);
    assert.doesNotMatch(router, /path: '\/notifications',\s*redirect/);
});

test('one page and one group are marked, and they are the ones being read', () => {
    const groups = legalNavigation(everything, '/legal/thresholds');

    assert.deepEqual(groups.filter((g) => g.current).map((g) => g.key), ['tax']);
    assert.deepEqual(groups.flatMap((g) => g.pages).filter((p) => p.current).map((p) => p.key), ['thresholds']);
});

test('a reader is offered what they may open and nothing else', () => {
    const reader = legalNavigation(holding('legal.view'), '/legal');
    const offered = reader.flatMap((g) => g.pages).map((p) => p.key);

    assert.ok(offered.includes('entities'));
    for (const page of ['tax', 'taxPosition', 'otherTaxes', 'taxLedger', 'taxRegistrations']) assert.ok(!offered.includes(page), `${page} asks for a permission on tax`);

    // One of the three it asks for is not the three, and neither are two.
    const settings = ['finance.view', 'finance.view_tax', 'tax.view_registrations'];
    for (const one of settings) {
        assert.deepEqual(legalNavigation(holding(one), '/legal/tax'), []);
        assert.deepEqual(legalNavigation(holding(...settings.filter((key) => key !== one)), '/legal/tax'), []);
    }

    // A group is entered by the first page inside it that opens.
    const finance = legalNavigation(holding(...settings), '/legal/tax');
    assert.deepEqual(finance.map((g) => [g.key, g.to]), [['tax', '/legal/tax']]);
});

test('the one entry of the main menu is there for whoever may open any page of the center, and leads to one of theirs', () => {
    const settings = ['finance.view', 'finance.view_tax', 'tax.view_registrations'];

    assert.equal(wayIntoTheCenter(everything), '/legal');
    assert.equal(wayIntoTheCenter(holding('legal.view')), '/legal');
    // The tax settings were a page of the administration before the center, and are read without the rest of it.
    assert.equal(wayIntoTheCenter(holding(...settings)), '/legal/tax');
    assert.equal(wayIntoTheCenter(holding('admin.view', 'admin.manage_settings', ...settings)), '/legal/tax');
    assert.equal(wayIntoTheCenter(holding('admin.view', 'admin.manage_settings', 'finance.view')), null, 'it would lead to a page that refuses');
    assert.equal(wayIntoTheCenter(holding()), null);
});

test('a page behind another that is found by its name has a route, and that name in both languages', () => {
    const said = (words, key) => key.split('.').reduce((at, part) => at?.[part], words);

    for (const [address, names] of Object.entries(PAGES_WITHIN)) {
        const own = legalModuleAt(address);
        assert.ok(own && own.to !== address, `${address} stands behind the page of a module`);
        assert.ok(router.includes(`path: '${address}'`) || new RegExp(`path: '${own.to}/:\\w+\\([^']*\\b${address.slice(own.to.length + 1)}\\b`).test(router), `${address} is a route`);
        for (const words of [en, ar]) for (const key of names) assert.equal(typeof said(words, key), 'string', key);
    }
});

test('a part that is turned off is not offered, and neither is a group with nothing left in it', () => {
    const offered = (off) => legalNavigation((address) => !off.includes(legalModuleAt(address).key), '/legal');

    assert.ok(!offered(['risks']).flatMap((g) => g.pages).some((p) => p.key === 'risks'));
    assert.deepEqual(offered(['industries', 'products', 'technology']).filter((g) => g.key === 'industry'), []);
    assert.equal(offered([]).flatMap((g) => g.pages).length, LEGAL_MODULES.length);
});

test('the server calls every part what the menu calls it', () => {
    for (const [language, words] of [['en', en], ['ar', ar]]) {
        const file = readFileSync(new URL(`../../../lang/${language}/legal_modules.php`, import.meta.url), 'utf8');
        const names = Object.fromEntries([...file.split("'name' => [")[1].split('],')[0].matchAll(/'(\w+)' => '([^']+)'/g)].map((m) => [m[1], m[2]]));

        for (const { key } of LEGAL_MODULES) assert.equal(names[key], words.legal.modules[key], `${language}: ${key}`);
    }
});

test('the main navigation has one way in, and no second place for tax or audit work', () => {
    // The administrator's audit log is who did what in this application, not an audit of the books.
    const sideNav = readFileSync(new URL('../components/SideNav.vue', import.meta.url), 'utf8');
    const entries = [...sideNav.matchAll(/\{ to: '([^']+)'/g)].map((m) => m[1]);

    assert.ok(entries.length > 20, 'the list was found');
    assert.deepEqual(entries.filter((to) => to.startsWith('/legal')), ['/legal']);
    assert.deepEqual(entries.filter((to) => /tax|audit|filing|complian|closing/.test(to)), ['/admin/audit']);

    // Inside the center there is one page for the books and one for each tax question.
    assert.deepEqual(LEGAL_MODULES.filter((m) => m.group === 'audit' && m.key === 'audit').map((m) => m.to), ['/legal/audit']);
});

test('the main navigation has one assistant, and the legal one is a page inside the center', () => {
    const sideNav = readFileSync(new URL('../components/SideNav.vue', import.meta.url), 'utf8');
    const entries = [...sideNav.matchAll(/\{ to: '([^']+)'/g)].map((m) => m[1]);

    assert.deepEqual(entries.filter((to) => /assist|workspace|\/ask|\/ai$|chat|review/.test(to)), ['/assistant', '/admin/ai']);
    assert.match(router, /path: '\/assistant',\s*name: 'assistant',[^}]*AssistantPage\.vue/);

    // Its reviews and its history are tabs of the one page, which the test above holds to the routes.
    assert.deepEqual(LEGAL_MODULES.filter(({ to }) => /assist|workspace|ask|chat/.test(to)).map(({ to }) => to), ['/legal/workspace']);
});
