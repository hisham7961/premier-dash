/*
 * The navigation guard, and the permission each route declares.
 *
 * `meta.permission` was configuration that nothing read: 52 route records declared a
 * requirement, the guard checked `meta.guest`, `isAuthenticated` and `mustChangePassword` and
 * nothing else, and a reader without the permission was handed a fully drawn page that could
 * only 403 — `/exports` going as far as offering a New export form they could not submit. The
 * server was never in doubt, and still is not: `EnsurePermission` refuses every one of these
 * endpoints and that is where the decision lives. What was wrong was the interface, and the
 * two documents that describe a router gate as if it existed.
 *
 * Three properties, asserted over the real table so that a route added tomorrow is covered by
 * having been added:
 *
 *  1. A route whose requirement the reader lacks does not resolve to that route.
 *  2. A route whose requirement the reader holds does.
 *  3. Every key declared is a key the server's catalogue actually defines — a requirement
 *     spelled `admin.manage_user` would be a gate that refuses everyone, silently.
 *
 * And one that is the reason the keys are a list rather than a string: `/admin/*` is gated
 * twice on the server, `admin.view` to reach the section at all and then the specific
 * permission, so a route that declares only the second is declaring less than the server asks
 * and a reader holding only the second would still meet a 403.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';

/*
 * `createWebHistory()` reads `window.location` and `window.history` at module scope, so the
 * route table cannot be imported without them. Nothing here navigates — the guard is called
 * directly with the navigation vue-router would hand it — so an address bar that stays at `/`
 * and a history that remembers nothing are enough.
 */
globalThis.window = {
    location: { pathname: '/', search: '', hash: '', host: 'localhost', protocol: 'http:' },
    history: { state: null, length: 1, replaceState: () => {}, pushState: () => {} },
    addEventListener: () => {},
    removeEventListener: () => {},
};
globalThis.location = globalThis.window.location;
globalThis.history = globalThis.window.history;
globalThis.addEventListener = () => {};
globalThis.sessionStorage = {
    _v: {},
    getItem(key) { return this._v[key] ?? null; },
    setItem(key, value) { this._v[key] = value; },
    removeItem(key) { delete this._v[key]; },
};
globalThis.document = {
    documentElement: {},
    createElement: () => ({ innerHTML: '', content: { firstChild: null } }),
    addEventListener: () => {},
    removeEventListener: () => {},
    querySelector: () => null,
};

const { createApp } = await import('vue');
const { createPinia, setActivePinia } = await import('pinia');
const { createMemoryHistory, createRouter } = await import('vue-router');
const { routes: table, permissionGuard, placeAfter, requirementsOf } = await import('./router.js');

/** Every record in the table, a section's own pages included. */
const routes = table.flatMap((route) => [route, ...(route.children ?? [])]);
const { useAuthStore } = await import('./stores/auth.js');
const { useFilterStore } = await import('./stores/filters.js');

/** A signed-in reader holding exactly these permissions, and nothing else. */
function reader(permissions) {
    const pinia = createPinia();
    createApp({}).use(pinia);
    setActivePinia(pinia);

    const auth = useAuthStore();
    auth.user = {
        id: 4,
        is_owner: false,
        permissions: [...permissions],
        security: { must_change_password: false },
    };
    auth.status = 'authenticated';

    return auth;
}

/** Every route that declares a requirement, as `{ name, required }`. */
function gatedRoutes() {
    return routes
        .map((route) => ({ name: route.name, required: requirementsOf(route.meta) }))
        .filter((route) => route.required.length > 0);
}

/** What the guard was asked about, in the shape vue-router hands it over. */
function navigation(route) {
    return { name: route.name, fullPath: `/${route.name}`, meta: route.meta ?? {} };
}

test('every gated route refuses a reader who holds none of its permissions', async () => {
    reader([]);

    const reached = [];

    for (const route of routes) {
        if (requirementsOf(route.meta).length === 0) continue;

        const verdict = await permissionGuard(navigation(route));
        if (verdict === true) reached.push(route.name);
    }

    assert.deepEqual(reached, [], 'these routes drew a page the reader cannot use');
});

test('a reader is sent to the forbidden page, not to a page pretending to be missing', async () => {
    reader([]);

    const sales = routes.find((route) => route.name === 'sales');
    const verdict = await permissionGuard(navigation(sales));

    assert.deepEqual(verdict, { name: 'forbidden', query: { next: '/sales' } });
});

test('somebody whose role has no dashboard starts on a page that is theirs', async () => {
    const start = navigation(routes.find((route) => route.name === 'dashboard'));
    const from = async (...permissions) => {
        reader(permissions);

        return permissionGuard({ ...start, fullPath: '/' });
    };

    assert.deepEqual(await from('legal.view', 'products.view', 'sales.view'), { name: 'legal.overview' }, 'an adviser was let in for the legal center');
    assert.deepEqual(await from('sales.view'), { name: 'sales' });
    assert.deepEqual(await from('admin.view'), { name: 'forbidden', query: { next: '/' } }, 'a section is not one of its pages');
    assert.deepEqual(await from(), { name: 'forbidden', query: { next: '/' } });
    assert.equal(await from('dashboard.view', 'legal.view'), true);

    // Every page it may choose opens for the person it is chosen for, so that nobody is sent round in a circle.
    for (const { name, required } of gatedRoutes()) {
        const chosen = await from(...required);
        if (chosen === true || chosen.name === 'forbidden') continue;
        assert.equal(await permissionGuard(navigation(routes.find((route) => route.name === chosen.name))), true, `${name} leads to ${chosen.name}`);
    }
});

test('a reader reaches every route whose permissions they do hold', async () => {
    const held = ['sales.view', 'sales.view_customers'];
    reader(held);

    const expected = gatedRoutes()
        .filter((route) => route.required.every((key) => held.includes(key)))
        .map((route) => route.name);

    assert.ok(expected.length > 0, 'the fixture must hold something, or this asserts nothing');

    for (const name of expected) {
        const route = routes.find((candidate) => candidate.name === name);
        assert.equal(await permissionGuard(navigation(route)), true, `${name} was refused`);
    }
});

test('the owner reaches every gated route, holding no permission key at all', async () => {
    /*
     * `is_owner` short-circuits the permission list on both sides — `User::permissionKeys()`
     * on the server and `can()` here — so the owner's own permissions array is empty and a
     * guard that read the list rather than asking `can()` would lock the owner out of their
     * own platform. The guest and password routes are excluded because they answer for the
     * session rather than for a permission, and both redirect a signed-in reader by design.
     */
    const auth = reader([]);
    auth.user = { ...auth.user, is_owner: true, permissions: [] };

    for (const route of routes) {
        if (requirementsOf(route.meta).length === 0) continue;

        assert.equal(
            await permissionGuard(navigation(route)),
            true,
            `the owner was refused ${route.name}`,
        );
    }
});

test('every admin route declares the section permission the server gates it on', () => {
    const missing = routes
        .filter((route) => String(route.path).startsWith('/admin/'))
        /*
         * A redirect is not a page: it has no component, renders nothing, and the guard
         * evaluates the requirement of wherever it sends the reader. Declaring `admin.view` on
         * `/admin/tax` after V4 §3 moved that screen into the Legal Center would be declaring a
         * gate for a path that gates nothing — and would say the destination needs
         * administration access when it is the destination's own row that decides.
         *
         * The exclusion is only safe because the next test holds every redirect's destination
         * to this same table; without that, a row could escape gating by becoming a redirect.
         */
        .filter((route) => route.redirect === undefined)
        .filter((route) => !requirementsOf(route.meta).includes('admin.view'))
        .map((route) => route.name);

    assert.deepEqual(missing, [], 'these admin routes declare less than the server requires');
});

test('every redirect lands on a route that exists and declares its own requirement', () => {
    /*
     * V4 §3 migrates deep links with compatibility redirects, and a redirect is the one row in
     * this table with nothing of its own to gate. That is fine exactly as long as it points at
     * a row that has something — a redirect to a name nobody defined is a dead bookmark, and
     * one to an ungated page is a way around the guard that reads like a convenience.
     *
     * §3 is explicit that "a direct route must revalidate permissions; saved URLs do not grant
     * access", and a saved `/admin/tax` is exactly such a URL.
     */
    const byName = new Map(routes.filter((route) => route.name).map((route) => [route.name, route]));
    const problems = [];

    for (const route of routes.filter((r) => r.redirect !== undefined)) {
        const target = typeof route.redirect === 'string' ? null : route.redirect?.name ?? null;

        if (target === null) {
            problems.push(`${route.path} redirects to something this test cannot resolve`);
            continue;
        }

        const destination = byName.get(target);

        if (destination === undefined) {
            problems.push(`${route.path} redirects to '${target}', which is not in the table`);
            continue;
        }

        if (requirementsOf(destination.meta).length === 0) {
            problems.push(`${route.path} redirects to '${target}', which declares no permission`);
        }
    }

    assert.deepEqual(problems, [], 'a redirect points somewhere that cannot be reached or is not gated');
});

test('nothing of the center stands under /admin, where the companies cannot be chosen', () => {
    // `ScopePill` draws nothing there, and the center is read for a company.
    const admin = routes.filter(({ path }) => String(path).startsWith('/admin'));
    const page = ({ component }) => /import\('\.\/pages\/([^']+)'\)/.exec(String(component))?.[1];

    assert.ok(admin.length > 14);
    assert.deepEqual(admin.filter((route) => route.component && !page(route)?.startsWith('admin/')).map(({ path }) => path), []);
    assert.deepEqual(admin.filter(({ redirect }) => redirect).map(({ path, redirect }) => [path, redirect.name]), [['/admin/tax', 'legal.tax']]);

    const center = table.find(({ path }) => path === '/legal').children;
    assert.deepEqual(center.filter((route) => !page(route)?.startsWith('legal/')).map(({ name }) => name), []);
    assert.equal(center.find(({ name }) => name === 'legal.settings').path, '/legal/settings');
});

test('every declared permission is one the server catalogue defines', () => {
    /*
     * Read out of `Permissions.php` rather than restated here: a copy of the catalogue in a
     * test is a second place for it to be wrong, and the point of this assertion is that the
     * client and the server agree about the spelling.
     */
    const source = readFileSync(
        fileURLToPath(new URL('../../app/Domain/Access/Permissions.php', import.meta.url)),
        'utf8',
    );
    const catalogue = new Set(
        [...source.matchAll(/public const [A-Z0-9_]+ = '([a-z_]+\.[a-z_]+)';/g)].map((m) => m[1]),
    );

    assert.ok(catalogue.size > 20, `read ${catalogue.size} permissions, which is too few`);

    const declared = [...new Set(routes.flatMap((route) => requirementsOf(route.meta)))];
    const unknown = declared.filter((key) => !catalogue.has(key));

    assert.deepEqual(unknown, [], 'these route requirements name no server permission');
});

test('a record brings its company into view where the reader has it, and nothing else does', async () => {
    const invoice = routes.find(({ path }) => path === '/invoices/:id');
    const open = async (query, params = { id: '5' }) => {
        reader(requirementsOf(invoice.meta)).user.companies = [{ id: 1 }, { id: 2 }];
        const filters = useFilterStore();
        filters.setCompanies([1]);
        assert.equal(await permissionGuard({ ...navigation(invoice), query, params }), true);

        return filters.companies;
    };

    assert.deepEqual(await open({ company: '2' }), [2]);
    assert.deepEqual(await open({}), [1], 'an address that names none');
    assert.deepEqual(await open({ company: '9' }), [1], 'a company that is not the reader\'s');
    assert.deepEqual(await open({ company: '2' }, {}), [1], 'a list, which is about whatever was chosen');
});

test('the guard the router installs is the one under test', () => {
    const source = readFileSync(fileURLToPath(new URL('./router.js', import.meta.url)), 'utf8');
    const hooks = [...source.matchAll(/\.beforeEach\(/g)];

    assert.equal(hooks.length, 1, 'one guard, or this file is testing a hook that is not it');
    assert.match(source, /router\.beforeEach\(permissionGuard\)/);
});

test('another page opens at its top, and narrowing a list leaves the reader where they were', () => {
    const at = (path, query = {}, hash = '') => ({ path, query, hash });

    assert.deepEqual(placeAfter(at('/legal/status'), at('/legal'), null), { top: 0 });
    assert.equal(placeAfter(at('/legal/status', { status: 'at_risk' }), at('/legal/status'), null), false);
    assert.deepEqual(placeAfter(at('/orders', { page: '2' }), at('/orders', { page: '1' }), null), { top: 0 });
    assert.equal(placeAfter(at('/legal/status', {}, '#duties'), at('/legal/status'), null).el, '#duties');
    assert.deepEqual(placeAfter(at('/legal'), at('/legal/status'), { top: 640 }), { top: 640 }, 'the back button returns to the place');
});

test('every address a notice can carry opens a page of this client', () => {
    /*
     * The detectors write the address and this client follows it. Read out of them, so that a
     * detector added tomorrow is covered by having been added: a notice that opens "page not
     * found" is worse than one that opens nothing.
     */
    const app = new URL('../../app/', import.meta.url);
    const files = ['Domain/Notifications', 'Providers/Legal', 'Console/Commands'].flatMap((folder) => readdirSync(new URL(`${folder}/`, app), { recursive: true })
        .filter((name) => name.endsWith('.php'))
        .map((name) => new URL(`${folder}/${name}`, app)));
    // Every address on the line: one that depends on what was found is written beside the other.
    const addresses = files.flatMap((file) => [...readFileSync(file, 'utf8').matchAll(/(?:deepLink: |'deep_link' => )(.+)/g)])
        .flatMap(([, written]) => [...written.matchAll(/(['"])(\/[^'"]*)\1(\.)?/g)]
        // What stands in the address for a record is any number.
        .map(([, , address, carriesOn]) => address.replace(/\{[^}]+\}/g, '1').replace(/["']$/, '') + (carriesOn ? '1' : '')));

    assert.ok(addresses.length > 12, `read ${addresses.length} addresses, which is too few`);

    const installed = createRouter({ history: createMemoryHistory(), routes: table });
    assert.deepEqual(addresses.filter((address) => installed.resolve(address).name === 'not-found'), [], 'these open nothing');
});
