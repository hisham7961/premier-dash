/*
 * One page, opened once: by whom, in which language, how wide, and with its answers as they come or held back.
 *
 * The client follows the theme of the device, as it does for whoever has not chosen one, so a page is
 * loaded once and judged in both themes. A width is another opening: some parts decide by it as they appear.
 */
import { join, relative } from 'node:path';
import { BACKEND } from './pages.mjs';
import { judge, unnamed, whereabouts } from './judge.mjs';
import { alike } from './report.mjs';
import { A_NAME, LETTERS, SIGNS } from './signs.mjs';
import { roundIn, tellAll } from './telling.mjs';
import { faultOf, isSaid, READ_IN, textsOf } from './words.mjs';

export const SIZES = { desktop: { width: 1440, height: 1000 }, phone: { width: 390, height: 844 }, narrow: { width: 375, height: 812 }, tablet: { width: 820, height: 1180 } };
export const HELD_IN_A_HAND = new Set(['phone', 'narrow']);
const PATIENCE = 45_000;
/** As the server refuses and as it fails, in `bootstrap/app.php`. */
const ANSWERS = {
    error: { status: 500, json: { error: 'server_error', message: 'Something went wrong on our side.', message_ar: 'حدث خطأ من جهتنا.' } },
    forbidden: { status: 403, json: { error: 'forbidden', message: 'You do not have permission to view this.', message_ar: 'لا تملك صلاحية الاطلاع على هذا.' } },
};
/** What opens something and sends nothing. A button that sends a form is for whoever fills it in. */
const OPENERS = ['summary', '[role="tab"]', 'button:not([type="submit"])'];
const MOST_PRESSES = 40;
/** The answer to a form that asks before what was changed in it is lost. */
const LEAVES = /^(Leave without saving|الخروج دون حفظ)$/;

/** One of the pages that are open at once. It keeps its window while the next is read by the same person in the same language and width. */
export class Lane {
    #key = null;
    #window = null;

    /** @param {object|function} browser a browser, or what hands over the one that lives; @param {object} more `now`, the time it is for whoever looks, and `letters`, which hands over the letters a page asks another server for */
    constructor(browser, tokens, marks, { now = null, letters = null } = {}) {
        this.browser = browser;
        this.tokens = tokens;
        this.marks = marks;
        this.now = now;
        this.letters = letters;
    }

    async page({ reader, language, width }) {
        const key = [reader, language, width].join(' ');
        if (this.#key !== key) {
            await this.leave();
            this.#key = key;
            this.#window = await (typeof this.browser === 'function' ? await this.browser() : this.browser).newContext({ viewport: SIZES[width], locale: language, reducedMotion: 'reduce', deviceScaleFactor: 1, hasTouch: HELD_IN_A_HAND.has(width), acceptDownloads: true });
            await this.#window.addInitScript(whereabouts, this.marks);
            if (this.now) await this.#window.addInitScript(isNow, Date.parse(this.now));
            await this.letters?.(this.#window);
            // Nothing of the page before is remembered: an address is opened as somebody opens one they were sent.
            await this.#window.addInitScript(({ token, chosen }) => {
                try {
                    sessionStorage.clear();
                    localStorage.clear();
                    if (token) sessionStorage.setItem('premier.token', token);
                    localStorage.setItem('premier.locale', chosen);
                    // Whoever never chose sees the theme of the release. One who follows the device sees the one that is asked for.
                    localStorage.setItem('premier.theme', 'system');
                } catch { /* A page of its own, with no storage. */ }
                // Nothing moves: a colour half way to the next theme is no colour of either.
                const still = new CSSStyleSheet();
                still.replaceSync('*, *::before, *::after { transition: none !important; animation: none !important; }');
                document.adoptedStyleSheets = [still];
                globalThis.__kept = 0;
                const write = navigator.clipboard?.writeText;
                if (write) navigator.clipboard.writeText = async () => { globalThis.__kept++; };
                globalThis.print = () => { globalThis.__kept++; };
            }, { token: this.tokens[reader] ?? null, chosen: language });
        }

        return this.#window.newPage();
    }

    async leave() {
        await this.#window?.close().catch(() => {});
        [this.#window, this.#key] = [null, null];
    }
}

/** Runs before a page's own code: its day begins at the time that was said, and goes on from there. */
function isNow(start) {
    const Real = Date;
    const apart = start - Real.now();
    const now = () => Real.now() + apart;
    globalThis.Date = new Proxy(Real, {
        construct: (_, given, as) => Reflect.construct(Real, given.length === 0 ? [now()] : given, as === globalThis.Date ? Real : as),
        apply: () => new Real(now()).toString(),
        get: (of, name) => (name === 'now' ? now : Reflect.get(of, name)),
    });
}

/** Waits until what was asked for has come, nothing on the page says that it is waiting, and nothing moves. */
async function settled(page, pending, { heedful = true, patience = PATIENCE, enough = () => false, still = 5 } = {}) {
    const start = Date.now();
    for (let quiet = 0; Date.now() - start < patience && !enough();) {
        await page.waitForTimeout(70);
        const busy = pending.size > 0 || await page.evaluate((asksThePage) => {
            const app = document.querySelector('#app');
            return document.readyState === 'loading' || (app !== null && app.childElementCount === 0)
                || (asksThePage && [...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()))
                || document.getAnimations().some((one) => one.playState === 'running' && one.effect?.getComputedTiming().iterations !== Infinity);
        }, heedful).catch(() => true);
        quiet = busy ? 0 : quiet + 1;
        if (quiet >= still) return true;
    }

    return false;
}

/** Asks for the light or the dark ground, and waits until the page stands on it: before that its colours are those of the other. */
async function ground(page, theme) {
    await page.emulateMedia({ colorScheme: theme });
    await page.waitForFunction((wanted) => (document.documentElement.getAttribute('data-theme') ?? wanted) === wanted, theme, { polling: 30, timeout: 2000 }).catch(() => {});
}

const place = (url) => { const { pathname, search } = new URL(url); return `${pathname}${decodeURIComponent(search).slice(0, 90)}`; };

/** Why the server failed, as it says while the application is not in production. */
export function failure({ debug } = {}) {
    if (!debug) return null;
    const [, file, line] = /^(.*):(\d+)$/.exec(debug.at ?? '') ?? [];
    const own = file?.startsWith(`${BACKEND}/app/`) ? relative(join(BACKEND, '..'), file) : null;

    return { what: `${debug.exception?.split('\\').at(-1)}: ${debug.message}`.replace(/\s+/g, ' ').slice(0, 260) + (own ? ` (line ${line})` : ''), file: own };
}

/**
 * @param {object} world `{ base, tokens, router, pages, fileOf, book, press, pictures, frameOf, says }`; with `says` a page is
 *   taken down whole (`telling.mjs`) and `says.judged` tells whether it is judged besides
 * @returns {function} opens one view and hands back what was found
 */
export function opener({ base, tokens, router, pages, fileOf, book, press, pictures, frameOf, says = null }) {
    const isApi = (url) => url.startsWith(`${base}/api/`);
    /** Whose menus and bars were pressed already: they are the same round every page. */
    const framed = new Set();

    return async function open(lane, view, { finding = false } = {}) {
        const { reader, address, name, language, width, themes, state = 'ordinary' } = view;
        const page = await lane.page(view);
        const of = pages.get(name);
        const [pending, answers, bodies, asked] = [new Set(), new Map(), [], new Set()];
        const [faults, links] = [[], []];
        let [closing, wrote, pressed] = [false, false, null];
        /** What was asked for and is held back. */
        const held = new Set();
        /** Every request, as it left, for whoever takes the page down. */
        const requests = [];
        const note = (kind, what, { file = null, at = null, theme = null } = {}) => faults.push({ kind, what, file: file ?? of?.file ?? null, at, theme, ...(pressed ? { pressed } : {}) });
        const ours = (path) => state === 'ordinary' || frameOf(reader, name).has(path);

        // A form that somebody added a row to asks whether it may be thrown away. Whoever says yes is let go.
        page.on('dialog', (question) => question.accept().catch(() => {}));
        page.on('console', (message) => { if (message.type() === 'error' && !/Failed to load resource|net::ERR_/.test(message.text())) note('broken', `the console says: ${message.text().slice(0, 300)}`); });
        page.on('pageerror', (error) => note('broken', `${error.name}: ${error.message.slice(0, 300)}`));
        page.on('request', (request) => {
            if (!request.url().startsWith(base)) return;
            const { pathname } = new URL(request.url());
            if (isApi(request.url())) asked.add(pathname);
            if (says && isApi(request.url())) requests.push({ method: request.method(), url: request.url(), body: request.postData() });
            if (!isApi(request.url()) || state !== 'loading' || ours(pathname)) pending.add(request);
        });
        page.on('requestfinished', (request) => pending.delete(request));
        page.on('requestfailed', (request) => {
            pending.delete(request);
            const why = request.failure()?.errorText;
            if (!closing && request.url().startsWith(base) && ours(new URL(request.url()).pathname) && why !== 'net::ERR_ABORTED') note('answer', `${request.method()} ${place(request.url())} did not arrive: ${why}`);
        });
        page.on('response', (response) => {
            const url = response.url();
            if (!url.startsWith(base) || (response.status() >= 400 && !ours(new URL(url).pathname))) return;
            const said = `${response.status()} ${response.request().method()} ${place(url)}`;
            if (!isApi(url)) { if (response.status() >= 400) note('answer', said); return; }
            const during = pressed;
            bodies.push(response.json().catch(() => null).then((body) => {
                if (response.status() < 400) { answers.set(url, body); return; }
                const why = failure(body ?? {});
                faults.push({ kind: 'answer', what: `${said}: ${why?.what ?? String(body?.message ?? '').slice(0, 160)}`, file: why?.file ?? (response.status() >= 500 ? fileOf(new URL(url).pathname) : null) ?? of?.file ?? null, at: null, theme: null, ...(during ? { pressed: during } : {}) });
            }));
        });
        page.on('download', (download) => download.cancel().catch(() => {}));
        page.on('popup', (other) => other.close().catch(() => {}));

        if (state !== 'ordinary') {
            await page.route((url) => isApi(url.href), (route) => {
                if (ours(new URL(route.request().url()).pathname) || route.request().method() !== 'GET') return route.continue();
                held.add(new URL(route.request().url()).pathname.replace('/api/v1', ''));
                if (state === 'loading') return undefined; // It is on its way for as long as the page is looked at.
                return state === 'offline' ? route.abort('internetdisconnected') : route.fulfill(ANSWERS[state]);
            });
        }

        const arrive = async () => {
            const link = name.startsWith('outside.') ? tokens.links?.[name.slice(8)] ?? '' : '';
            await page.emulateMedia({ colorScheme: themes[0] });
            await page.goto(base + address + link, { waitUntil: 'commit', timeout: PATIENCE });
            // What the page before it was still asking for is asked by nobody now, and nothing says that it ended.
            pending.clear();
            const came = await settled(page, pending, { heedful: state !== 'loading' });
            // The part of the application a page is written in comes by itself, and a page without its name has not come yet.
            const named = () => [...document.querySelectorAll('h1')].some((one) => one.checkVisibility({ opacityProperty: true, visibilityProperty: true }));
            if (came && state === 'ordinary' && !await page.evaluate(named).catch(() => true)) {
                await page.waitForFunction(named, null, { timeout: 20_000 }).catch(() => {});
                await settled(page, pending, { patience: 15_000 });
            }
            await Promise.allSettled(bodies);

            return came;
        };

        /**
         * Comes to the page anew without loading the application once more: by its own router, over an address it does not
         * have. False where that is not possible; whoever asks looks whether the page is as it was.
         */
        const comeAgain = async () => {
            const went = await page.evaluate(async (to) => {
                const router = document.querySelector('#app')?.__vue_app__?.config.globalProperties.$router;
                if (!router) return false;
                // Whoever waits for a request that was caught would wait for ever.
                const inTime = (going) => Promise.race([going.then(() => true), new Promise((late) => { setTimeout(late, 3000, false); })]);
                return await inTime(router.push('/no-such-page')) && location.pathname === '/no-such-page' && inTime(router.push(to));
            }, address).catch(() => false);
            if (went) { await settled(page, pending, { patience: 12_000, still: 3 }); await Promise.allSettled(bodies); }

            return went;
        };
        /** What can be pressed where no page is: that stands round every page. */
        const alone = async () => {
            const went = await page.evaluate(async () => {
                const router = document.querySelector('#app')?.__vue_app__?.config.globalProperties.$router;
                await Promise.race([router?.push('/no-such-page'), new Promise((late) => { setTimeout(late, 3000); })]);
                return location.pathname === '/no-such-page';
            }).catch(() => false);
            if (!went) return [];
            await settled(page, pending, { patience: 12_000, still: 3 });

            return roundIn(page);
        };

        /** Judges what is on the page now, in each theme, and hands back what the page says of itself. */
        const look = async () => {
            const texts = textsOf([...answers].map(([url, body]) => [new URL(url).pathname.replace('/api/v1', ''), body]));
            let first = null;
            for (const theme of themes) {
                if (themes.length > 1) {
                    await ground(page, theme);
                    await settled(page, pending, { heedful: false, patience: 2000 });
                }
                const seen = await page.evaluate(judge, { locale: language, theme, phone: HELD_IN_A_HAND.has(width), signs: SIGNS, aName: A_NAME, letters: LETTERS });
                for (const fault of seen.faults) {
                    const ofTheme = ['contrast', 'theme'].includes(fault.kind);
                    // What looks like a key and came with an answer is the server's code, and no word that is missing here.
                    if (first === null || ofTheme) note(...(fault.said && isSaid(fault.said, texts) ? ['code', fault.what.replace(/^[^:]*/, 'a code where a person reads')] : [fault.kind, fault.what]), { ...fault, theme: ofTheme ? theme : null });
                }
                if (pictures) await page.screenshot({ path: pictures({ ...view, theme, pressed }), type: 'jpeg', quality: 70, fullPage: true }).catch(() => {});
                first ??= seen;
            }
            if (state === 'ordinary') {
                for (const run of READ_IN.test(pressed ?? '') ? [] : first.other) { const fault = faultOf(run, first.spoken, texts, book); if (fault) note(fault.kind, fault.what, { file: fault.file ?? run.file, at: fault.at ?? run.at }); }
                for (const fault of await unnamed(page)) note(fault.kind, fault.what, fault);
                for (const { state: said, words, file, at } of first.said) if (['error', 'offline'].includes(said)) note('state', `the page says that something went wrong: "${words}"`, { file, at });
            }

            return first;
        };

        const result = { opened: false, judged: false, led: null, links, heading: null, window: null, tall: null, asked, faults };
        try {
            const came = await arrive();
            const at = await page.evaluate(() => location.pathname + location.search);
            result.led = router.placeOf(at)?.name ?? name;
            result.opened = of?.path === new URL(at, base).pathname || result.led === name;
            if (!came) note('waits', `the page was still waiting after ${PATIENCE / 1000} seconds${pending.size > 0 ? ` for ${[...pending].map((one) => place(one.url())).join(', ')}` : ''}`);

            if (says && state === 'ordinary') result.told = await tell(came);
            if (says && (state === 'ordinary' ? result.opened && !says.judged : true)) {
                if (state !== 'ordinary' && result.opened && held.size > 0) { result.judged = true; await shot([]); }
                if (result.told) { links.push(...result.told.things.filter(({ kind, to }) => kind === 'link' && to.startsWith('/')).map(({ to }) => to), ...result.told.presses.flatMap(({ to, things }) => [to, ...things.map((one) => one.to)]).filter((to) => to?.startsWith('/'))); [result.heading, result.window] = [result.told.heading, result.told.window]; }
                if (finding && result.told) links.push(...await fromARow(page, arrive));
            } else if (result.opened && (state === 'ordinary' || held.size > 0)) {
                if (says) await arrive();
                const seen = await look();
                [result.judged, result.heading, result.window, result.tall] = [true, seen.heading, seen.window, seen.tall];
                links.push(...seen.links);
                if (state !== 'ordinary') heldBack(state, seen, note, held);
                if (press && state === 'ordinary') await pressAll();
                if (finding && seen.rows > 0) links.push(...await fromARow(page, pressed ? arrive : null));
            }
        } catch (error) {
            note('closed', `did not open: ${error.message.split('\n')[0].slice(0, 200)}`);
        }
        closing = true;
        await page.close().catch(() => {});

        return result;

        /** Keeps a picture of the page as it stands, in each theme. */
        async function shot(path) {
            if (!pictures) return;
            for (const theme of themes) {
                if (themes.length > 1) { await ground(page, theme); await page.waitForTimeout(60); }
                await page.screenshot({ path: pictures({ ...view, theme, path }), type: 'jpeg', quality: 72, fullPage: true }).catch(() => {});
            }
        }

        /** Takes the page down whole. What would write is caught here and goes nowhere. */
        async function tell(came) {
            await page.setExtraHTTPHeaders({ 'x-only-read': 'yes' });
            await page.route((url) => isApi(url.href), (route) => {
                if (route.request().method() === 'GET' || /\/query$/.test(new URL(route.request().url()).pathname)) return route.continue();
                wrote = route.request().method();
                pending.delete(route.request());
                return undefined;
            });

            return {
                came,
                ...await tellAll({
                    page, arrive, comeAgain: name.startsWith('outside.') || reader === 'guest' ? async () => false : comeAgain, alone, requests, press, shot, most: view.most, explored: says.explored(view),
                    settle: () => settled(page, pending, { patience: 12_000, still: 3, enough: () => wrote !== false }).then(() => Promise.allSettled(bodies)),
                    stand: () => page.evaluate(() => ({
                        path: location.pathname, url: location.pathname + location.search, look: `${document.documentElement.lang} ${document.documentElement.dataset.theme}`,
                        dialogs: [...document.querySelectorAll('[role="dialog"], [role="alertdialog"]')].filter((el) => el.checkVisibility()).length,
                    })),
                    isWriting: () => { const is = wrote; wrote = false; return is; },
                    dress: says.dress ? async () => { const found = []; for (const theme of themes) { await ground(page, theme); await settled(page, pending, { heedful: false, patience: 1500 }); found.push(...await says.dress(page, { theme, width })); } return found; } : null,
                    // What stands round every page is pressed on the first page alone.
                    within: name === 'dashboard' || name.startsWith('outside.') || reader === 'guest' || (says.round && isFirstOf(says.explored(view))) ? 'body' : 'main',
                }),
            };
        }

        /** Whether nobody pressed yet what stands round every page: a part of the application walked alone has no start page to do it on. */
        function isFirstOf(explored) { if (explored.has('round')) return false; explored.add('round'); return true; }

        /** Presses, one after the other, what opens something, and judges what came. No request that writes leaves the browser. */
        async function pressAll() {
            const known = new Set(faults.map(alike));
            const tried = new Map();
            // What opened each form that lies over the page, by its place. One that came with the address has none.
            const opened = [];
            // Which of them hold what a press in them has changed, by the same places.
            const changed = new Set();
            const beginAnew = async () => { opened.length = 0; changed.clear(); await arrive(); };
            const frame = [reader, ...(says ? [language] : []), width].join(' ');
            const within = framed.has(frame) || name.startsWith('outside.') ? ['main', '[role="dialog"]'] : ['body'];
            framed.add(frame);
            const openers = within.flatMap((part) => OPENERS.map((one) => `${part} ${one}`)).join(', ');
            await page.route((url) => isApi(url.href), (route) => {
                if (route.request().method() === 'GET') return route.continue();
                wrote = route.request().method();
                pending.delete(route.request());
                return undefined;
            });

            /** Marks what is pressed next, or once more what was marked before, and hands back its name. */
            const mark = (again = null) => page.evaluate(({ openers, before, again }) => {
                const dialog = [...document.querySelectorAll('[role="dialog"]')].filter((el) => el.checkVisibility()).at(-1);
                const called = new Map();
                // What stands there for whoever hears the page alone is pressed by no hand.
                const isHeard = (el) => el !== null && el !== document.body && (/^inset\((?:50|100)%/.test(getComputedStyle(el).clipPath) || isHeard(el.parentElement));
                for (const el of document.querySelectorAll(openers)) {
                    if (!el.checkVisibility() || isHeard(el) || el.matches(':disabled, [aria-disabled="true"], [aria-selected="true"], details[open] > summary') || (dialog && !dialog.contains(el))) continue;
                    const words = (el.getAttribute('aria-label') || el.textContent).replace(/\s+/g, ' ').trim().slice(0, 60);
                    const key = `${el.tagName} ${words}`;
                    called.set(key, (called.get(key) ?? 0) + 1);
                    // Of the same button on every row, the first two say what there is to say.
                    if (again ? again.key !== key || again.time !== called.get(key) : called.get(key) > 2 || called.get(key) <= (before[key] ?? 0)) continue;
                    el.setAttribute('data-press', '');
                    // The language that is on, pressed once more, stays on: so does each choice of a few of which one is always taken.
                    return { key, words, time: called.get(key), stays: el.matches('[role="group"] [aria-pressed="true"], [role="radio"][aria-checked="true"]') };
                }
                return null;
            }, { openers, before: Object.fromEntries(tried), again });
            /** Presses what is marked, and hands back what lies over it where it cannot be pressed. */
            const click = async () => {
                const failed = await page.locator('[data-press]').first().click({ timeout: 4000 }).catch(({ message }) => message);
                await page.evaluate(() => document.querySelector('[data-press]')?.removeAttribute('data-press')).catch(() => {});

                return /<([^>]+)>.*intercepts pointer events/.exec(failed ?? '')?.[1] ?? null;
            };
            /** Closes, by its own button, what stands beside the page and keeps no place there. False where nothing does. */
            const shutBeside = () => page.evaluate(() => {
                const beside = [...document.querySelectorAll('aside')].filter((el) => el.checkVisibility() && getComputedStyle(el).position === 'fixed');
                const shut = beside.flatMap((el) => [...el.querySelectorAll('button[aria-label]')]).find((el) => /^(Close|إغلاق)$/.test(el.getAttribute('aria-label')));
                shut?.click();

                return Boolean(shut);
            }).catch(() => false);

            for (let count = 0; count < MOST_PRESSES; count++) {
                const next = await mark();
                if (next === null) {
                    if (!await closeDialog(opened, changed)) break;
                    continue;
                }

                tried.set(next.key, (tried.get(next.key) ?? 0) + 1);
                [pressed, wrote] = [next.words || 'a button without a name', false];
                const sofar = faults.length;
                let before = await stand(page);
                let askedBefore = asked.size;
                let over = await click();
                // What an earlier press opened beside the page lies over it until it is closed: whoever wants what is beneath closes it.
                if (over && before.dialogs === 0 && await shutBeside() && await mark(next)) [before, askedBefore, over] = [await stand(page), asked.size, await click()];
                if (over && before.dialogs === 0) {
                    // What an earlier press opened may lie over the page. Whoever comes to it anew has nothing in the way.
                    await beginAnew();
                    if (await mark(next)) [before, askedBefore, over] = [await stand(page), asked.size, await click()];
                }
                if (over) note('hand', `"${pressed}" cannot be pressed: <${over.slice(0, 90)}> lies over it`);
                await settled(page, pending, { patience: 15_000, enough: () => wrote !== false });
                await Promise.allSettled(bodies);
                const after = await stand(page);

                if (wrote || after.url !== before.url || after.look !== before.look) {
                    // A cancel ends what was begun a moment ago, and nothing that stood before it.
                    if (wrote === 'DELETE' && before.dialogs === 0 && !/^(Cancel|إلغاء)$/.test(pressed)) note('state', `"${pressed}" deletes at one press, and asks nobody first`);
                    if (!wrote && after.url !== before.url) links.push(after.url);
                    if (new URL(after.url, base).pathname !== new URL(before.url, base).pathname || wrote || after.look !== before.look) { await beginAnew(); continue; }
                } else if (!over && after.page === before.page && after.kept === before.kept && asked.size === askedBefore && after.focus === before.focus) {
                    if (!next.stays) note('dead', `a button that does nothing when it is pressed: "${pressed}"`);
                    continue;
                }
                if (after.dialogs > before.dialogs) {
                    opened[after.dialogs - 1] = pressed;
                    changed.delete(after.dialogs - 1);
                    await walkRound(after);
                } else if (after.dialogs === before.dialogs && after.page !== before.page) {
                    changed.add(after.dialogs - 1);
                }
                await look();
                // What was so before the press was said before it.
                const fresh = faults.splice(sofar).filter((fault) => !known.has(alike(fault)));
                for (const fault of fresh) known.add(alike(fault));
                faults.push(...fresh);
            }
            pressed = 'the last';
        }

        /** A form that lies over the page has the keyboard, and keeps it until it is closed. */
        async function walkRound({ inside, whose }) {
            if (!inside) { note('keyboard', `"${pressed}" opens a form, and the keyboard stays behind it`, whose); return; }
            const isWalked = await page.evaluate((openers) => {
                const dialog = [...document.querySelectorAll('[aria-modal="true"]')].filter((el) => el.checkVisibility()).at(-1);
                [...dialog?.querySelectorAll(openers) ?? []].find((el) => el.checkVisibility() && !el.matches(':disabled'))?.focus();
                return Boolean(dialog?.contains(document.activeElement));
            }, 'a[href], button, input, select, textarea, summary, [tabindex="0"]');
            if (!isWalked) return;
            await page.keyboard.press('Shift+Tab');
            if (!(await stand(page)).inside) note('keyboard', `the keyboard walks out of the form that "${pressed}" opens, to the page beneath it`, whose);
        }

        /** Closes the form that is open, as a keyboard does. False where none is. */
        async function closeDialog(opened, changed) {
            const { dialogs, whose } = await stand(page);
            if (dialogs === 0) { opened.length = 0; changed.clear(); return false; }
            const by = opened[dialogs - 1] ?? null;
            opened.length = dialogs - 1;
            await page.keyboard.press('Escape');
            await settled(page, pending, { heedful: false, patience: 3000 });
            let after = await stand(page);
            // A form in which something was changed asks before that is lost. Nobody asks over one that was only looked at.
            if (after.dialogs > dialogs && changed.has(dialogs - 1) && await page.getByRole('button', { name: LEAVES }).click({ timeout: 2000 }).then(() => true, () => false)) {
                await settled(page, pending, { heedful: false, patience: 3000 });
                after = await stand(page);
            }
            changed.delete(dialogs - 1);
            if (after.dialogs >= dialogs) {
                note('keyboard', `the form that ${by === null ? 'the page begins with' : `"${by}" opens`} does not close by Escape`, whose);
                opened.length = 0;
                changed.clear();
                await arrive();
            } else if (after.focus < 0 && by !== null) {
                note('keyboard', `whoever closes the form that "${by}" opens is put back at the top of the page`, whose);
            }

            return true;
        }
    };
}

/** How the page stands, to tell whether a press did anything. */
const stand = (page) => page.evaluate(() => {
    const dialogs = [...document.querySelectorAll('[role="dialog"], [role="alertdialog"]')].filter((el) => el.checkVisibility());
    const dialog = dialogs.at(-1);

    return {
        url: location.pathname + location.search,
        look: `${document.documentElement.lang} ${document.documentElement.dataset.theme}`,
        page: document.body.innerHTML.replaceAll(' data-press=""', ''),
        kept: globalThis.__kept ?? 0,
        focus: document.activeElement === document.body ? -1 : [...document.querySelectorAll('*')].indexOf(document.activeElement),
        dialogs: dialogs.length,
        inside: dialog?.contains(document.activeElement) ?? false,
        whose: dialog ? globalThis.__whereOf(dialog) : {},
    };
});

/** What a page has to say while its answers are held back, and what it may not. */
export function heldBack(state, seen, note, held) {
    const said = seen.said.map((one) => one.state);
    const of = `: ${[...held].join(', ')}`;
    for (const { state: one, words, file, at } of seen.said) {
        if (one === 'empty') note('state', `${state === 'loading' ? 'says that there is nothing while the answer is on its way' : `says that there is nothing where the answer did not come (${state})`}: "${words}"${of}`, { file, at });
    }
    if (state === 'loading') {
        if (!seen.waits && said.length === 0) note('state', `says nothing of an answer that is on its way${of}`);
        return;
    }
    if (!said.some((one) => ['error', 'forbidden', 'offline', 'unknown', 'off'].includes(one))) note('state', `does not say that the answer did not come (${state})${of}`);
    if (seen.waits) note('state', `goes on waiting for an answer that did not come (${state})${of}`);
}

/** Where a row leads that opens by a press and is no link. */
async function fromARow(page, arrive) {
    await arrive?.();
    const before = page.url();
    await page.locator('tr.tr--link').first().click({ timeout: 3000 }).catch(() => {});
    await page.waitForURL((url) => url.href !== before, { timeout: 3000 }).catch(() => {});
    const { pathname, search } = new URL(page.url());

    return page.url() === before ? [] : [pathname + search];
}
