/*
 * A screen of this app, opened for real and read as text, with no browser.
 *
 *     const page = await openPage('/legal/other-taxes', {
 *         answers: { '/legal/entities': directory, '/legal/entities/1/other-taxes': taxes },
 *     });
 *     assert.match(page.text(), /Withholding tax/);
 *     await page.click('Try again');
 *
 * The path goes through the app's own routes, guard, stores and request layer. An answer is the
 * body the server would send, or a function of the request that returns one or a `Response`. A
 * request nobody answered fails the test when the page is closed, so a screen cannot pass while
 * it shows an error.
 *
 * Nothing is laid out here. What a screen looks like is still for eyes: tools/screens/README.md.
 */
import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import { registerHooks } from 'node:module';
import { afterEach, mock } from 'node:test';
import { fileURLToPath } from 'node:url';
import { compileScript, parse, version } from 'vue/compiler-sfc';
import { whyClosed, withPages } from './pages.mjs';
import { serverHas } from './server.mjs';

/* ── The day it is ───────────────────────────────────────────────────────────────────── */

/** Every page is opened on this day, so that a test says the same tomorrow. Only the date stands still: what waits a moment still waits. */
mock.timers.enable({ apis: ['Date'], now: Date.parse('2026-12-22T09:00:00Z') });

/* ── What the modules look for as they load ───────────────────────────────────────────── */

const deaf = { addEventListener() {}, removeEventListener() {} };
const storage = () => {
    const held = new Map();

    return {
        getItem: (key) => held.get(key) ?? null,
        setItem: (key, value) => held.set(key, String(value)),
        removeItem: (key) => held.delete(key),
        clear: () => held.clear(),
    };
};

globalThis.sessionStorage = storage();
globalThis.localStorage = storage();
globalThis.location = { pathname: '/', search: '', hash: '', host: 'localhost', protocol: 'http:', origin: 'http://localhost', href: 'http://localhost/' };
globalThis.history = { state: null, length: 1, replaceState() {}, pushState() {} };
globalThis.addEventListener ??= () => {};
globalThis.removeEventListener ??= () => {};
globalThis.scrollTo = () => {};
globalThis.matchMedia = () => ({ matches: false, ...deaf });
globalThis.requestAnimationFrame = (then) => setTimeout(then, 0);
globalThis.cancelAnimationFrame = (handle) => clearTimeout(handle);
globalThis.getComputedStyle = () => ({ getPropertyValue: () => '' });
globalThis.ResizeObserver = class { observe() {} unobserve() {} disconnect() {} };
globalThis.IntersectionObserver = globalThis.ResizeObserver;
globalThis.Document = class {};
globalThis.ShadowRoot = class {};
// What waits a second and more, a message that goes by itself for one, is waited for as long as its test runs, and holds
// nobody up once that test has said all it has to say.
const wait = globalThis.setTimeout, waiting = new Set();
globalThis.setTimeout = (then, after, ...rest) => {
    const timer = wait(then, after, ...rest);
    if (after >= 1000) waiting.add(timer);

    return timer;
};
afterEach(() => {
    for (const timer of waiting) timer.unref?.();
    waiting.clear();
});
// A group whose parts travel to their places asks what a part is. Nothing is laid out here, so nothing travels.
globalThis.Element ??= class {};
globalThis.__PREMIER__ = { apiBase: '/api/v1', locale: 'ar', timezone: 'Asia/Kuwait', demoMode: false };
globalThis.window = globalThis;
// The libraries lay every application they serve here, for a tool of the browser that never comes. Kept, each page that was
// ever opened would stay in memory with all it had drawn: three gigabytes for a test that opens all of them.
globalThis.__VUE_DEVTOOLS_PLUGINS__ = { push() {} };
globalThis.document = {
    ...deaf,
    activeElement: null,
    documentElement: { style: { setProperty() {} }, dataset: {}, setAttribute() {}, removeAttribute() {}, classList: { add() {}, remove() {}, toggle() {} } },
    head: { appendChild() {} },
    body: { appendChild() {}, style: {}, classList: { add() {}, remove() {}, toggle() {} } },
    createElement: () => ({ innerHTML: '', style: {}, content: { firstChild: null }, setAttribute() {}, getContext: () => blankCanvas }),
    querySelector: () => null,
    querySelectorAll: () => [],
    getElementById: () => null,
};

/** A canvas that measures nothing and draws nothing, so that a page with a chart can be opened. */
const blankCanvas = new Proxy({}, {
    get: (drawn, name) => drawn[name] ?? (name === 'measureText' ? () => ({ width: 0 }) : () => blankCanvas),
    set: (drawn, name, value) => { drawn[name] = value; return true; },
});

/* ── A component file, compiled as the build compiles it ──────────────────────────────── */

/** As the build has it: the template within the setup, and pictures by their own names. */
const AS_BUILT = { inlineTemplate: true, templateOptions: { transformAssetUrls: false } };
/** What a component was compiled to is kept under what it was made of, so that three hundred tests do not compile the same button each. */
const KEPT = fileURLToPath(new URL('../../../node_modules/.cache/components/', import.meta.url));
const keptAs = (filename, text) => `${KEPT}${createHash('sha256').update([version, JSON.stringify(AS_BUILT), filename, text].join('\0')).digest('hex')}.mjs`;

registerHooks({
    load(url, context, next) {
        if (!url.endsWith('.vue')) return next(url, context);

        const filename = fileURLToPath(url);
        const text = readFileSync(filename, 'utf8');
        const kept = keptAs(filename, text);
        if (existsSync(kept)) return { format: 'module', source: readFileSync(kept, 'utf8'), shortCircuit: true };

        const { descriptor, errors } = parse(text, { filename });
        if (errors.length > 0) throw errors[0];

        const { content } = compileScript(descriptor, { id: filename, ...AS_BUILT });

        // Written beside and then named, so that a test that runs at the same time never reads half of it.
        mkdirSync(KEPT, { recursive: true });
        writeFileSync(`${kept}.${process.pid}`, content);
        renameSync(`${kept}.${process.pid}`, kept);

        return { format: 'module', source: content, shortCircuit: true };
    },
});

/* ── The page itself, as a tree that is never painted ─────────────────────────────────── */

/** Tags that sit within a line of text; anything else begins a line of its own. */
const INLINE = new Set(['a', 'abbr', 'b', 'bdi', 'bdo', 'code', 'em', 'i', 'kbd', 'mark', 'q', 's', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var']);
const SILENT = new Set(['svg', 'style', 'script', '#comment']);

class Piece {
    constructor(tag, text = '') {
        // `__v_skip` is what `markRaw` sets: a `ref` that holds an element of a browser hands out that very element.
        Object.assign(this, { __v_skip: true, tag, own: text, children: [], parent: null, props: {}, on: {}, style: {}, ...deaf });
        this.classList = { add() {}, remove() {}, contains: () => false };
        this.addEventListener = (name, act) => { (this.heard ??= {})[name] = act; };
    }

    get parentNode() { return this.parent; }
    get parentElement() { return this.parent; }
    get isConnected() { let at = this; while (at.parent) at = at.parent; return at.tag === '#root'; }
    get ownerDocument() { return globalThis.document; }
    get options() { return this.all('option'); }
    get offsetHeight() { return 0; }
    get offsetWidth() { return 0; }
    getRootNode() { return globalThis.document; }
    getContext() { return blankCanvas; }
    getAttribute(name) { return this.props[name] ?? null; }
    setAttribute(name, value) { this.props[name] = value; }
    removeAttribute(name) { delete this.props[name]; }
    getBoundingClientRect() { return { top: 0, left: 0, right: 0, bottom: 0, width: 0, height: 0 }; }
    contains(other) { for (let at = other; at; at = at.parent) if (at === this) return true; return false; }
    focus() { globalThis.document.activeElement = this; }
    blur() { globalThis.document.activeElement = null; }
    scrollIntoView() {}
    showModal() { this.props.open = true; }
    close() { delete this.props.open; }

    /** Every element beneath this one with that tag. */
    all(tag) {
        return this.children.flatMap((child) => [...(child.tag === tag ? [child] : []), ...child.all(tag)]);
    }

    /** The first beneath this one with any of those tags, as in `'a, button'`. No page asks for anything finer. */
    querySelector(tags) {
        return this.querySelectorAll(tags)[0] ?? null;
    }

    querySelectorAll(tags) {
        return tags.split(',').flatMap((tag) => this.all(tag.trim()));
    }

    /** Drawn for the eye alone, or not at all. */
    get isSilent() { return SILENT.has(this.tag) || this.style.display === 'none' || this.props['aria-hidden'] === 'true'; }

    /** Each run of words by itself, as somebody wrote it: links that stand side by side are not one. */
    words() {
        return this.isSilent ? [] : [this.own, ...this.children.flatMap((child) => child.words())].filter((said) => /[\p{L}\p{N}]/u.test(said));
    }

    raw() {
        if (this.isSilent) return '';

        const within = this.own + this.children.map((child) => child.raw()).join('');
        const apart = this.tag === 'bdi' || /(^|\s)num(\s|$)/.test([this.props.class].flat().join(' '));
        const said = apart ? `\u2068${within}\u2069` : within;

        return this.tag === '#text' || INLINE.has(this.tag) ? said : `\n${said}\n`;
    }

    /** What it says, a line to each block of it, without the marks that isolate a figure. */
    text() {
        return this.raw().replace(/[\u2060\u2066-\u2069]/g, '').split('\n')
            .map((line) => line.replace(/\s+/g, ' ').trim()).filter(Boolean).join('\n');
    }
}

/* A sign, a per-cent sign or a currency code beside digits, with nothing to keep it there. */
const LOOSE_FIGURE = /[-+−]\d[\d.,]*|\d[\d.,]*\s?%|\d[\d.,]*\s[A-Z]{3}\b/g;

/**
 * The figures in one line that an Arabic sentence would rearrange. A sentence set apart whole is
 * read like any other: the marks around it keep nothing inside it in order.
 */
function loose(line) {
    const found = [];
    const read = (words) => { if (/[\u0600-\u06ff]/.test(words)) found.push(...words.match(LOOSE_FIGURE) ?? []); };
    let left = line;

    for (let held; (held = /[\u2066-\u2068]([^\u2066-\u2069]*)\u2069/.exec(left));) {
        read(held[1]);
        left = `${left.slice(0, held.index)} ${left.slice(held.index + held[0].length)}`;
    }
    read(left);

    return found;
}

function detach(piece) {
    if (piece.parent) piece.parent.children.splice(piece.parent.children.indexOf(piece), 1);
    piece.parent = null;
}

/** Where a dialog is drawn: at the end of whichever page is open. */
let body = null;
/** The command bar over it, where a page puts its name, its scope and the state of its figures (`frame/InBar.vue`). */
let bar = null;

const surface = {
    createElement: (tag) => new Piece(tag),
    createText: (text) => new Piece('#text', text),
    createComment: (text) => new Piece('#comment', text),
    setText: (piece, text) => { piece.own = text; },
    setElementText: (piece, text) => {
        for (const child of [...piece.children]) detach(child);
        piece.own = text;
    },
    insert(piece, parent, before = null) {
        detach(piece);
        parent.children.splice(before ? parent.children.indexOf(before) : parent.children.length, 0, piece);
        piece.parent = parent;
    },
    remove: detach,
    parentNode: (piece) => piece.parent,
    nextSibling: (piece) => piece.parent?.children[piece.parent.children.indexOf(piece) + 1] ?? null,
    querySelector: (selector) => bar?.[selector] ?? body,
    setScopeId() {},
    insertStaticContent(content, parent, before) {
        const piece = new Piece('div', content.replace(/<[^>]+>/g, ' '));
        surface.insert(piece, parent, before);

        return [piece, piece];
    },
    patchProp(piece, name, before, value) {
        if (/^on[A-Z]/.test(name)) piece.on[name.slice(2).toLowerCase()] = value;
        else if (name === 'style') Object.assign(piece.style, value);
        else if (value === null || value === undefined || (value === false && !name.startsWith('aria-'))) delete piece.props[name];
        else piece.props[name] = value;

        if (name === 'value') Object.assign(piece, { value: value ?? '', _value: value });
        if (name === 'checked') piece.checked = Boolean(value);
    },
};

/* ── Opening one ──────────────────────────────────────────────────────────────────────── */

const reader = (over) => ({
    id: 1,
    name: 'Test reader',
    is_owner: over.permissions === undefined,
    permissions: over.permissions ?? [],
    security: { must_change_password: false, two_factor_enabled: true },
    preferences: { locale: over.locale, reporting_currency: 'KWD' },
    companies: over.companies ?? [{ id: 1, name: 'First Trading' }],
    selected_company_ids: over.selected ?? (over.companies ?? [{ id: 1 }]).map((company) => company.id),
});

/** The answer of a server that is still thinking about it when the page is looked at. */
export const NOT_YET = Symbol('not yet');

/**
 * @param {string} path the address, with its query
 * @param {{answers?: object, otherwise?: Function, locale?: 'ar'|'en', permissions?: string[], companies?: object[], selected?: number[], outside?: object, beside?: object, invented?: RegExp}} options
 *     `otherwise` is the answer to whatever `answers` does not name.
 *     `permissions` makes the reader somebody who holds only those; without it they are the owner.
 *     `selected` says which of the companies are chosen at the top; without it all of them are.
 *     `outside` is the component of a page for somebody with a link and no session, which stands in no
 *     router. What follows the `#` of the path is what opens it
 *     `beside` is a part of the shell that stands next to every page, such as the panel of the assistant
 *     `invented` names the addresses of a page the test made up itself. Every other one has to be the server's
 */
export async function openPage(path, { answers = {}, otherwise, locale = 'en', permissions, companies, selected, outside, beside, invented } = {}) {
    const asked = [];
    const unanswered = [];
    const strangers = [];
    let waiting = 0;

    globalThis.sessionStorage.clear();
    globalThis.localStorage.clear();
    globalThis.location.hash = outside && path.includes('#') ? path.slice(path.indexOf('#')) : '';
    if (!outside) globalThis.sessionStorage.setItem('premier.token', 'a-token');
    globalThis.localStorage.setItem('premier.locale', locale);

    const known = {
        '/auth/me': { user: reader({ permissions, locale, companies, selected }), demo_mode: false, server_time: '2026-12-22T09:00:00Z' },
        // Every register of the legal center asks what it can be narrowed to. Without an answer of
        // its own a test has nothing to choose from, and nothing chosen.
        '/legal/choices/view': { data: { places: [], activities: [] } },
        // What an assistant, a specialist or a decision shows says which AI employees stand behind it.
        // Where a test names none, none does.
        '/workforce/mine/who-works-on': { data: [] },
        ...answers,
    };

    globalThis.fetch = async (address, options = {}) => {
        const url = new URL(address, 'http://localhost');
        const at = url.pathname.replace('/api/v1', '');
        const method = options.method ?? 'GET';
        const sent = options.body instanceof FormData ? Object.fromEntries(options.body) : options.body && JSON.parse(options.body);
        const request = { method, path: at, query: url.searchParams, body: sent ?? null };
        const page = /^\/auth\/pages\/(.+)$/.exec(at)?.[1];
        const closed = page ? whyClosed(page, [known['/auth/me']].map((me) => (typeof me === 'function' ? me() : me))[0].user?.permissions) : null;
        const answer = known[`${method} ${at}`] ?? (method === 'GET' ? known[at] : undefined) ?? (closed && { data: closed }) ?? otherwise;

        asked.push(request);
        if (!serverHas(method, at) && !invented?.test(at)) strangers.push(`${method} ${at}`);
        if (answer === NOT_YET) return new Promise(() => {});
        waiting += 1;
        try {
            if (answer === undefined) {
                unanswered.push(`${method} ${at}`);

                return new Response(JSON.stringify({ message: `No answer for ${method} ${at}` }), { status: 500 });
            }

            const body = typeof answer === 'function' ? await answer(request) : answer;

            // It answered the first company, and is still thinking about the second.
            if (body === NOT_YET) return new Promise(() => {});

            if (body instanceof Response) return body;

            // Which pages somebody has follows from what a test says they may do.
            return new Response(JSON.stringify(at === '/auth/me' ? { ...body, user: withPages(body.user) } : body), { status: 200 });
        } finally {
            waiting -= 1;
        }
    };

    const { createRenderer, h, nextTick, resolveComponent } = await import('vue');
    const { createPinia } = await import('pinia');
    const { createMemoryHistory, createRouter } = await import('vue-router');
    const { i18nPlugin, setLocale } = await import('../i18n/index.js');
    const { permissionGuard, routes } = await import('../router.js');
    const { default: LeaveSheet } = await import('../components/LeaveSheet.vue');
    const { holdWayBack } = await import('../lib/legalTrail.js');
    const { useOwnRights } = await import('../composables/useOwnRights.js');
    const { useFilterStore } = await import('../stores/filters.js');
    const { useUiStore } = await import('../stores/ui.js');

    const faults = [];
    const root = new Piece('#root');
    body = root;
    bar = Object.fromEntries(['name', 'scope', 'state'].map((place) => [`#bar-${place}`, new Piece('div')]));
    for (const place of Object.values(bar)) surface.insert(place, root);
    const router = createRouter({ history: createMemoryHistory(), routes });
    const app = createRenderer(surface).createApp({
        // The shell listens for its reader's rights and asks before something written is lost; what else it draws is no part of a page.
        setup() { if (!outside) useOwnRights(); },
        render: () => [h(outside ?? resolveComponent('router-view')), ...(beside ? [h(beside)] : []), h(LeaveSheet)],
    });
    // Named wherever a store is read from outside the page: a page closed long ago can still have a
    // timer, and whatever ran last is the one a store without a name belongs to.
    const pinia = createPinia();

    app.config.errorHandler = (fault) => faults.push(fault);
    app.config.warnHandler = (message) => faults.push(new Error(message));
    app.use(pinia);
    app.use(i18nPlugin);
    setLocale(locale, true);
    router.beforeEach(permissionGuard);
    router.beforeResolve(holdWayBack(router));

    /** Until every request is answered and what it changed has been drawn. */
    async function settle() {
        for (let quiet = 0; quiet < 3; quiet = waiting > 0 ? 0 : quiet + 1) {
            await new Promise((resolve) => setTimeout(resolve, 0));
            await nextTick();
        }

        if (faults.length > 0) throw faults[0];
    }

    if (outside) {
        (await import('../outside/language.js')).choose(locale);
    } else {
        await router.push(path);
        app.use(router);
    }
    try {
        app.mount(root);
        await settle();
    } catch (fault) {
        // Nobody will close a page that never opened, and it would go on asking.
        app.unmount();
        throw fault;
    }

    /** Its name as it is read out, without the marks that keep a figure or a name where it stands. */
    const named = (piece) => (piece.props['aria-label'] ?? piece.text()).replace(/[\u2060\u2066-\u2069]/g, '').trim();

    /** What can be reached: the whole page, or only the dialog standing in front of it. */
    const within = () => root.all('div').findLast((piece) => String(piece.props['aria-modal']) === 'true') ?? root;

    async function fire(piece, name, detail = {}) {
        const event = {
            type: name, target: piece, currentTarget: piece, button: 0, defaultPrevented: false,
            preventDefault() { this.defaultPrevented = true; }, stopPropagation() { this.stopped = true; }, ...detail,
        };

        for (let at = piece; at && !event.stopped; at = at.parent) {
            event.currentTarget = at;
            for (const act of [at.on[name], at.heard?.[name]].flat().filter(Boolean)) act(event);
        }
        await settle();
    }

    return {
        asked,
        settle,
        fire,
        text: () => root.text(),
        words: () => root.words(),
        all: (tag) => root.all(tag),

        /**
         * The figures an Arabic sentence would rearrange: a sign, a per-cent sign or a currency code
         * beside digits that nothing keeps apart from the words around them. Empty on a sound page.
         */
        driftingFigures: () => root.raw().split('\n').flatMap(loose),

        /** The route the reader is on now, after whatever the guard decided. */
        where: () => router.currentRoute.value,

        /** Follow a link from anywhere, to another page or to the one that stands already. */
        async go(to) {
            await router.push(to);
            await settle();
        },

        /** The companies chosen at the top, which stands outside the page. */
        companies: () => [...useFilterStore(pinia).companies],
        async choose(ids) {
            useFilterStore(pinia).setCompanies(ids);
            await settle();
        },

        /** The country, the activity or the day the legal center is narrowed to, as chosen on another page. */
        async narrow(view) {
            useFilterStore(pinia).setLegalView(view);
            await settle();
        },

        /** Until this holds, for what comes only after a moment's rest, such as what a field offers while one types. */
        async until(holds) {
            for (let turn = 0; turn < 500 && !holds(); turn += 1) await new Promise((resolve) => setTimeout(resolve, 10));
            await settle();
        },

        /** Go to another page without waiting for what is still being answered. */
        async leave(path) {
            await router.push(path);
            for (let turn = 0; turn < 5; turn += 1) await new Promise((resolve) => setTimeout(resolve, 0));
        },

        /** Open the panel of the assistant, which stands `beside` every page. */
        async openPanel(subject) {
            useUiStore(pinia).openAsk(subject);
            await settle();
        },

        /** What has been said in passing, in the corner of the screen. */
        toasts: () => useUiStore(pinia).toasts.map(({ message }) => message),

        /** Press the button or follow the link that says exactly this. A page behind a dialog cannot be reached. */
        async click(label) {
            const found = ['button', 'a', 'summary'].flatMap((tag) => within().all(tag)).find((piece) => named(piece) === label);
            assert.ok(found, `nothing to press says "${label}"`);
            await fire(found, 'click');
        },

        /**
         * Fill in the field whose label begins with this; a choice is named by its value, a tick is
         * true or false. In rows that repeat, `row` counts from nought.
         */
        async fill(label, value, row = 0) {
            // One of a few cards is pressed by what it stands for, under the question above them.
            const cards = within().all('fieldset').find((piece) => piece.all('legend')[0]?.text().trim() === label)?.all('input').filter((one) => one.props.type === 'radio') ?? [];
            if (cards.length > 0) {
                const card = cards.find((one) => String(one.props.value ?? one._value ?? one.value) === String(value));
                assert.ok(card, `"${label}" has no card for "${value}"`);

                return fire(card, 'change');
            }

            const caption = within().all('label').filter((piece) => piece.text().startsWith(label))[row];
            const fields = caption ? ['input', 'select', 'textarea'].flatMap((tag) => caption.all(tag)) : [];
            const every = ['input', 'select', 'textarea'].flatMap((tag) => within().all(tag));
            const field = fields[0]
                // A field without an address of its own says which words name it.
                ?? every.find((piece) => caption?.props.id && piece.props['aria-labelledby'] === caption.props.id)
                ?? every
                    .find((piece) => piece.props['aria-label'] === label || (caption && piece.props.id === caption.props.for));
            assert.ok(field, `there is no field labelled "${label}"`);

            if (field.tag === 'select') field.options.forEach((option) => { option.selected = String(option._value ?? option.props.value) === String(value); });
            if (field.props.type === 'checkbox') field.checked = Boolean(value);
            else Object.assign(field, { value, _value: value });
            await fire(field, 'input');
            await fire(field, 'change');
        },

        close() {
            app.unmount();
            // A word said in passing is still on the clock, and taking it away would make these stores the current ones in the middle of the next page.
            useUiStore(pinia).dismissToast = () => {};
            assert.deepEqual([...new Set(strangers)], [], 'the page asked for something the server does not have');
            assert.deepEqual([...new Set(unanswered)], [], 'the page asked for something the test does not answer');
        },
    };
}
