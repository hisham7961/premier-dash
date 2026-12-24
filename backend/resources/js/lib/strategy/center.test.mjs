/*
 * The pages of the strategic center as every piece lists them: all of them joined, each with a name in
 * both languages, in the order of the map, and known to the server.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import en from '../../i18n/en.js';
import ar from '../../i18n/ar.js';
import { EVERY_PAGE, strategyNavigation, strategyPageAt, strategyRoutes, wayIntoStrategy } from './center.js';
import { SITEMAP, STRATEGY_GROUPS } from './sitemap.js';
import { FILTERS } from './filters.js';

const at = (words, path) => path.split('.').reduce((group, key) => group?.[key], words);
const PAGES = new Map(JSON.parse(readFileSync(new URL('../../testing/pages.json', import.meta.url), 'utf8')).map((page) => [page.id, page]));
const all = () => true;

test('every list of pages and every file of texts in the folders is joined', async () => {
    const lists = await Promise.all(readdirSync(new URL('./pages/', import.meta.url)).filter((name) => name !== 'index.js' && name.endsWith('.js')).map((name) => import(`./pages/${name}`)));
    assert.deepEqual(EVERY_PAGE.map(({ id }) => id).sort(), lists.flatMap(({ default: pages }) => pages.map(({ id }) => id)).sort());

    const files = readdirSync(new URL('../../i18n/strategy/', import.meta.url));
    for (const [language, words] of [['en', en], ['ar', ar]]) {
        const pieces = files.filter((name) => name.endsWith(`.${language}.js`)).map((name) => name.split('.')[0]);
        assert.deepEqual(Object.keys(words.strategy).sort(), pieces.sort(), language);
    }
});

test('every page has its name in both languages, and the server knows it at the same address', () => {
    const routes = strategyRoutes();
    assert.ok(EVERY_PAGE.length > 0);
    assert.equal(new Set(EVERY_PAGE.map(({ id }) => id)).size, EVERY_PAGE.length, 'no page twice');

    for (const { id, to } of EVERY_PAGE) {
        const label = routes.find(({ meta }) => meta?.page?.id === id)?.meta.label;
        assert.ok(at(en, label), `${id} in English`);
        assert.ok(at(ar, label), `${id} in Arabic`);
        assert.equal(PAGES.get(id)?.address, to.replaceAll(/\([^)]*\)/g, ''), id);
    }
});

test('every group has its name in both languages, and a page stands in the group and place the map gives it', () => {
    for (const group of STRATEGY_GROUPS) {
        assert.ok(at(en, `strategy.web.groups.${group}`), `${group} in English`);
        assert.ok(at(ar, `strategy.web.groups.${group}`), `${group} in Arabic`);
    }
    for (const page of EVERY_PAGE.filter(({ group }) => group !== undefined)) {
        assert.ok(SITEMAP[page.group]?.includes(page.key), `${page.id} is not on the map under ${page.group}`);
    }
});

test('a page takes only filters there are, and one of the whole center takes none', () => {
    for (const { id, of, takes = [] } of EVERY_PAGE) {
        assert.ok(['company', 'either', 'group', 'center'].includes(of), id);
        assert.deepEqual(takes.filter((name) => !FILTERS.includes(name)), [], id);
        if (of === 'center') assert.deepEqual(takes, [], id);
    }
});

test('what somebody may not open is not in their navigation, and without a page there is no way in', () => {
    const [page] = EVERY_PAGE.filter(({ group }) => group !== undefined);
    assert.ok(strategyNavigation(all, page.to).length > 0);
    assert.deepEqual(strategyNavigation(() => false, page.to), []);
    assert.equal(wayIntoStrategy(() => false), null);
    assert.equal(strategyPageAt(page.to)?.id, page.id);
    assert.equal(strategyPageAt('/sales') ?? null, null);
});

test('the main menu has one entry for the law and one for strategy, and every page of either stands behind it', () => {
    const entries = [...readFileSync(new URL('../../components/SideNav.vue', import.meta.url), 'utf8').matchAll(/\bto: '([^']+)'/g)].map(([, to]) => to);
    assert.ok(entries.length > 40);

    for (const center of ['/legal', '/strategy']) {
        assert.deepEqual(entries.filter((to) => to === center || to.startsWith(`${center}/`)), [center]);
    }

    const elsewhere = [...PAGES.values()].filter(({ id, address }) => id.startsWith('strategy.') && !address.startsWith('/strategy'));
    assert.deepEqual(elsewhere, []);
});

test('a page within another is marked in the navigation at the entry it stands behind, whatever its address', () => {
    for (const [path, id] of [['/strategy/watched/4', 'strategy.watchlists'], ['/strategy/exclusions', 'strategy.finds'], ['/strategy/research/runs/1', 'strategy.research']]) {
        assert.equal(strategyPageAt(path)?.id, id, path);
    }
});

test('the document of the navigation names every page of the map at the address it has', () => {
    const document = readFileSync(new URL('../../../../../docs/v5/NAVIGATION_AND_PARITY.md', import.meta.url), 'utf8');
    const written = [...document.matchAll(/^\|[^|]*\|[^|]+\| `(\/strategy[^`]*)` \|/gm)].map(([, to]) => to);
    const addressOf = (key) => (key === 'tower' ? '/strategy' : `/strategy/${key.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)}`);

    assert.deepEqual(written, Object.values(SITEMAP).flat().map(addressOf));
    for (const { key, to, group } of EVERY_PAGE.filter(({ group: named }) => named !== undefined)) {
        if (SITEMAP[group].includes(key)) assert.equal(to, addressOf(key));
    }
});
