/*
 * The AI Workforce Center as `lib/center.js` reads one, out of the lists of its pieces.
 *
 * A piece lists its pages in `lib/workforce/pages/<piece>.js`, and nowhere else on the web:
 *
 *   id         the name of its row in the server's `PageRegistry`, which says who may open it
 *   to         its address
 *   key        its name is `workforce.<piece>.pages.<key>` in the dictionary of the piece
 *   group      one of the five of `sitemap.js`: it is an entry of the navigation
 *   within     or the `id` of the page it stands behind: a record has its way back to it, and a page
 *              without a number in its address is found by its name
 *   of         whom it is about: `office` (as good as always), `mine` one person over all their offices,
 *              `center` the installation
 *   takes      which filters its answers follow, out of `FILTERS`. No other is offered on it or sent by it
 *   drawn      it can be read as an office and as lists: both views stand at its one address
 *   component  the page
 *
 * An example from this line to its states is in `components/workforce/README.md`.
 */
import { navigationOf, pageAt, wayInto } from '../center.js';
import { LISTS } from './pages/index.js';
import { WORKFORCE_GROUPS, inOrder } from './sitemap.js';

export const WORKFORCE_HOME = '/workforce';

/** Every page of the center, each with the key of its name. */
export const EVERY_PAGE = Object.entries(LISTS).flatMap(([piece, pages]) => pages.map((page) => ({
    of: 'office', takes: [], drawn: false, ...page, name: `workforce.${piece}.pages.${page.key}`,
})));

/** The entries of the navigation. */
export const WORKFORCE_PAGES = inOrder(EVERY_PAGE.filter(({ group }) => group !== undefined));

const isRecord = ({ to }) => to.includes(':');

export const WORKFORCE_CENTER = {
    home: WORKFORCE_HOME,
    groups: WORKFORCE_GROUPS,
    pages: WORKFORCE_PAGES,
    within: Object.fromEntries(EVERY_PAGE.filter((page) => page.group === undefined && !isRecord(page)).map(({ to, name }) => [to, [name]])),
    title: 'workforce.shell.title',
    groupName: (key) => `workforce.shell.groups.${key}`,
    pageName: (key) => WORKFORCE_PAGES.find((page) => page.key === key)?.name ?? key,
    search: { name: 'workforce-search', label: 'workforce.shell.search.label', hint: 'workforce.shell.search.hint' },
};

/** The address the navigation marks for a path: a page within another is read from the entry it stands behind. */
function entryOf(path) {
    let page = EVERY_PAGE.find(({ to }) => new RegExp(`^${to.replace(/:\w+\(([^)]*)\)/g, '$1').replace(/:\w+/g, '[^/]+')}/?$`).test(path));
    while (page && page.group === undefined && page.within) page = EVERY_PAGE.find(({ id }) => id === page.within);

    return page?.to ?? path;
}

export const workforcePageAt = (path) => pageAt(WORKFORCE_CENTER, entryOf(path));

export const workforceNavigation = (opens, path) => navigationOf(WORKFORCE_CENTER, opens, entryOf(path));

/** The office where it is theirs, or else the first page of the center that is. Null for whoever may open none. */
export const wayIntoWorkforce = (opens) => wayInto(WORKFORCE_CENTER, opens);

/** Most readers are led from the address of the center to its first page: the code of it comes along and not one step later. */
const theFirstComesAlong = () => { EVERY_PAGE.find(({ to }) => to === wayIntoWorkforce(() => true))?.component().catch(() => {}); };

/**
 * The routes of the center, for `router.js`. Until a piece lists a page at the address of the center
 * itself, whoever writes that address is led to the first page that is theirs.
 */
export const workforceRoutes = () => [
    ...(EVERY_PAGE.some(({ to }) => to === WORKFORCE_HOME) ? [] : [{ path: WORKFORCE_HOME, name: 'workforce', component: () => { theFirstComesAlong(); return import('../../pages/workforce/FirstPage.vue'); } }]),
    ...EVERY_PAGE.map((page) => ({
        path: page.to,
        name: page.id,
        component: page.component,
        meta: { label: page.name, page, ...(page.within ? { within: page.within } : {}) },
    })),
];
