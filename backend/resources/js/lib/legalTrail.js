/*
 * The way back from a record of the Legal & Compliance Center.
 *
 * A record's route names the list it belongs to (`meta.within` in `router.js`), and the page the
 * reader came from is held in the record's own address as `?back=<path>`, so a reload keeps it. The
 * frame draws the two above the title (`LegalTrail.vue`); no page draws its own.
 *
 * One step is kept and not a chain. What is held is an address like any other: following it asks
 * for its permission again, and only an address of this application is ever drawn.
 */
import { LEGAL_MODULES } from './legalModules.js';

/** Pages nobody means to come back to. */
const NOWHERE = ['login', 'password', 'forbidden', 'not-found'];

/** The main menu's own word for a page, where it is not the name of the route. */
const MENU = { 'purchase-orders': 'purchases', 'admin.dataQuality': 'adminQuality' };

const partsOf = (path) => [...path.matchAll(/:(\w+)(?:\([^)]*\))?(\?)?/g)].map(([, name, optional]) => ({ name, optional: optional === '?' }));

/** Which record an address names. A part that may be left out says where in it the reader is, and not which it is. */
function recordOf({ name, params, matched }) {
    const named = partsOf(matched.at(-1)?.path ?? '').filter(({ optional }) => !optional);

    return JSON.stringify([name, ...named.map((part) => params[part.name])]);
}

const isSame = (one, other) => recordOf(one) === recordOf(other);
const isPlace = ({ name, matched }) => matched.length > 0 && name !== undefined && !NOWHERE.includes(name);

/** The list a record belongs to, for the same company. `known` is what only the record can say of it. */
function listOf(router, { params, query, meta }, known = null) {
    if (!meta.within) return null;

    const { name, query: own } = typeof meta.within === 'string' ? { name: meta.within } : meta.within;
    const wanted = partsOf(router.getRoutes().find((route) => route.name === name).path).map((part) => part.name);
    // A company's own page is not narrowed to the company, and its list would open it again.
    const about = params.entity === undefined ? { entity: query.entity, company: query.company } : {};
    const narrowed = [about, own, known].flatMap((said) => Object.entries(said ?? {})).filter(([, value]) => value !== undefined && value !== null);

    return router.resolve({
        name,
        params: Object.fromEntries(Object.entries(params).filter(([part]) => wanted.includes(part))),
        query: Object.fromEntries(narrowed),
    });
}

/**
 * The register a record is kept in, for whichever company is in view: past the record a page belongs
 * to, where it is one step inside of it, and without the company the address was about.
 */
export function registerOf(router, route) {
    const place = listOf(router, route);
    if (place === null) return null;
    if (Object.values(place.params).some((value) => /^\d+$/.test(value))) return registerOf(router, place);
    const { entity, company, ...query } = place.query;

    return router.resolve({ name: place.name, params: place.params, query });
}

/** The page the reader came from, or null where the address holds nothing this application would open for them. */
function placeBefore(router, route, opens) {
    const path = route.query.back;
    if (typeof path !== 'string' || !/^\/(?![/\\])/.test(path)) return null;

    const place = router.resolve(path);

    return isPlace(place) && !isSame(place, route) && opens(place) ? place : null;
}

/**
 * What a page is called, as a key of the dictionary: its own name in `router.js`, its entry in one of
 * the two menus, or no more than that it was the page before.
 */
export function nameOfPlace({ name, params, meta, matched }) {
    if (meta.label) return meta.label.replace(/:(\w+)/g, (part, wanted) => params[wanted] ?? part);

    const listed = LEGAL_MODULES.find(({ to }) => to === matched.at(-1).path);
    if (listed) return `legal.modules.${listed.key}`;
    if (Object.keys(params).length > 0) return 'legal.trail.before';

    return `nav.${MENU[name] ?? name.replace(/[-.](\w)/g, (_, letter) => letter.toUpperCase())}`;
}

/**
 * The way back from a page: the list it belongs to, then where the reader came from. Where they came
 * from that list, it is one step that returns to it as they left it.
 *
 * @param {import('vue-router').Router} router
 * @param {object} route the page they are on
 * @param {(place: object) => boolean} opens whether a page is one of this reader's
 * @param {object} [known] what narrows the list, where only the record can say
 * @returns {Array<{to: string, name: string, isBefore: boolean}>} empty on a page that is not a record
 */
export function trailOf(router, route, opens, known) {
    const list = listOf(router, route, known);
    if (list === null) return [];

    const before = placeBefore(router, route, opens);
    const cameFromList = before !== null && isSame(before, list);

    return [
        ...(opens(list) ? [{ to: (cameFromList ? before : list).fullPath, name: nameOfPlace(list), isBefore: false }] : []),
        ...(before && !cameFromList ? [{ to: before.fullPath, name: nameOfPlace(before), isBefore: true }] : []),
    ];
}

/** What a record's address holds of the way back, or null. */
function heldFor(router, to, from) {
    if (!isPlace(from)) return null;

    const held = typeof from.query.back === 'string' ? from.query.back : null;
    // Another part or filter of the same record.
    if (isSame(to, from)) return held;

    // Going back the way one came is not coming from anywhere.
    const returns = [listOf(router, from), held && router.resolve(held)];
    if (returns.some((place) => place && isSame(place, to))) return null;

    // A form is a step on the way to the record it writes.
    if (from.meta.passing) return held;

    const query = { ...from.query };
    delete query.back;

    return router.resolve({ path: from.path, query, hash: from.hash }).fullPath;
}

/**
 * The guard that writes the way back into a record's address when a reader follows a link to it.
 *
 * The browser's own back and forward buttons, a reload and an address typed by hand have moved the
 * history before the guard is asked. Nothing is added to those: another address in place of theirs
 * would be a new entry, and the back button would never get past it.
 *
 * @param {import('vue-router').Router} router
 */
export function holdWayBack(router) {
    return (to, from) => {
        if (!to.meta.within || to.query.back || router.options.history.location === to.fullPath) return true;

        const back = heldFor(router, to, from);

        return back ? { path: to.path, query: { ...to.query, back }, hash: to.hash } : true;
    };
}
