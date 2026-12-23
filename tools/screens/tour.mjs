/**
 * Open every page of the application and write down what a machine can fault.
 *
 *   cd backend && npm run build && cd ..
 *   DB_DATABASE=pd_demo SHOT_TOKENS=/somewhere/tokens.json SHOT_DIR=/somewhere/tour \
 *     node tools/screens/tour.mjs --serve=8099
 *
 * The pages are the client's own routes and the records are those of the demonstration world
 * (`demo/legal.php`), so a page added to the router is opened by the next tour. What is looked for is
 * in `tour/judge.mjs`. What is found lands in `SHOT_DIR/faults.md` for whoever mends it and in
 * `faults.json` for a machine, and the exit code says whether anything was: 0 nothing, 1 something,
 * 2 that the tour could not be made.
 *
 *   --only=REGEX      pages whose address or name in the router fits, as `--only='^/legal/tax'`
 *   --as=NAMES        whose tokens of the file, `owner` unless said otherwise; `all` is every one of
 *                     READERS below, and `guest` is somebody who is not signed in
 *   --languages=ar,en  --themes=light,dark  --widths=desktop,phone (and tablet)
 *   --corners=...     `ar-light-desktop,en-dark-phone`: these alone, in place of the three above
 *   --records=2       how many records of one kind are opened, those that differ most from each other
 *   --states=...      `loading,error,forbidden,offline`: every page once more with its answers held back
 *   --press           press what opens something, a tab, a folded part or a form, and judge that too;
 *                     nothing is written, because no request but a reading one leaves the browser
 *   --pictures        keep a picture of every opening
 *   --workers=4       pages open at once
 *   --serve=PORT      start the application over DB_DATABASE and stop it afterwards; without it one is
 *                     running at SHOT_BASE, and `tour/serve.php` says how to start one without a limit a minute
 *   --again           only what had a fault the last time, read from `faults.json` in SHOT_DIR
 *   --list            say which addresses would be opened first, and stop
 */
import { spawn } from 'node:child_process';
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join, resolve } from 'node:path';
import { Lane, SIZES, opener } from './tour/opening.mjs';
import { BACKEND, filesByMark, itinerary, mostDifferent, plainAddresses, recordsFor, theRouter, theServer } from './tour/pages.mjs';
import { write } from './tour/report.mjs';
import { vocabulary } from './tour/words.mjs';

/** Those who read the application differently: who may do everything, who may do little, who is let in from outside, and who has nothing recorded yet. */
const READERS = ['owner', 'reader', 'adviser', 'newcomer'];
const HELD_BACK = ['loading', 'error', 'forbidden', 'offline'];

const flags = Object.fromEntries(process.argv.slice(2).map((one) => /^--([\w-]+)(?:=(.*))?$/s.exec(one)?.slice(1)).filter(Boolean).map(([key, value]) => [key, value ?? true]));
const listed = (key, otherwise) => (typeof flags[key] === 'string' ? flags[key].split(',').filter(Boolean) : otherwise);
const stop = (why) => { console.error(why); process.exit(2); };

const CORNERS = listed('corners', listed('languages', ['ar', 'en']).flatMap((language) => listed('widths', ['desktop', 'phone']).flatMap((width) => listed('themes', ['light', 'dark']).map((theme) => [language, theme, width].join('-')))))
    .map((corner) => { const [language, theme, width] = corner.split('-'); return ['ar', 'en'].includes(language) && ['light', 'dark'].includes(theme) && SIZES[width] ? { language, theme, width } : stop(`There is no corner "${corner}".`); });
/** One language and one width, with the themes to judge in it: a page is loaded once for them all. */
const WINDOWS = [...Map.groupBy(CORNERS, ({ language, width }) => `${language} ${width}`).values()].map((mine) => ({ language: mine[0].language, width: mine[0].width, themes: mine.map(({ theme }) => theme) }));
const STATES = listed('states', []);
const [RECORDS, WORKERS] = [Number(flags.records ?? 2), Number(flags.workers ?? 4)];
const ONLY = typeof flags.only === 'string' ? new RegExp(flags.only) : null;
const TOKENS = process.env.SHOT_TOKENS ? resolve(process.env.SHOT_TOKENS) : stop('SHOT_TOKENS names no file of tokens: tools/screens/demo/legal.php writes one.');
const OUT = resolve(process.env.SHOT_DIR ?? join(process.cwd(), 'tour-report'));
const BASE = flags.serve ? `http://127.0.0.1:${flags.serve}` : (process.env.SHOT_BASE ?? 'http://127.0.0.1:8099').replace(/\/+$/, '');

for (const state of STATES) if (!HELD_BACK.includes(state)) stop(`There is no state "${state}": ${HELD_BACK.join(', ')}.`);
const tokens = JSON.parse(readFileSync(TOKENS, 'utf8'));
const people = Object.keys(tokens).filter((key) => typeof tokens[key] === 'string');
const readers = flags.as === 'all' ? READERS.filter((one) => people.includes(one)) : listed('as', ['owner']);
for (const reader of readers) if (reader !== 'guest' && !people.includes(reader)) stop(`The file of tokens has nobody called ${reader}: ${people.join(', ')}.`);
mkdirSync(join(OUT, 'pictures'), { recursive: true });

/* ── What there is to open ─────────────────────────────────────────────────────────────── */

const router = await theRouter();
const { beside, fileOf } = await theServer();
const pages = new Map([...router.pages, ...beside].map((page) => [page.name, page]));
const fits = ({ name, address }) => ONLY === null || ONLY.test(address) || ONLY.test(name);
const [faults, views, asked] = [[], [], []];

/** Where a reader starts: every page that needs no record, and the records of the world that are theirs to open. */
async function firstAddresses(reader) {
    const route = itinerary(router, RECORDS);
    for (const page of router.pages) for (const address of plainAddresses(page)) route.take(address, 'the router');

    if (reader !== 'guest') {
        const kinds = new Map();
        for (const one of await recordsFor(TOKENS, reader)) {
            const place = router.placeOf(one.path);
            if (place) kinds.set(`${place.page} ? ${place.view}`, [...(kinds.get(`${place.page} ? ${place.view}`) ?? []), one]);
            else faults.push({ kind: 'link', what: `the server gives ${one.is} an address that no page has: ${one.path}`, file: 'backend/app/Domain/Legal/RecordPage.php', at: null, theme: null, address: one.path, page: null, name: null, reader, ...WINDOWS[0], state: 'ordinary' });
        }
        for (const records of kinds.values()) for (const { path, is } of mostDifferent(records, RECORDS)) route.take(path, is);
    }

    return route;
}

if (flags.list) {
    for (const reader of readers) for (const { address, name, found } of (await firstAddresses(reader)).all().filter(fits)) console.log([reader, address, name, found].join('\t'));
    process.exit(0);
}

/* ── The application, and a browser ────────────────────────────────────────────────────── */

let server = null;
if (flags.serve) {
    if (!/^pd_/.test(process.env.DB_DATABASE ?? '')) stop('--serve looks at the database that DB_DATABASE names, and its name starts with pd_.');
    server = spawn('php', ['-d', 'opcache.enable_cli=1', '-d', 'opcache.max_accelerated_files=30000', '-S', `127.0.0.1:${flags.serve}`, '-t', 'public', '../tools/screens/tour/serve.php'], {
        cwd: BACKEND, stdio: 'ignore', detached: true,
        env: { ...process.env, CACHE_STORE: 'file', SESSION_DRIVER: 'file', QUEUE_CONNECTION: 'sync', APP_URL: BASE, PHP_CLI_SERVER_WORKERS: String(WORKERS + 2) },
    });
}
const stopServer = () => { if (server) try { process.kill(-server.pid); } catch { /* It is gone already. */ } server = null; };
process.on('exit', stopServer);
for (let tries = 0; !await fetch(`${BASE}/up`).then((answer) => answer.ok, () => false); tries++) {
    if (tries > 60) stop(`Nothing answers at ${BASE}.`);
    await new Promise((done) => { setTimeout(done, 500); });
}

const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT_PATH ?? 'playwright');
// Stopped by hand, the tour still writes what it has: the browser is not to go before it does.
const browser = await chromium.launch({ handleSIGINT: false, handleSIGTERM: false, handleSIGHUP: false });
const marks = await filesByMark();
const open = opener({
    base: BASE, tokens, router, pages, fileOf, frameOf, press: Boolean(flags.press), book: await vocabulary(),
    pictures: flags.pictures ? ({ reader, address, language, theme, width, state, pressed }) => join(OUT, 'pictures', `${[reader, address.replace(/^\//, '').replace(/[^\w]+/g, '-') || 'start', language, theme, width, state === 'ordinary' ? null : state, pressed?.replace(/[^\p{L}\p{N}]+/gu, '-').slice(0, 40)].filter(Boolean).join('.')}.jpg`) : null,
});

const began = Date.now();
const minutes = () => Math.round((Date.now() - began) / 6000) / 10;
const me = async (reader) => {
    if (reader === 'guest') return null;
    const answer = await fetch(`${BASE}/api/v1/auth/me`, { headers: { Accept: 'application/json', Authorization: `Bearer ${tokens[reader]}` } });

    return answer.ok ? (await answer.json()).user : null;
};

const groupOf = (name) => /^(\w+)\./.exec(name)?.[1] ?? '';
const frames = new Map();

/** What the frame round a page asks for: whatever more than half of the pages of its part of the application do. */
function frameOf(reader, name) {
    const key = `${reader} ${groupOf(name)}`;
    if (!frames.has(key)) {
        const near = asked.filter((one) => one.reader === reader && groupOf(one.name) === groupOf(name));
        const counts = new Map();
        for (const { paths } of near) for (const path of paths) counts.set(path, (counts.get(path) ?? 0) + 1);
        frames.set(key, new Set([...counts].filter(([, count]) => count > near.length / 2).map(([path]) => path)));
    }

    return frames.get(key);
}

/** Opens one view and takes down what came of it. */
async function visit(lane, view, options) {
    const { faults: found, ...result } = await open(lane, view, options);
    const { reader, address, page, name, language, width, themes, found: from = null, state = 'ordinary' } = view;
    for (const fault of found) faults.push({ ...fault, address, page, name, reader, language, width, state });
    views.push({ address, page, name, reader, language, width, themes, state, from, opened: result.opened, led: result.led, heading: result.heading, window: result.window, faults: found.length });
    if (state === 'ordinary' && result.opened) asked.push({ reader, name, paths: result.asked });

    return result;
}

/** Opens what is in the queue, as many at once as there are workers, and with it what is found on the way. */
async function through(queue, each) {
    let [busy, done] = [0, 0];
    await Promise.all(Array.from({ length: WORKERS }, async () => {
        const lane = new Lane(browser, tokens, marks);
        while (queue.length > 0 || busy > 0) {
            const view = queue.shift();
            if (view === undefined) { await new Promise((next) => { setTimeout(next, 150); }); continue; }
            busy++;
            try { await each(lane, view); } finally { busy--; }
            if (++done % 25 === 0) console.log(`${views.length} opened, ${queue.length} to go here, ${faults.length} faults seen, ${minutes()} minutes`);
        }
        await lane.leave();
    }));
}

/* ── The tour ───────────────────────────────────────────────────────────────────────────── */

/** The first window of one reader: every address there is, and every one that the opened pages lead to. */
async function find(reader, wanted = fits) {
    const who = await me(reader);
    if (who === null && reader !== 'guest') stop(`${reader} is not signed in to this database.`);
    const route = await firstAddresses(reader);
    const seen = (one) => ({ ...one, reader, ...WINDOWS[0] });
    const queue = [];
    const judged = new Map();
    const looked = new Set();

    /** A link has to lead to a page, and to one that whoever reads it may open. */
    async function follow(link, view) {
        if (!judged.has(link)) {
            const { pathname } = new URL(link, BASE);
            const isServers = beside.some(({ path }) => path === pathname) || /^\/(api|storage|build)\//.test(pathname);
            judged.set(link, router.placeOf(link) === null ? (isServers ? null : 'a link that leads to no page') : (await router.leadsTo(link, who)) === 'forbidden' ? 'a link to a page that is closed to whoever reads it' : null);
        }
        if (judged.get(link)) faults.push({ kind: 'link', what: `${judged.get(link)}: ${link}`, file: pages.get(view.name)?.file ?? null, at: null, theme: null, address: view.address, page: view.page, name: view.name, reader, language: view.language, width: view.width, state: 'ordinary' });
    }

    const each = async (lane, view) => {
        looked.add(view.address);
        const { links } = view.onlyTheWay ? await open(lane, view, { finding: true }) : await visit(lane, view, { finding: true });
        for (const link of links) {
            const one = route.take(link, view.address);
            if (one !== null && wanted(one)) queue.push(seen(one));
            if (!view.onlyTheWay) await follow(link, view);
        }
    };

    for (const one of route.all()) if (wanted(one)) queue.push(seen(one));
    await through(queue, each);

    // Whatever is still unseen is behind a record: that record's own address and the rest, or, where a
    // part of the pages was asked for, the page above it, which is opened for its links alone.
    for (let more = who?.is_owner === true || ONLY !== null; more;) {
        more = false;
        for (const page of router.pages.filter(({ name, path }) => !route.has(name) && wanted({ name, address: path }))) {
            for (const address of deeper(page, route)) {
                const one = route.take(address, 'an address above it');
                if (one) { queue.push(seen(one)); more = true; }
            }
            if (ONLY === null || route.has(page.name)) continue;
            for (const way of waysTo(page, route).filter(({ address }) => !looked.has(address))) { looked.add(way.address); queue.push({ ...seen(way), onlyTheWay: true }); more = true; }
        }
        await through(queue, each);
    }

    return who;
}

const shape = (path) => path.split('/').map((part) => (part.startsWith(':') ? ':' : part));

/** The addresses of a page that lies under a record whose own page is known, or that puts several of them side by side. */
function deeper(page, route) {
    const mine = shape(page.path);
    const several = page.params.length === 1 && page.params[0].asked !== null && new RegExp(`^(?:${page.params[0].asked})$`).test('1,2');
    for (let length = mine.length - 1; length > 1; length--) {
        const start = page.path.split('/').slice(0, length).join('/');
        if (several && !start.includes(':')) {
            const records = [...new Set(route.all().map(({ address }) => new RegExp(`^${start}/(\\d+)(?:\\?|$)`).exec(address)?.[1]).filter(Boolean))].slice(0, 2);
            if (records.length === 2) return [page.path.replace(/:\w+(\(.*\))?$/, records.join(','))];
        }
        const above = router.pages.find(({ path, params }) => params.length > 0 && shape(path).join('/') === mine.slice(0, length).join('/'));
        const known = above ? route.all().filter(({ name }) => name === above.name) : [];
        const rest = plainAddresses({ path: `/${page.path.split('/').slice(length).join('/')}`, params: page.params.slice(above?.params.length ?? 0) });
        if (known.length > 0 && rest.length > 0) return known.slice(0, RECORDS).flatMap(({ address }) => rest.map((more) => address.replace(/(\?|$)/, `${more}$1`)));
    }

    return [];
}

/** The pages that may lead to one: the list it says it is within, each address above its own, and what leads to those. */
function waysTo(page, route, tried = new Set()) {
    tried.add(page.name);
    const names = [page.within, ...router.pages.filter(({ path }) => path !== '/' && page.path.startsWith(`${path}/`)).map(({ name }) => name)].filter((name) => name && !tried.has(name));
    const known = route.all().filter(({ name }) => names.includes(name)).slice(0, 6);

    return known.length > 0 ? known : names.map((name) => pages.get(name)).filter(Boolean).flatMap((above) => waysTo(above, route, tried)).slice(0, 6);
}

async function tour() {
    if (flags.again) {
        const last = JSON.parse(readFileSync(join(OUT, 'faults.json'), 'utf8'));
        const due = last.views.filter((view) => view.faults > 0 && fits(view)).map((view) => ({ ...view, found: view.from }));
        await through(due.filter(({ state }) => state === 'ordinary'), visit);
        await frame(due.filter(({ state }) => state !== 'ordinary'));
        return through(due.filter(({ state }) => state !== 'ordinary'), visit);
    }

    let owner = false;
    for (const reader of readers) owner = (await find(reader))?.is_owner === true || owner;

    // The few pages the server has beside the application, for somebody who holds a link.
    await through(beside.filter(({ name, path }) => fits({ name, address: path })).map(({ name, path }) => ({ address: path, page: name, name, reader: 'guest', ...WINDOWS[0] })), visit);

    // What no reader who was asked for may open is somebody else's: signing in, a new password, an adviser's own page.
    const isOpen = (name) => views.some((view) => view.name === name && view.opened);
    if (owner) {
        for (const reader of ['guest', ...people].filter((one) => !readers.includes(one))) {
            const who = await me(reader);
            const theirs = new Set();
            for (const { name, path, params } of router.pages) if (fits({ name, address: path }) && !isOpen(name) && (await router.leadsTo(params.length > 0 ? { name, params: Object.fromEntries(params.map(({ key }) => [key, '1'])) } : path, who).catch(() => null)) === true) theirs.add(name);
            if (theirs.size > 0 && (who !== null || reader === 'guest')) await find(reader, ({ name }) => theirs.has(name));
        }
    }

    const opened = views.filter((view) => view.opened);
    const again = ({ address, page, name, reader, from }) => ({ address, page, name, reader, found: from });
    await through(WINDOWS.slice(1).flatMap((window) => opened.map((view) => ({ ...again(view), ...window }))), visit);

    if (STATES.length > 0) {
        const once = [...new Map(opened.filter(({ reader }) => reader !== 'guest').map((view) => [`${view.reader} ${view.page}`, again(view)])).values()];
        await frame(once);
        await through(once.flatMap((view) => WINDOWS.flatMap((window) => STATES.map((state) => ({ ...view, ...window, state })))), async (lane, view) => {
            const mark = views.length;
            const { judged } = await visit(lane, view);
            if (!judged) views.splice(mark, 1); // It asks for nothing of its own, so nothing could be held back.
        });
    }

    for (const page of pages.values()) {
        if (!fits({ name: page.name, address: page.path }) || isOpen(page.name) || !owner) continue;
        const tried = views.find(({ name }) => name === page.name);
        faults.push({ kind: 'closed', what: tried ? `nobody could open ${page.path}: ${tried.reader} came to ${tried.led}` : `no address is known for ${page.path}: the demonstration has no record of this kind, or no page leads to one`, file: page.file, at: null, theme: null, address: page.path, page: page.name, name: page.name, reader: readers[0], ...WINDOWS[0], state: 'ordinary' });
    }

    const named = Map.groupBy(views.filter(({ window }) => window), ({ window }) => window);
    for (const [window, mine] of named) {
        const headings = new Set(mine.map(({ page }) => page));
        if (headings.size > 9) faults.push({ kind: 'title', what: `the window is called "${window}" on ${headings.size} different pages, so nobody can tell two of them apart in a list of windows or in the history`, file: 'backend/resources/js/router.js', at: null, theme: null, address: mine[0].address, page: mine[0].page, name: mine[0].name, reader: mine[0].reader, language: mine[0].language, width: mine[0].width, state: 'ordinary' });
    }
}

/** Where few pages were opened, some of their neighbours are asked what the frame round them asks for. */
async function frame(due) {
    const queue = [];
    for (const [key, mine] of Map.groupBy(due, ({ reader, name }) => `${reader} ${groupOf(name)}`)) {
        const [reader, name] = [mine[0].reader, mine[0].name];
        const known = new Set(asked.filter((one) => `${one.reader} ${groupOf(one.name)}` === key).map((one) => one.name));
        if (known.size >= 8) continue;
        const who = await me(reader);
        for (const page of router.pages.filter((one) => groupOf(one.name) === groupOf(name) && !known.has(one.name) && one.params.length === 0)) {
            if (queue.length >= 8 || (await router.leadsTo(page.path, who)) !== true) continue;
            queue.push({ address: page.path, page: page.name, name: page.name, reader, ...WINDOWS[0] });
        }
    }
    await through(queue, async (lane, view) => { const { asked: paths } = await open(lane, view); asked.push({ reader: view.reader, name: view.name, paths }); });
}

/** Writes what was found, and says with a number whether anything was. */
function finish(cut = false) {
    const groups = write(OUT, { faults, views, cut, corners: CORNERS, minutes: minutes(), command: `node tools/screens/tour.mjs ${process.argv.slice(2).join(' ')}`.trim() });
    console.log(`${views.length} openings of ${new Set(views.filter(({ opened }) => opened).map(({ page }) => page)).size} pages in ${minutes()} minutes. ${groups.length} different faults, seen ${faults.length} times: ${join(OUT, 'faults.md')}`);

    return cut ? 2 : Number(faults.length > 0);
}

for (const signal of ['SIGINT', 'SIGTERM', 'SIGHUP']) {
    process.on(signal, () => {
        const code = finish(true);
        stopServer();
        browser.close().catch(() => {}).finally(() => process.exit(code));
    });
}

let code = 2;
try {
    await tour();
    code = finish();
} catch (error) {
    code = finish(true);
    console.error(error);
}
await browser.close().catch(() => {});
stopServer();
process.exit(code);
