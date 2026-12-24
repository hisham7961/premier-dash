/*
 * The Strategic Intelligence Center as `lib/center.js` reads one, out of the lists of its pieces.
 *
 * A piece lists its pages in `lib/strategy/pages/<piece>.js`, and nowhere else on the web:
 *
 *     export default [
 *         { id: 'strategy.brands', to: '/strategy/brands', key: 'brands', group: 'business', takes: ['country'],
 *           component: () => import('../../../pages/strategy/know/BrandsPage.vue') },
 *         { id: 'strategy.brand', to: '/strategy/brands/:brand(\\d+)', key: 'brand', within: 'strategy.brands',
 *           component: () => import('../../../pages/strategy/know/BrandPage.vue') },
 *     ];
 *
 *   id         the name of its row in the server's `StrategyPages`, which says who may open it
 *   key        its name is `strategy.<piece>.pages.<key>` in the dictionary of the piece
 *   group      one of the seven of `sitemap.js`: it is an entry of the navigation
 *   within     or the `id` of the page it stands behind: a record has its way back to it, and a page
 *              without a number in its address is found by its name
 *   of         whom it is about: `company` (as good as always), `either` a company or several beside one
 *              another, `group` for several and nothing else, `center` for the installation
 *   takes      which filters its answers follow, out of `FILTERS`. No other is offered on it or sent by it
 */
import { navigationOf, pageAt, wayInto } from '../center.js';
import { LISTS } from './pages/index.js';
import { STRATEGY_GROUPS, inOrder } from './sitemap.js';

export const STRATEGY_HOME = '/strategy';

/** Every page of the center, each with the key of its name. */
export const EVERY_PAGE = Object.entries(LISTS).flatMap(([piece, pages]) => pages.map((page) => ({
    of: 'company', takes: [], ...page, name: `strategy.${piece}.pages.${page.key}`,
})));

/** The entries of the navigation. */
export const STRATEGY_PAGES = inOrder(EVERY_PAGE.filter(({ group }) => group !== undefined));

const isRecord = ({ to }) => to.includes(':');

export const STRATEGY_CENTER = {
    home: STRATEGY_HOME,
    groups: STRATEGY_GROUPS,
    pages: STRATEGY_PAGES,
    within: Object.fromEntries(EVERY_PAGE.filter((page) => page.group === undefined && !isRecord(page)).map(({ to, name }) => [to, [name]])),
    title: 'strategy.web.title',
    groupName: (key) => `strategy.web.groups.${key}`,
    pageName: (key) => STRATEGY_PAGES.find((page) => page.key === key)?.name ?? key,
    search: { name: 'strategy-search', label: 'strategy.web.search.label', hint: 'strategy.web.search.hint' },
};

/**
 * The address the navigation marks for a path. A page within another, such as a record that has an
 * address of its own kind, is read from the entry it stands behind.
 */
function entryOf(path) {
    let page = EVERY_PAGE.find(({ to }) => new RegExp(`^${to.replace(/:\w+\(([^)]*)\)/g, '$1').replace(/:\w+/g, '[^/]+')}/?$`).test(path));
    while (page && page.group === undefined && page.within) page = EVERY_PAGE.find(({ id }) => id === page.within);

    return page?.to ?? path;
}

export const strategyPageAt = (path) => pageAt(STRATEGY_CENTER, entryOf(path));

export const strategyNavigation = (opens, path) => navigationOf(STRATEGY_CENTER, opens, entryOf(path));

/** The control tower where it is theirs, or else the first page of the center that is. Null for whoever may open none. */
export const wayIntoStrategy = (opens) => wayInto(STRATEGY_CENTER, opens);

/**
 * The routes of the center, for `router.js`. Until a piece lists a page at the address of the center
 * itself, whoever writes that address is led to the first page that is theirs.
 */
export const strategyRoutes = () => [
    ...(EVERY_PAGE.some(({ to }) => to === STRATEGY_HOME) ? [] : [{ path: STRATEGY_HOME, component: () => import('../../pages/strategy/FirstPage.vue') }]),
    ...EVERY_PAGE.map((page) => ({
        path: page.to,
        name: page.id,
        component: page.component,
        meta: { label: page.name, page, ...(page.within ? { within: page.within } : {}) },
    })),
];
