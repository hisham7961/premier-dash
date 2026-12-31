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
 *   --languages=ar,en  --themes=light,dark  --widths=desktop,phone (and tablet, and narrow for 375 points)
 *   --corners=...     `ar-light-desktop,en-dark-phone`: these alone, in place of the three above
 *   --records=2       how many records of one kind are opened, those that differ most from each other
 *   --offices=trading  which offices of the AI Workforce Center its pages are opened in, by the names in the
 *                     file of tokens; the first of them unless said otherwise, and `all` is every one
 *   --states=...      `loading,error,forbidden,offline`: every page once more with its answers held back
 *   --press           press what opens something, a tab, a folded part or a form, and judge that too;
 *                     nothing is written, because no request but a reading one leaves the browser
 *   --pictures        keep a picture of every opening
 *   --workers=4       pages open at once
 *   --serve=PORT      start the application over DB_DATABASE and stop it afterwards; without it one is
 *                     running at SHOT_BASE, and `tour/serve.php` says how to start one without a limit a minute
 *   --says            take down what every page says and does, and what each press brings, in
 *                     `SHOT_DIR/says`, for `compare.mjs`; a page is judged besides only with --judged
 *   --clothes         with --says: look on each page for what is not of the design system (`tour/clothes.mjs`)
 *   --round           with --says: press what stands round every page on the first page that is opened
 *   --like=FOLDER     open the addresses another run took down there, and what the router has besides
 *   --go-on           leave out what stands in `SHOT_DIR/says` already: a run may be stopped and taken up again. A page that was
 *                     only looked at is still to be pressed, unless it says --go-on=all
 *   --presses=90      how often one page is pressed with --says
 *   --now=TIME        the time it is, for the server and for the browser: `2026-12-28T06:00:00Z`
 *   --letters=FOLDER  the letters of the font server, from a folder with `fonts.css`, where no page may ask outside
 *   --again           only what had a fault the last time, read from `faults.json` in SHOT_DIR
 *   --list            say which addresses would be opened first, and stop
 */
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
import { asked as askedFor, stop } from './tour/asked.mjs';
import { dressed, wordsOf } from './tour/clothes.mjs';
import { letters } from './tour/letters.mjs';
import { fileName, keptBefore, toldIn } from './tour/kept.mjs';
import { Lane, SIZES, opener } from './tour/opening.mjs';
import { filesByMark, firstAddresses, plainAddresses, theRouter, theServer } from './tour/pages.mjs';
import { write } from './tour/report.mjs';
import { answered, served } from './tour/server.mjs';
import { AGAIN, MOST } from './tour/telling.mjs';
import { vocabulary } from './tour/words.mjs';

const order = askedFor(Object.keys(SIZES));
const { flags, corners: CORNERS, states: STATES, records: RECORDS, workers: WORKERS, only: ONLY, out: OUT, base: BASE, tokens, people, readers, fits } = order;
/** One language and one width, with the themes to judge in it: a page is loaded once for them all. */
const WINDOWS = [...Map.groupBy(CORNERS, ({ language, width }) => `${language} ${width}`).values()].map((mine) => ({ language: mine[0].language, width: mine[0].width, themes: mine.map(({ theme }) => theme) }));

/** What the tour ended with, once it has. */
let ended = null;

/** Where what the pages say is written, and what another run opened. */
const SAYS = flags.says ? join(OUT, 'says') : null;
const HELD = join(OUT, 'held'); // With its answers held back a page is a picture, and what it says is not compared.
if (SAYS) for (const folder of [SAYS, HELD]) mkdirSync(folder, { recursive: true });
const LIKE = flags.like === 'kept' ? keptBefore() : typeof flags.like === 'string' ? toldIn(flags.like) : null;
const NOW = typeof flags.now === 'string' ? flags.now : null;
if (NOW) process.env.TOUR_NOW = NOW; // For the server, where this starts one.

/** The forms that were gone through already, for each reader, language and width. */
const forms = new Map();
const explored = ({ reader, language, width }) => { const key = `${reader} ${language} ${width}`; if (!forms.has(key)) forms.set(key, new Set()); return forms.get(key); };
if (SAYS && flags['go-on']) for (const one of toldIn(OUT)) for (const form of one.forms ?? []) explored(one).add(form);

/* ── What there is to open ─────────────────────────────────────────────────────────────── */

const router = await theRouter();
const { beside, fileOf } = await theServer();
const pages = new Map([...router.pages, ...beside].map((page) => [page.name, page]));
const [faults, views, asked] = [[], [], []];
const first = (reader) => firstAddresses(router, order, reader, (fault) => faults.push({ ...fault, ...WINDOWS[0], state: 'ordinary' }));

if (flags.list) {
    for (const reader of readers) for (const { address, name, found } of (await first(reader)).all().filter(fits)) console.log([reader, address, name, found].join('\t'));
    process.exit(0);
}

/* ── The application, and a browser ────────────────────────────────────────────────────── */

const stopServer = await served(order);
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT_PATH ?? 'playwright');
// Stopped by hand, the tour still writes what it has: the browser is not to go before it does.
const launched = () => chromium.launch({ handleSIGINT: false, handleSIGTERM: false, handleSIGHUP: false });
let browser = await launched();
/** Another browser in the place of one that is gone. */
let another = null;
const theBrowser = () => (browser.isConnected() ? browser : (another ??= launched().then((one) => { [browser, another] = [one, null]; return one; })));
const marks = await filesByMark();
const open = opener({
    base: BASE, tokens, router, pages, fileOf, frameOf, press: Boolean(flags.press), book: await vocabulary(),
    says: SAYS ? { explored, round: Boolean(flags.round), judged: Boolean(flags.judged), dress: flags.clothes ? await dressed() : null } : null,
    pictures: !flags.pictures ? null : SAYS ? ({ theme, path, ...view }) => join(OUT, 'pictures', `${fileName(view, theme, path)}.jpg`) : ({ reader, address, language, theme, width, state, pressed }) => join(OUT, 'pictures', `${[reader, address.replace(/^\//, '').replace(/[^\w]+/g, '-') || 'start', language, theme, width, state === 'ordinary' ? null : state, pressed?.replace(/[^\p{L}\p{N}]+/gu, '-').slice(0, 40)].filter(Boolean).join('.')}.jpg`),
});

const began = Date.now();
const minutes = () => Math.round((Date.now() - began) / 6000) / 10;
const me = async (reader) => {
    if (reader === 'guest') return null;
    const answer = await answered(`${BASE}/api/v1/auth/me`, { headers: { Accept: 'application/json', Authorization: `Bearer ${tokens[reader]}` } });

    return answer.ok ? (await answer.json()).user : null;
};

const groupOf = (name) => /^(\w+)\./.exec(name)?.[1] ?? '';
const frames = new Map();
/** Whoever may open every record there is. */
const owners = new Set();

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

/** The pages that were taken down already with one record, for each reader and window. */
const met = new Set();

/** Opens a view, and once more where the browser did not live through it. */
async function lived(lane, view, options) {
    const gone = /crashed|has been closed|Target closed|Browser closed/;
    for (let times = 1; ; times++) {
        const before = SAYS ? new Set(explored(view)) : null;
        try { return await open(lane, view, options); } catch (error) {
            if (!gone.test(error.message) || ended !== null) throw error;
            await lane.leave();
            // What it had gone through was not taken down.
            if (before) for (const one of [...explored(view)]) if (!before.has(one)) explored(view).delete(one);
            if (times === 2) await browser.close().catch(() => {});
            if (times === 3) return { faults: [{ kind: 'broken', what: 'the browser does not live through this page', file: null, at: null }], opened: false, links: [], asked: new Set() };
        }
    }
}

const NOWHERE = new Set(SAYS ? Object.values(await wordsOf()).map(({ states }) => states?.notFound) : []);

/** Opens one view and takes down what came of it. */
async function visit(lane, view, options) {
    const isHeld = (view.state ?? 'ordinary') !== 'ordinary';
    const kept = SAYS ? join(isHeld ? HELD : SAYS, `${fileName(view)}.json`) : null;
    // A page that was only looked at is still to be pressed.
    const isThere = Boolean(flags['go-on']) && kept !== null && existsSync(kept) && !(flags.press && flags['go-on'] !== 'all' && !isHeld && JSON.parse(readFileSync(kept, 'utf8')).look);
    const kind = [view.reader, view.language, view.width, view.page].join(' ');
    const most = !SAYS ? undefined : { ...(view.most ?? (met.has(kind) ? AGAIN : MOST)), ...(flags.presses ? { presses: Number(flags.presses) } : {}) };
    met.add(kind);
    const { faults: found, ...result } = isThere ? JSON.parse(readFileSync(kept, 'utf8')).opening : await lived(lane, { ...view, most }, options);
    const { told: all, asked: paths, ...opening } = result;
    // A page that says there is no such page is told as what it is, and never as the page that was asked for.
    const isNowhere = all && view.name !== 'not-found' && NOWHERE.has(all.heading);
    if (isNowhere) found.push({ kind: 'nowhere', what: 'nothing stands at this address, so nothing was told of its page', file: null, at: null });
    const told = isNowhere ? null : all;
    // What was cut off is taken down by the next run, and whoever goes on has to find nothing of it.
    if (kept && !isThere && (told || (isHeld && opening.opened)) && ended === null) {
        writeFileSync(kept, JSON.stringify({ address: view.address, page: view.page, name: view.name, reader: view.reader, language: view.language, width: view.width, ...(isHeld ? { state: view.state } : {}), from: view.found ?? null, most, ...(flags.press || isHeld ? {} : { look: true }), ...told, opening: { ...opening, asked: [...paths], faults: found } }));
    }
    const { reader, address, page, name, language, width, themes, found: from = null, state = 'ordinary' } = view;
    // An address out of the list of records that no page of this reader's led to: that it is refused
    // is how it should be. Its page is judged for how it says so, and what it leads to is nobody's.
    const isRefused = ({ kind, what }) => kind === 'answer' && /^40[34] /.test(what);
    const isNotTheirs = !owners.has(reader) && from !== null && !/^\/|^the router$|^an address/.test(from) && found.some(isRefused);
    const mine = isNotTheirs ? found.filter((fault) => !isRefused(fault)) : found;
    for (const fault of mine) faults.push({ ...fault, address, page, name, reader, language, width, state });
    views.push({ address, page, name, reader, language, width, themes, state, from, opened: result.opened, led: result.led, heading: result.heading, window: result.window, tall: result.tall, faults: mine.length, ...(isNotTheirs ? { refused: true } : {}) });
    if (state === 'ordinary' && result.opened) asked.push({ reader, name, paths: result.asked });

    return isNotTheirs ? { ...result, links: [] } : result;
}

/** Opens what is in the queue, as many at once as there are workers, and with it what is found on the way. */
async function through(queue, each) {
    let [busy, done] = [0, 0];
    await Promise.all(Array.from({ length: WORKERS }, async () => {
        const lane = new Lane(theBrowser, tokens, marks, { now: NOW, letters: flags.letters ? letters(flags.letters) : null });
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

/**
 * A link as somebody follows it who is reading one company in the legal center: the browser keeps that
 * company from page to page, and the record of another is not looked for in it. Here every page is
 * opened as in a new window, so the address has to say it.
 */
function goingOn(link, from) {
    // The AI Workforce Center keeps the office from page to page in the same way.
    const [office, itsOwn] = [from, link].map((address) => new URL(address, BASE).searchParams.get('office'));
    if (office && !itsOwn && /^\/workforce(\/|\?|$)/.test(link)) return `${link}${link.includes('?') ? '&' : '?'}office=${office}`;
    const [entity, own] = [from, link].map((address) => new URL(address, BASE).searchParams.get('entity'));
    if (!entity || own || !/^\/legal\/(?!entities\/)[^?]*\/\d+/.test(link)) return link;

    return `${link}${link.includes('?') ? '&' : '?'}entity=${entity}`;
}

/** What another run took down for one reader, by the address: in this window where it came to it, and in any other where it did not. */
function likeIn(reader, { language, width }) {
    const isHere = (one) => one.language === language && one.width === width;

    return new Map(LIKE.filter((one) => one.reader === reader).sort((a, b) => isHere(a) - isHere(b)).map((one) => [one.address, one]));
}

/** What took long is begun with, so that nobody waits for one page at the end. */
const longestFirst = (one, other) => (other.seconds ?? 0) - (one.seconds ?? 0);

/** The first window of one reader: every address there is, and every one that the opened pages lead to. */
async function find(reader, wanted = fits) {
    const who = await me(reader);
    if (who === null && reader !== 'guest') stop(`${reader} is not signed in to this database.`);
    if (who?.is_owner === true) owners.add(reader);
    const route = await first(reader);
    // The same records as another run opened, whatever this one would have chosen, and what the router has besides.
    const like = LIKE ? [...likeIn(reader, WINDOWS[0]).values()].sort(longestFirst) : null;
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
        const { links } = view.onlyTheWay ? await lived(lane, view, { finding: true }) : await visit(lane, view, { finding: true });
        for (const link of links) {
            const one = route.take(goingOn(link, view.address), view.address);
            if (one !== null && wanted(one)) queue.push(seen(one));
            if (!view.onlyTheWay) await follow(link, view);
        }
    };

    if (like?.length > 0) {
        const names = new Set(like.map(({ name }) => name));
        queue.push(...like.filter(wanted).map(({ address, page, name, from, most }) => seen({ address, page, name, found: from, most })), ...route.all().filter((one) => wanted(one) && !names.has(one.name)).map(seen));
        await through(queue, visit);

        return who;
    }
    for (const one of route.all()) if (wanted(one)) queue.push(seen(one));
    await through(queue, each);

    // Whatever is still unseen is behind a record: that record's own address and the rest, or the page
    // above it, which is opened for its links alone.
    for (let more = who?.is_owner === true || ONLY !== null; more;) {
        more = false;
        for (const page of router.pages.filter(({ name, path }) => !route.has(name) && wanted({ name, address: path }))) {
            for (const address of deeper(page, route)) {
                const one = route.take(address, 'an address above it');
                if (one) { queue.push(seen(one)); more = true; }
            }
            if (route.has(page.name)) continue;
            const ways = waysTo(page, route).flatMap((way) => [...(ONLY === null ? [] : [way]), ...ofEach(way, route)]);
            for (const way of ways.filter(({ address }) => !looked.has(address))) { looked.add(way.address); queue.push({ ...seen(way), onlyTheWay: true }); more = true; }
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

/** The same page for each company that can be chosen on it. It begins with one of them, and the record may be another's. */
function ofEach(way, route) {
    if (!way.address.startsWith('/legal') || /[?&]entity=/.test(way.address)) return [];
    const companies = new Set(route.all().map(({ address }) => (/[?&]entity=(\d+)/.exec(address) ?? /^\/legal\/entities\/(\d+)/.exec(address))?.[1]).filter(Boolean));

    return [...companies].map((one) => ({ ...way, address: `${way.address}${way.address.includes('?') ? '&' : '?'}entity=${one}` }));
}

async function tour() {
    if (flags.again) {
        const last = JSON.parse(readFileSync(join(OUT, 'faults.json'), 'utf8'));
        const due = last.views.filter((view) => view.faults > 0 && fits(view)).map((view) => ({ ...view, found: view.from }));
        for (const reader of new Set(due.map((view) => view.reader))) if ((await me(reader))?.is_owner === true) owners.add(reader);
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
    await through(WINDOWS.slice(1).flatMap((window) => {
        // How far each page is gone through is what the other run did in the same window.
        const like = new Map(LIKE ? readers.map((reader) => [reader, likeIn(reader, window)]) : []);

        return opened.map((view) => ({ ...again(view), ...window, ...(({ most, seconds }) => ({ most, seconds }))(like.get(view.reader)?.get(view.address) ?? {}) }));
    }).sort(longestFirst), visit);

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

    // A page that waits or was refused is called after that.
    const named = Map.groupBy(views.filter(({ window, state }) => window && state === 'ordinary'), ({ window }) => window);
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
        let more = 8 - known.size;
        for (const page of router.pages.filter((one) => groupOf(one.name) === groupOf(name) && !known.has(one.name) && one.params.length === 0)) {
            if (more <= 0 || (await router.leadsTo(page.path, who)) !== true) continue;
            queue.push({ address: page.path, page: page.name, name: page.name, reader, ...WINDOWS[0] });
            more--;
        }
    }
    await through(queue, async (lane, view) => { const { asked: paths } = await lived(lane, view); asked.push({ reader: view.reader, name: view.name, paths }); });
}

/** Writes what was found, once, and says with a number whether anything was. */
function finish(cut = false) {
    if (ended !== null) return ended; // What fails after a stop by hand fails because of it.
    const groups = write(OUT, { faults, views, cut, corners: CORNERS, minutes: minutes(), command: `node tools/screens/tour.mjs ${process.argv.slice(2).join(' ')}`.trim() });
    console.log(`${views.length} openings of ${new Set(views.filter(({ opened }) => opened).map(({ page }) => page)).size} pages in ${minutes()} minutes. ${groups.length} different faults, seen ${groups.reduce((sum, { found }) => sum + found.length, 0)} times: ${join(OUT, 'faults.md')}`);
    ended = cut ? 2 : Number(groups.length > 0);

    return ended;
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
    if (ended === null) console.error(error);
    code = finish(true);
}
await browser.close().catch(() => {});
stopServer();
process.exit(code);
