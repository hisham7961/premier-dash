/*
 * Which pages there are, and an address for each.
 *
 * Nothing is listed here. The pages are the client's own routes and the server's few pages beside
 * them, and the records are those of the demonstration world (`records.php`) and whatever a page
 * links to. A page that is added to the router is opened by the next tour, and one that no address
 * was found for is said to have stayed closed.
 */
import { execFile } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { mock } from 'node:test';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { promisify } from 'node:util';

const run = promisify(execFile);

/** The tree that is looked at: this one, or another release of it that TOUR_TREE names. */
export const TREE = resolve(process.env.TOUR_TREE ?? fileURLToPath(new URL('../../..', import.meta.url)));
export const BACKEND = join(TREE, 'backend');
/** What the tour itself brings along, whichever tree it looks at. */
const OWN = fileURLToPath(new URL('.', import.meta.url));
const from = (path) => import(pathToFileURL(join(BACKEND, 'resources/js', path)).href);

/** How many of the addresses that differ only in the words behind the `?` are opened of one page. */
const WORDED = 6;

/** How many views are opened that only put several choices of one view together: a page whose choices are links has more of these than a day has hours. */
const TOGETHER = 3;
/** What is said behind the `?` about whose figures and which days, and never about which page. */
const NOT_THE_PAGE = new Set(['office', 'entity', 'entities', 'companies', 'range', 'from', 'to', 'page', 'per_page', 'sort', 'direction', 'next']);

/** An address nobody gave to anything, for the page that says so. */
const NOWHERE = '/nowhere';

/** Four digits in an address are a year, and the one that is running has less in it than the one before. */
const YEARS = [1, 0].map((back) => String(new Date().getFullYear() - back));

const isNumber = (value) => /^\d[\d,]*$/.test(value);

/** The router of the client, with what stops somebody at a page, outside a browser. */
export async function theRouter() {
    await from('testing/openPage.mjs');
    // The tests live on one fixed day. Here it is today.
    mock.timers.reset();
    const { router, routes, permissionGuard } = await from('router.js');
    const { asksOf } = await from('testing/pages.mjs');
    const { createPinia, setActivePinia } = await import(pathToFileURL(join(BACKEND, 'node_modules/pinia/dist/pinia.mjs')).href);
    const { useAuthStore } = await from('stores/auth.js');

    const files = new Map();
    const read = (route) => {
        const file = /import\(['"]\.\/([^'"]+)['"]\)/.exec(String(route.component))?.[1];
        if (file) files.set(route.name, `backend/resources/js/${file}`);
        route.children?.forEach(read);
    };
    routes.forEach(read);

    /** Every page, with the parts of its address that change and what each may be. */
    const pages = router.getRoutes()
        .filter(({ name, redirect }) => typeof name === 'string' && redirect === undefined)
        .map(({ name, path, meta }) => ({
            name,
            path,
            file: files.get(name) ?? null,
            guest: Boolean(meta.guest),
            fromOutside: Boolean(meta.fromOutside),
            asks: asksOf(name),
            // A page of the AI Workforce Center that is read of one office.
            ofAnOffice: meta.page?.of === 'office',
            within: typeof meta.within === 'object' && meta.within ? meta.within.name : meta.within ?? null,
            params: [...path.matchAll(/:(\w+)(?:\(((?:[^()\\]|\\.)*)\))?([?*+])?/g)].map(([, key, asked, many]) => ({ key, asked: asked ?? null, optional: many === '?' })),
        }));

    return {
        pages,
        /** The page an address opens, and what tells it from the other addresses of that page. */
        placeOf(address) {
            const { name, params, query, matched } = router.resolve(address);
            if (name === 'not-found' || matched.length === 0) return address === NOWHERE ? { name, page: name, view: '', exact: '' } : null;
            const words = Object.values(params).flat().filter((value) => value !== '' && !isNumber(value));
            const said = Object.keys(query).filter((key) => !NOT_THE_PAGE.has(key) && query[key]).sort();

            return {
                name,
                // Each word in an address is a page of its own. A number is one record of many.
                page: [name, ...words].join(' '),
                view: said.join('&'),
                office: Number(query.office) || null,
                exact: said.map((key) => (isNumber(String(query[key])) ? key : `${key}=${query[key]}`)).join('&'),
            };
        },
        /** Where somebody comes to who follows an address: `true` for the page itself, or the name of another. */
        async leadsTo(address, me = null) {
            setActivePinia(createPinia());
            const auth = useAuthStore();
            if (me) {
                auth.user = me;
                auth.status = 'authenticated';
            } else {
                auth.status = 'guest';
            }
            const to = router.resolve(address);
            const way = await permissionGuard(to);
            if (way === true) return true;
            const place = router.resolve(way);

            // Sent to the same page with whose it is said in its address, as an adviser is: it is open.
            return place.name === to.name && (await permissionGuard(place)) === true ? true : place.name;
        },
    };
}

/**
 * What the server answers with: the pages it has beside the application, for somebody who holds a
 * link and for a reviewer of the app stores, and which file answers an address of its API.
 */
export async function theServer() {
    const { stdout } = await run('php', ['artisan', 'route:list', '--json', '--method=GET', '--except-vendor'], { cwd: BACKEND, maxBuffer: 64e6 });
    const routes = JSON.parse(stdout);
    const api = routes.filter(({ uri, action }) => /^api\//.test(uri) && /^App\\/.test(action ?? '')).map(({ uri, action }) => ({
        fits: new RegExp(`^/${uri.replace(/\/\{\w+\?\}/g, '(?:/[^/]+)?').replace(/\{\w+\}/g, '[^/]+')}$`),
        exact: !uri.includes('{'),
        file: `backend/app/${action.split('@')[0].slice(4).replaceAll('\\', '/')}.php`,
    }));

    return {
        beside: routes
            .filter(({ uri, action }) => !/^(api|up|storage|sanctum)(\/|$)/.test(uri) && !uri.includes('{') && !/^Laravel\\/.test(action ?? ''))
            .map(({ uri, name }) => ({ name: name ?? uri, path: `/${uri.replace(/^\/+/, '')}`, file: null })),
        fileOf: (path) => api.filter(({ fits }) => fits.test(path)).sort((a, b) => Number(b.exact) - Number(a.exact))[0]?.file ?? null,
    };
}

/** What `records.php` finds for one person. */
async function recordsFor(tokens, reader) {
    const { stdout } = await run('php', [join(OWN, 'records.php'), tokens, reader], {
        cwd: BACKEND, maxBuffer: 64e6, env: { ...process.env, CACHE_STORE: 'array', TOUR_TREE: TREE },
    });

    return JSON.parse(stdout);
}

/** The addresses of a page that need no record: with each word its address may hold, a year, and without what may be left out. */
export function plainAddresses({ name, path, params }) {
    if (name === 'not-found') return [NOWHERE];
    let addresses = [path];

    for (const { key, asked, optional } of params) {
        const words = asked === '\\d{4}' ? YEARS : asked !== null && /^\w+(\|\w+)*$/.test(asked) ? asked.split('|') : [];
        const part = new RegExp(`/:${key}(\\((?:[^()\\\\]|\\\\.)*\\))?[?*+]?`);
        addresses = addresses.flatMap((address) => [
            ...(optional ? [address.replace(part, '')] : []),
            ...words.map((word) => address.replace(part, `/${word}`)),
        ]);
    }

    return addresses.filter((address) => !address.includes(':'));
}

/**
 * Of the records of one page, those that between them show the most: each one taken has more that the
 * others did not have than any that is left.
 */
export function mostDifferent(records, count) {
    const seen = new Set();
    const left = [...records];
    const taken = [];

    while (taken.length < count && left.length > 0) {
        const news = left.map(({ shows = [] }) => shows.filter((one) => !seen.has(one)).length);
        const at = news.indexOf(Math.max(...news));
        const [one] = left.splice(at, 1);
        one.shows?.forEach((what) => seen.add(what));
        taken.push(one);
    }

    return taken;
}

/**
 * The addresses to open, taken in as they are found and never more of one page than was asked for.
 *
 * @param {object} router what `theRouter()` gave
 * @param {number} records how many records of one kind are opened
 * @param {number[]} offices the offices whose pages are opened, each of them with as many records
 */
export function itinerary(router, records, offices = []) {
    const taken = new Map(); // address → { address, name, page, found }
    const counts = new Map();
    const views = new Map();
    const depth = new Map(); // address → how many choices lie between it and the view of the page as it opens
    const put = new Map();
    const query = (address) => [...new URL(address, 'http://here').searchParams].filter(([key]) => key !== 'next');
    const viewOf = (address) => `${new URL(address, 'http://here').pathname} ? ${new URL(address, 'http://here').searchParams.get('view') ?? ''}`;
    /** What was found on a view with a choice made, and only makes another: it shows what each of them shows, narrowed. */
    function deepIn(address, found) {
        if (!String(found).startsWith('/') || viewOf(found) !== viewOf(address)) return query(address).length > 0 ? 1 : 0;

        return (depth.get(found) ?? (query(found).some(([key]) => key !== 'view' && !NOT_THE_PAGE.has(key)) ? 1 : 0)) + 1;
    }

    return {
        all: () => [...taken.values()],
        has: (name) => [...taken.values()].some((one) => one.name === name),
        /** Takes an address in, or says null where the page has enough of them, or null where it leads to none. */
        take(address, found) {
            const place = router.placeOf(address);
            if (place === null || (place.office !== null && offices.length > 0 && !offices.includes(place.office))) return null;

            const asked = query(address);
            const clean = new URL(address, 'http://here').pathname + (asked.length > 0 ? `?${new URLSearchParams(asked)}` : '');
            if (taken.has(clean)) return null;

            // One record is opened once as it is, and once in each view that a link asks for.
            const key = `${place.page} ? ${place.exact} @ ${place.office ?? ''}`;
            const ofView = `${place.page} ? ${place.view} @ ${place.office ?? ''}`;
            if ((counts.get(key) ?? 0) >= (/\d/.test(new URL(clean, 'http://here').pathname) || place.exact.length > 0 ? (place.exact.length > 0 ? 1 : records) : 1)) return null;
            if (place.view !== '' && (views.get(ofView) ?? 0) >= WORDED) return null;
            const deep = deepIn(clean, found);
            const both = `${viewOf(clean)} @ ${place.office ?? ''}`;
            if (deep > 1 && (put.get(both) ?? 0) >= TOGETHER) return null;
            if (deep > 1) put.set(both, (put.get(both) ?? 0) + 1);
            depth.set(clean, deep);

            counts.set(key, (counts.get(key) ?? 0) + 1);
            views.set(ofView, (views.get(ofView) ?? 0) + 1);
            const one = { address: clean, ...place, found };
            taken.set(clean, one);

            return one;
        },
    };
}

/**
 * Where a reader starts: every page that needs no record, and the records of the world that are theirs to open.
 *
 * @param {object} order what `asked()` gave
 * @param {function} fault takes down an address of the server that no page has
 */
export async function firstAddresses(router, { file, records, offices = [] }, reader, fault) {
    const theirs = reader === 'guest' ? [] : await recordsFor(file, reader);
    // Whoever does not reach the offices that were asked for is looked at in the first one that they do.
    const reached = [...new Set(theirs.map(({ office }) => office).filter(Boolean))];
    const inOffices = reached.length === 0 ? offices.slice(0, 1) : offices.some((one) => reached.includes(one)) ? offices.filter((one) => reached.includes(one)) : reached.slice(0, 1);
    const route = itinerary(router, records, inOffices);
    // The pages that put companies side by side ask which, and show nothing before: those the center holds something of.
    const beside = [...new Set(theirs.filter(({ path }) => path.startsWith('/strategy/')).map(({ entity }) => entity))].filter(Number.isInteger).sort((a, b) => a - b);
    const withCompanies = (address) => (beside.length > 1 && address.startsWith('/strategy/portfolio') ? `${address}?entities=${beside.join(',')}` : address);
    const asRead = (page, address) => (page.ofAnOffice && inOffices.length > 0 ? inOffices.map((office) => `${address}?office=${office}`) : [withCompanies(address)]);
    for (const page of router.pages) for (const address of plainAddresses(page)) for (const one of asRead(page, address)) route.take(one, 'the router');
    if (reader === 'guest') return route;

    const kinds = new Map();
    for (const one of theirs) {
        const place = router.placeOf(one.path);
        const kind = place && `${place.page} ? ${place.view} @ ${place.office ?? ''}`;
        if (kind) kinds.set(kind, [...(kinds.get(kind) ?? []), one]);
        else fault({ kind: 'link', what: `the server gives ${one.is} an address that no page has: ${one.path}`, file: 'backend/app/Domain/Legal/RecordPage.php', at: null, theme: null, address: one.path, page: null, name: null, reader });
    }
    for (const kind of kinds.values()) for (const { path, is } of mostDifferent(kind, records)) route.take(path, is);

    return route;
}

/** Which file of the client an element was written in, by the mark the build puts on it. */
export async function filesByMark() {
    const { createHash } = await import('node:crypto');
    const { readdirSync } = await import('node:fs');
    const marks = {};

    for (const file of readdirSync(join(BACKEND, 'resources/js'), { recursive: true }).filter((name) => name.endsWith('.vue'))) {
        const path = `resources/js/${file}`;
        const source = readFileSync(join(BACKEND, path), 'utf8');
        marks[createHash('sha256').update(path + source).digest('hex').slice(0, 8)] = `backend/${path}`;
    }

    return marks;
}
