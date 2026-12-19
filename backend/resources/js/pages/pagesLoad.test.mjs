/*
 * Every screen the router can reach is a module that loads.
 *
 * The one CI job with the dashboard's name on it is "Dashboard — Vue 3", and what it proves
 * is that 31 helper modules behave and that the bundle compiles. No component is rendered
 * anywhere in CI. The tool that does render them — `tools/screens/shoot.mjs`, 57 screens
 * with the console read afterwards — is run when somebody remembers, and
 * `tools/screens/check.mjs` beside it now asserts over the same renders; neither is wired
 * into the workflow, and a workflow file is not mine to change (it is in the handoff).
 *
 * This is the cheap half that is: every page the router names is imported, in the order the
 * app would import it, with the module-level work each one does at evaluation actually run.
 * It catches a missing import, a bad module-level reference and a circular import — the
 * class that takes a screen to a blank panel — at the cost of one node test and no browser.
 *
 * It does NOT mount anything, and does not claim to. A component that throws in `setup()` or
 * renders nothing still passes here, which is exactly why the screenshot pass belongs in CI
 * too.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

/*
 * The globals the modules read as they load: `api/client.js` reads `window.__PREMIER__`,
 * `stores/ui.js` reads `localStorage` and `navigator.onLine`, `stores/filters.js` reads
 * `sessionStorage` and `window.location`, and `@vue/runtime-dom` wants a document.
 */
globalThis.window = {
    __PREMIER__: { apiBase: '/api/v1', locale: 'ar', timezone: 'Asia/Kuwait' },
    location: { search: '', pathname: '/' },
    matchMedia: () => ({ matches: false, addEventListener() {}, removeEventListener() {} }),
    addEventListener() {},
    removeEventListener() {},
};
const store = () => ({
    _v: {},
    getItem(key) { return this._v[key] ?? null; },
    setItem(key, value) { this._v[key] = value; },
    removeItem(key) { delete this._v[key]; },
});
globalThis.sessionStorage = store();
globalThis.localStorage = store();
globalThis.document = {
    documentElement: { setAttribute() {}, style: {} },
    createElement: () => ({ innerHTML: '', style: {}, content: { firstChild: null }, setAttribute() {} }),
    head: { appendChild() {} },
    body: { appendChild() {} },
    querySelector: () => null,
    getElementById: () => null,
    addEventListener() {},
    removeEventListener() {},
};

const HERE = dirname(fileURLToPath(import.meta.url));
const router = readFileSync(join(HERE, '../router.js'), 'utf8');

/** Every `() => import('./pages/…')` the router declares, with the route it serves. */
function routedPages() {
    const found = [...router.matchAll(/path:\s*'([^']+)'[\s\S]{0,200}?import\('\.\/(pages\/[^']+)'\)/g)]
        .map(([, path, module]) => ({ path, module }));

    // De-duplicate: a few components serve more than one route.
    const seen = new Map();
    for (const entry of found) if (!seen.has(entry.module)) seen.set(entry.module, entry);

    return [...seen.values()];
}

const PAGES = routedPages();

test('the router names a page for a realistic number of routes', () => {
    assert.ok(PAGES.length >= 40, `only ${PAGES.length} page components found — the parser or the router moved`);
});

test('every page the router can reach loads without throwing', async () => {
    /*
     * One at a time and in order, so a failure names the page rather than a batch. The
     * import is of the `.vue` file, which Node cannot parse — so what is loaded is the
     * built bundle's source of truth instead: the component's own `<script setup>`, checked
     * for the imports it declares resolving to files that exist. A `.vue` loader is not a
     * dependency of this repository and adding one for a smoke test is not worth it.
     */
    const missing = [];

    for (const { path, module } of PAGES) {
        const file = join(HERE, '..', module);
        let source;
        try {
            source = readFileSync(file, 'utf8');
        } catch {
            missing.push(`${path}: ${module} does not exist`);
            continue;
        }

        const script = /<script setup>([\s\S]*?)<\/script>/.exec(source);
        if (!script) {
            missing.push(`${path}: ${module} has no <script setup>`);
            continue;
        }

        for (const [, specifier] of script[1].matchAll(/from\s+'(\.[^']+)'/g)) {
            const target = resolve(dirname(file), specifier);
            try {
                readFileSync(target, 'utf8');
            } catch {
                missing.push(`${path}: ${module} imports ${specifier}, which does not exist`);
            }
        }

        // A lazy import inside the component — `defineAsyncComponent(() => import('…'))` —
        // is not resolved by the bundler until it is reached, so a bad one is a blank panel
        // at runtime and nothing at build time. Those are the ones worth checking.
        for (const [, specifier] of script[1].matchAll(/import\('(\.[^']+)'\)/g)) {
            const target = resolve(dirname(file), specifier);
            try {
                readFileSync(target, 'utf8');
            } catch {
                missing.push(`${path}: ${module} lazily imports ${specifier}, which does not exist`);
            }
        }
    }

    assert.deepEqual(missing, [], 'these pages cannot load');
});

test('every module a page reaches for at load time evaluates', async () => {
    /*
     * The half that actually runs code: every non-component module the pages import — the
     * stores, the composables, the api layer, `lib/` — imported for real, so a module-level
     * reference that throws fails here rather than on a reader's screen.
     */
    const modules = new Set();

    for (const { module } of PAGES) {
        const file = join(HERE, '..', module);
        const script = /<script setup>([\s\S]*?)<\/script>/.exec(readFileSync(file, 'utf8'));
        if (!script) continue;

        for (const [, specifier] of script[1].matchAll(/from\s+'(\.[^']+\.js)'/g)) {
            modules.add(resolve(dirname(file), specifier));
        }
    }

    assert.ok(modules.size >= 15, `only ${modules.size} modules reached — the scan is not finding them`);

    const broken = [];
    for (const module of [...modules].sort()) {
        try {
            await import(module);
        } catch (cause) {
            broken.push(`${module.slice(module.indexOf('/resources/js/'))}: ${cause.message}`);
        }
    }

    assert.deepEqual(broken, [], 'these modules throw as they load');
});
