/*
 * The connectivity and operational intelligence center as `lib/center.js` reads one, out of the lists of its pieces.
 *
 * A piece lists its pages in `lib/enterprise/pages/<piece>.js`, and nowhere else on the web; the file is found by itself:
 *
 *   id         the name of its row in the server's `PageRegistry`, which says who may open it
 *   to         its address
 *   key        its name is `enterprise.<piece>.pages.<key>` in the dictionary of the piece
 *   within     the `id` of the page it stands behind; every page but the areas has one
 *   of         whom it is about: `either` one company or several (as good as always), `company` one, `center` the installation
 *   takes      which filters its answers follow, out of `FILTERS`. No other is offered on it or sent by it
 *   component  the page
 */
import { navigationOf, pageAt, wayInto } from '../center.js';
import { LISTS } from './pages/index.js';
import { ENTERPRISE_GROUPS, LEADS_TO } from './sitemap.js';

export const ENTERPRISE_HOME = '/enterprise';
export const ENTERPRISE_SETTINGS = '/enterprise/settings';

/** Every page of the center, each with the key of its name. */
export const EVERY_PAGE = Object.entries(LISTS).flatMap(([piece, pages]) => pages.map((page) => ({
    of: 'either', takes: [], ...page, name: `enterprise.${piece}.pages.${page.key}`,
})));

/** The entries of the navigation: the areas, the settings, and pages of the platform that are led to and not copied. */
export const ENTERPRISE_PAGES = [
    ...EVERY_PAGE.filter(({ group }) => group !== undefined),
    ...LEADS_TO.map(({ to, name }) => ({ to, name, key: name, group: 'inside' })),
];

const isRecord = ({ to }) => to.includes(':');

/** The pages of their own that belong to an area beside its views, by the `id` of the area. */
export const pagesWithin = (id) => EVERY_PAGE.filter((page) => page.within === id && !isRecord(page));

export const ENTERPRISE_CENTER = {
    home: ENTERPRISE_HOME,
    groups: ENTERPRISE_GROUPS,
    pages: ENTERPRISE_PAGES,
    within: Object.fromEntries(EVERY_PAGE.filter((page) => page.group === undefined && !isRecord(page)).map(({ to, name }) => [to, [name]])),
    title: 'enterprise.base.title',
    groupName: (key) => `enterprise.base.groups.${key}`,
    pageName: (key) => ENTERPRISE_PAGES.find((page) => page.key === key)?.name ?? key,
};

export const enterprisePageAt = (path) => pageAt(ENTERPRISE_CENTER, path);

/** The area a page stands behind, for one whose address does not begin with its area's: `/enterprise/leaks/9` is read in the treasury. */
function areaOf(path) {
    const isIn = (address) => path === address || path.startsWith(`${address}/`);
    let page = EVERY_PAGE.map((one) => ({ one, at: one.to.split('/:')[0] })).filter(({ at }) => at !== ENTERPRISE_HOME && isIn(at)).sort((a, b) => b.at.length - a.at.length)[0]?.one;
    while (page && page.group === undefined) page = EVERY_PAGE.find(({ id }) => id === page.within);

    return page?.to ?? path;
}

export const enterpriseNavigation = (opens, path) => navigationOf(ENTERPRISE_CENTER, opens, enterprisePageAt(path) ? path : areaOf(path));

/**
 * The tower where the center is theirs, and the place it is turned on for whoever may, which is there while it is off.
 * Otherwise null: what is led to from inside opens nobody the center.
 */
export const wayIntoEnterprise = (opens) => wayInto({ ...ENTERPRISE_CENTER, groups: ['areas'] }, opens) ?? opens(ENTERPRISE_SETTINGS, 'turn');

/** The routes of the center, for `router.js`. */
export const enterpriseRoutes = () => EVERY_PAGE.map((page) => ({
    path: page.to,
    name: page.id,
    component: page.component,
    meta: { label: page.name, page, ...(page.within ? { within: page.within } : {}), ...(page.passing ? { passing: true } : {}) },
}));
