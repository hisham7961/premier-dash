/*
 * Which labels the business profile renames, and which it leaves — V3 §15.
 *
 * `stores/terminology.test.mjs` proves the resolver obeys "default, unless". This proves the
 * call sites: that the screens actually ask it, that they ask with the right grammatical
 * number, and — the part a per-component test cannot say — that the labels still reading the
 * ordinary word are exactly the ones `docs/v3/BUSINESS_PROFILES.md` §8 says they are.
 *
 * The claim §8 used to make was "every place either client writes one of the registry's six
 * terms as a bare label, and no others", justified by a hand-written list. A hand-written
 * list of what is *absent* rots the moment somebody adds a dictionary entry or a column, and
 * that one had already rotted: `customers.name` read "Customer" on three live screens and the
 * list did not mention it. So nothing here is hand-counted. The term labels are derived from
 * the two dictionaries, their call sites are derived from the page sources, and the frozen
 * tables below are compared against what was derived. Adding a dictionary entry that reads
 * "Customer" / "العميل", or unwrapping a column, fails this file until the table and the doc
 * are brought back into line with the tree.
 *
 * Sources rather than renders: there is no component harness on the web side (no vitest, no
 * DOM), so this reads the `.vue` files the way `recordSource.test.mjs` reads them. It is a
 * check on the text of the call site, which is exactly what regressed.
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { readdirSync, readFileSync, statSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';

import en from '../i18n/en.js';
import ar from '../i18n/ar.js';

/*
 * `api/client.js` reads `window.__PREMIER__` as it loads, and the terminology store imports it
 * by way of `api/endpoints.js`. Stubbed before the dynamic import, not after — the same two
 * globals `stores/terminology.test.mjs` sets, for the same reason.
 */
globalThis.window = {};
globalThis.sessionStorage = {
    _v: {},
    getItem(key) { return this._v[key] ?? null; },
    setItem(key, value) { this._v[key] = value; },
    removeItem(key) { delete this._v[key]; },
};
globalThis.document = {
    documentElement: {},
    createElement: () => ({ innerHTML: '', content: { firstChild: null } }),
};

const { TERM_KEYS } = await import('../stores/terminology.js');

const JS_ROOT = dirname(dirname(fileURLToPath(import.meta.url)));

/**
 * The default label each registry word replaces, in both languages.
 *
 * A dictionary entry counts as a label for one of these things only when **both** languages
 * match. The English alone is not enough: `explorer.direction`, `ranking.order`,
 * `builder.direction` and `admin.companies.sequence` all read "Order" and all mean a sort
 * order ("الاتجاه", "الترتيب"); `dashboard.order_count` and `insights.figure.orders` read
 * "Orders" and are counts ("عدد الطلبات"). Pairing the two languages separates the label that
 * names the thing from the label that merely shares an English word with it.
 *
 * `customers` is in this table and is **not** a registry key: the registry names a customer in
 * the singular only. It is here so the plural labels are enumerated and accounted for rather
 * than silently out of scope — which is the whole complaint against the list this replaces.
 */
const CONCEPTS = {
    order: ['Order', 'الطلب'],
    orders: ['Orders', 'الطلبات'],
    customer: ['Customer', 'العميل'],
    customers: ['Customers', 'العملاء'],
    product: ['Product', 'المنتج'],
    products: ['Products', 'المنتجات'],
};

/**
 * Labels that share both words with a registry term and are not that thing.
 *
 * `suppliers.orders` heads the count of purchase orders raised *with* a supplier. The registry
 * renames the sales record — retail's "Sales", software's "Contracts" — and a column counting
 * what this company bought is not that record. Renaming it would put "عمليات البيع" over the
 * purchase orders of a retail install, which is not a half-translation but a wrong one.
 */
const NOT_THE_SAME_THING = ['suppliers.orders'];

/**
 * Every label the profile replaces: dictionary key → the registry word it takes, and the file
 * each substitution is written in, with how many times.
 *
 * Grammatical number is the point of the pairing. `orders.number` is "Order" and takes the
 * singular; `customers.recentOrders` is the bare plural "Orders" / "الطلبات" on this client —
 * Flutter's key of the same name is the composite "Recent orders" — and takes the plural.
 */
const SUBSTITUTED = {
    'nav.orders': ['orders', { 'lib/menu.js': 1 }],
    'nav.products': ['products', { 'lib/menu.js': 1 }],
    /*
  * Four on the register: the page's own heading, the name the register answers to for whoever cannot see it, the
  * word over its count, and the name of the list inside it. One screen says the word four times because four
  * different readers need it — the eye, the screen reader's landmark, the figure's unit, and the list's own name.
  */
    // Its last reader is the way back from a record that cannot be shown, on the register and at the record's own address.
    'orders.title': ['orders', { 'pages/OrderDetailPage.vue': 1, 'pages/OrdersPage.vue': 5 }],
    'orders.number': ['order', {
        'components/records/OrderRecord.vue': 1,
        'pages/CustomerDetailPage.vue': 1,
        'pages/OrderDetailPage.vue': 1,
        // By what the list is ordered: its choices are named as its papers name them.
        'pages/OrdersPage.vue': 1,
    }],
    'orders.customer': ['customer', { 'pages/OrdersPage.vue': 2 }],
    /*
  * The record parts rather than the pages at their addresses: the same record stands at its own address and beside
  * its register, so the word it heads a line of goods with is written once, where the record is drawn.
  */
    'orders.product': ['product', {
        'components/records/DeliveryRecord.vue': 1,
        'components/records/InvoiceRecord.vue': 1,
        'components/records/OrderRecord.vue': 1,
    }],
    'invoices.customer': ['customer', { 'pages/InvoicesPage.vue': 3 }],
    /*
     * The catalogue's own plural and singular, which the customer's products tab takes as well:
     * note ٣ added a fourth tab to the customer page listing what that customer buys, and the tab
     * is headed with the same word the catalogue is headed with. A second key reading "Products"
     * would have been a second thing for the profile to rename, so there is not one.
     */
    'products.title': ['products', {
        'pages/CustomerDetailPage.vue': 1,
        'pages/ProductDetailPage.vue': 1,
        'pages/ProductsPage.vue': 3,
        // The register of what is held names its first view with the catalogue's own plural.
        'pages/StockPage.vue': 1,
    }],
    'products.name': ['product', {
        'components/customer/CustomerProductsPanel.vue': 1,
        'pages/InventoryPage.vue': 2,
        // What the record says it is, over the name, and what the window it stands in is called.
        'pages/ProductDetailPage.vue': 2,
        'pages/ProductsPage.vue': 1,
        // What a suggestion's row is named for, read out where the name itself is not a label.
        'pages/ReorderPage.vue': 1,
        'pages/StockPage.vue': 2,
    }],
    'customers.name': ['customer', {
        'components/CustomerSegments.vue': 1,
        // What the record says it is, over the name, and what the window it stands in is called: the same word the
        // register heads its own column with, so a row of open windows reads as the register does.
        'pages/CustomerDetailPage.vue': 2,
        'pages/CustomersPage.vue': 1,
        'pages/FinancePage.vue': 1,
    }],
    'customers.orders': ['orders', { 'components/CustomerSegments.vue': 1, 'pages/CustomersPage.vue': 1 }],
    'customers.recentOrders': ['orders', { 'pages/CustomerDetailPage.vue': 1 }],
    'subscriptions.column.customer': ['customer', { 'pages/SubscriptionsPage.vue': 1 }],
    'legal.products.product': ['product', {
        'components/legal/products/SeeToFirst.vue': 1,
        'pages/legal/ProductRecallPage.vue': 1,
        'pages/legal/ProductRecallsPage.vue': 1,
        'pages/legal/ProductReportPage.vue': 1,
        'pages/legal/ProductReportsPage.vue': 1,
        'pages/legal/ProductsPage.vue': 2,
        'pages/legal/SupplyKindsPage.vue': 1,
    }],
};

/**
 * Every label that keeps the ordinary word, written as a literal `t('…')`, and why.
 *
 * The reasons are the doc's, in the doc's order. Nothing here is a site waiting to be fixed by
 * a client: each is either a plural the registry does not declare, a different thing, or a
 * number's unit rather than a label.
 */
const LEFT_BARE = {
    // Plural. The registry declares "Shopper" / "المتسوّق", not its plural, and pluralising an
    // Arabic noun from a singular is guesswork rather than translation.
    'nav.customers': { 'lib/menu.js': 1 },
    'customers.title': { 'pages/CustomerDetailPage.vue': 1, 'pages/CustomersPage.vue': 5 },
    // How many orders a customer placed, under the pointer: the name of a count.
    'current.ordersWord': { 'pages/CustomersPage.vue': 1 },
    'subscriptions.renewalsCustomers': { 'pages/SubscriptionsPage.vue': 1 },
    // Counted: rendered as `{count} {label}` beside a number, so the label is the unit of a
    // count and not the name of the thing.
    'admin.brands.products': { 'pages/admin/BrandsPage.vue': 1 },
};

/**
 * Labels reached only through a key the code builds at run time, and the files that build it.
 *
 * These are rendered — §8 claimed two of them had no call site at all, which was wrong — but
 * the key arrives as a server-supplied id (`t(`dimension.${id}`)`, `t(`insights.figure.${key}`)`),
 * so there is no label here to wrap: the substitution would have to intercept an id. For the
 * dimension and metric-group catalogues that id *is* the name the server publishes, which §29
 * makes the single source of truth for a figure's name.
 *
 * The three `search.groups.*` keys are listed here because the scan below cannot see them — the
 * call site is `t('search.groups.' + type)` and not a literal — but they are no longer merely
 * unreachable. `SearchBox.vue` maps the result type to a term key and resolves it, so a retail
 * install's search heads its sales orders "عمليات البيع". The next test is what holds that, and
 * `search.groups.customer` stays at the default for the reason the plural rows above do: the
 * registry renames the singular customer and declares no plural.
 */
const DYNAMIC_ONLY = {
    // A figure of the home page, by the key the server gives it. Plural, like the ones above.
    'dashboard.customers': ['pages/DashboardPage.vue', 'pages/TargetsPage.vue'],
    'dimension.customer': ['components/AnalysisView.vue', 'components/DashboardWidget.vue', 'pages/ReportsPage.vue'],
    'dimension.product': ['components/AnalysisView.vue', 'components/DashboardWidget.vue', 'pages/ReportsPage.vue'],
    'insights.figure.customer': ['components/insights/FindingReading.vue', 'pages/DashboardPage.vue'],
    'insights.figure.product': ['components/insights/FindingReading.vue', 'pages/DashboardPage.vue'],
    // The heading over what was found of the customers, in the plural.
    'insights.group.customers': ['pages/InsightsPage.vue'],
    'metricGroup.customers': ['components/builder/WidgetSettings.vue', 'components/legal/filings/CustomReportForm.vue', 'pages/ExplorerPage.vue'],
    'metricGroup.products': ['components/builder/WidgetSettings.vue', 'components/legal/filings/CustomReportForm.vue', 'pages/ExplorerPage.vue'],
    'search.groups.customer': ['components/SearchBox.vue'],
    'search.groups.order': ['components/SearchBox.vue'],
    'search.groups.product': ['components/SearchBox.vue'],
    'admin.sync.steps.products': ['components/insights/FindingReading.vue', 'pages/admin/SyncPage.vue'],
    'permissions.group.products': ['components/access/RoleMatrix.vue', 'components/access/RoleRecord.vue', 'pages/admin/PermissionCenterPage.vue', 'pages/admin/RolesPage.vue'],
    'quality.dataset.customers': ['pages/admin/DataQualityPage.vue'],
    // What a check found its evidence in, by the keys the check itself writes.
    'quality.evidence.product': ['pages/admin/DataQualityPage.vue'],
    'quality.evidence.products': ['pages/admin/DataQualityPage.vue'],
    'quality.evidenceValue.products': ['pages/admin/DataQualityPage.vue'],
    // The name of the guardian that watches the customers, in the plural.
    'strategy.guard.names.customer': ['pages/strategy/guard/IncidentsPage.vue'],
    // What a view of the connectivity center is narrowed by. It has companies of its own in view, and the words of a
    // business follow the switcher of the application: they could be those of another one.
    'enterprise.ground.filter.customer': ['components/enterprise/ViewFilters.vue'],
    'enterprise.ground.filter.order': ['components/enterprise/ViewFilters.vue'],
    'enterprise.ground.filter.product': ['components/enterprise/ViewFilters.vue'],
};

// ── Deriving the same thing from the tree ───────────────────────────────────────────────────

/** Every leaf string in a dictionary, by dotted key. */
function flatten(node, path, into) {
    for (const [key, value] of Object.entries(node)) {
        const dotted = path ? `${path}.${key}` : key;
        if (typeof value === 'string') into.set(dotted, value);
        else if (value && typeof value === 'object') flatten(value, dotted, into);
    }

    return into;
}

const EN = flatten(en, '', new Map());
const AR = flatten(ar, '', new Map());

/** Dictionary key → concept, for every entry both dictionaries agree names one of the things. */
const TERM_LABELS = new Map();

for (const [key, english] of EN) {
    if (NOT_THE_SAME_THING.includes(key)) continue;

    for (const [concept, [word, arabic]] of Object.entries(CONCEPTS)) {
        if (english === word && AR.get(key) === arabic) TERM_LABELS.set(key, concept);
    }
}

/**
 * The code, without the prose written around it.
 *
 * `stores/terminology.js` documents itself with `t('nav.orders')`, and a page's comment may
 * name the label it is talking about. A mention in a comment is not a call site, and counting
 * one would make this file fail on an accurate comment. Block and HTML comments are where that
 * prose lives; the line-comment pass leaves `https://` alone rather than eating the rest of the
 * line after a URL.
 */
function withoutComments(source) {
    return source
        .replace(/<!--[\s\S]*?-->/g, ' ')
        .replace(/\/\*[\s\S]*?\*\//g, ' ')
        .replace(/(^|[^:'"\\])\/\/[^\n]*/g, '$1');
}

function sourceFiles(dir, extensions, acc = []) {
    for (const name of readdirSync(dir)) {
        const full = join(dir, name);

        if (statSync(full).isDirectory()) sourceFiles(full, extensions, acc);
        else if (extensions.some((extension) => name.endsWith(extension))) acc.push(full);
    }

    return acc;
}

/** `terminology.term('<word>', t('<key>'))`, the one shape every substitution is written in. */
const WRAPPED = /terminology\.term\(\s*'([a-z_]+)'\s*,\s*t\('([A-Za-z0-9_.]+)'\)\s*\)/g;

const found = { wrapped: {}, bare: {}, dynamic: {} };

function note(bucket, key, file, by = (n) => (n ?? 0) + 1) {
    found[bucket][key] ??= {};
    found[bucket][key][file] = by(found[bucket][key][file]);
}

/** The names in the menu stand in a module, which the rail, the map and the search read; the scan reads it like a component. */
const MENU = join(JS_ROOT, 'lib', 'menu.js');

for (const file of [...sourceFiles(JS_ROOT, ['.vue']), MENU].sort()) {
    const where = relative(JS_ROOT, file).split('\\').join('/');
    const source = withoutComments(readFileSync(file, 'utf8'));

    // Wrapped sites are taken out before bare ones are counted, so the `t('…')` inside a
    // substitution is not itself read as a label left at the default.
    const stripped = source.replace(WRAPPED, (match, word, key) => {
        if (TERM_LABELS.has(key)) note('wrapped', key, `${where} [${word}]`);
        return '\u0000';
    });

    for (const key of TERM_LABELS.keys()) {
        const literals = stripped.split(`t('${key}')`).length - 1;
        if (literals > 0) note('bare', key, where, (n) => (n ?? 0) + literals);

        const namespace = key.slice(0, key.lastIndexOf('.') + 1);
        const built = stripped.includes('t(`' + namespace + '${') || stripped.includes(`t('${namespace}' +`);
        if (namespace && built) note('dynamic', key, where);
    }
}

/** A key is reached dynamically *only* when nothing writes it out in full anywhere. */
const dynamicOnly = Object.fromEntries(
    Object.entries(found.dynamic)
        .filter(([key]) => !found.wrapped[key] && !found.bare[key])
        .map(([key, files]) => [key, Object.keys(files).sort()]),
);

/** The frozen table, in the shape the scan produces, so a failure prints a readable diff. */
const expectedWrapped = Object.fromEntries(
    Object.entries(SUBSTITUTED).map(([key, [word, files]]) => [
        key,
        Object.fromEntries(Object.entries(files).map(([file, count]) => [`${file} [${word}]`, count])),
    ]),
);

// ── What it asserts ─────────────────────────────────────────────────────────────────────────

test('every word this file substitutes is one the resolver will accept', () => {
    for (const [key, [word]] of Object.entries(SUBSTITUTED)) {
        assert.ok(TERM_KEYS.includes(word), `${key} is wrapped with '${word}', which the registry does not define`);
    }

    // The plural the doc declines to invent. If a plural key ever reaches the registry this
    // fails, which is the moment the plural labels below stop needing an excuse.
    assert.equal(TERM_KEYS.includes('customers'), false, 'the registry now declares a plural customer: §8 needs rewriting');
});

test('the dictionary entries still read the words this file is derived from', () => {
    for (const key of [...Object.keys(SUBSTITUTED), ...Object.keys(LEFT_BARE), ...Object.keys(DYNAMIC_ONLY)]) {
        const concept = TERM_LABELS.get(key);
        assert.ok(concept, `${key} no longer reads a bare registry term in both dictionaries`);
        assert.deepEqual([EN.get(key), AR.get(key)], CONCEPTS[concept], `${key} changed meaning`);
    }
});

test('every renamed label is wrapped, in the file and the number the doc names', () => {
    assert.deepEqual(found.wrapped, expectedWrapped);
});

test('the labels left at the default are exactly the ones the doc enumerates', () => {
    assert.deepEqual(found.bare, LEFT_BARE);
});

test('the labels reached only through a built key are exactly the ones the doc enumerates', () => {
    assert.deepEqual(dynamicOnly, DYNAMIC_ONLY);
});

test('the search result groups are resolved through the registry wherever it has the plural', () => {
    const source = withoutComments(readFileSync(join(JS_ROOT, 'components', 'SearchBox.vue'), 'utf8'));

    const declaration = source.match(/SEARCH_TERMS = \{([^}]*)\}/);
    assert.ok(declaration, 'SearchBox.vue no longer maps a search result type to a term key');

    const mapped = Object.fromEntries(
        [...declaration[1].matchAll(/(\w+): '([^']+)'/g)].map((match) => [match[1], match[2]]),
    );

    // Every word it maps to is one the registry actually defines, and the heading is drawn
    // through the resolver rather than straight out of the dictionary.
    for (const [type, word] of Object.entries(mapped)) {
        assert.ok(TERM_KEYS.includes(word), `the ${type} group maps to '${word}', which the registry does not define`);
    }

    assert.match(source, /terminology\.term\(SEARCH_TERMS\[/);
    assert.equal(source.includes("groupLabel(group.type)"), true, 'the group heading is not drawn through groupLabel');

    // Exactly the plurals the registry renames, and no more. Mapping `customer` would put the
    // singular "Shopper" over a heading that counts them, which is the plural problem again.
    assert.deepEqual(mapped, { order: 'orders', product: 'products' });
    assert.equal(mapped.customer, undefined);
});

test('no term label is rendered from outside a single-file component', () => {
    // Were one to move into a shared `.js` helper the scan above would stop seeing it, and the
    // enumeration would read complete while a screen had quietly gone back to the default.
    const modules = sourceFiles(JS_ROOT, ['.js']).filter((file) => file !== MENU && !file.includes(`${join('resources', 'js', 'i18n')}`));

    for (const file of modules) {
        const source = withoutComments(readFileSync(file, 'utf8'));

        for (const key of TERM_LABELS.keys()) {
            assert.equal(
                source.includes(`t('${key}')`),
                false,
                `${relative(JS_ROOT, file)} renders ${key}, which this file cannot see from a .vue scan`,
            );
        }
    }
});

test('the label this file holds out of scope is still rendered at the default', () => {
    // `NOT_THE_SAME_THING` is applied before the scan, so every other assertion in this file is
    // blind to `suppliers.orders`: were a later pass to wrap it, the enumeration above would
    // still read complete. This is the one assertion that watches the exclusion itself — it
    // fails if the key stops being rendered bare, whether it was wrapped or simply removed.
    const sites = { wrapped: [], bare: [] };

    for (const file of sourceFiles(JS_ROOT, ['.vue', '.js']).sort()) {
        const where = relative(JS_ROOT, file).split('\\').join('/');
        const source = withoutComments(readFileSync(file, 'utf8'));

        for (const key of NOT_THE_SAME_THING) {
            const stripped = source.replace(WRAPPED, (match, word, wrappedKey) => {
                if (wrappedKey === key) sites.wrapped.push(`${where} [${word}]`);
                return '\u0000';
            });

            if (stripped.includes(`t('${key}')`)) sites.bare.push(where);
        }
    }

    assert.deepEqual(sites.wrapped, [], 'a label held out of scope by NOT_THE_SAME_THING is now substituted: §8 needs rewriting');
    assert.deepEqual(sites.bare, ['pages/SuppliersPage.vue']);
});

test('the three dictionary keys the six reviewed sites use are accounted for', () => {
    // Named rather than derived, because these are the exact labels §8's audit got wrong: the
    // Products and Stock column heads, the three "Customer" columns, and the orders tab.
    assert.equal(TERM_LABELS.get('products.name'), 'product');
    assert.equal(TERM_LABELS.get('customers.name'), 'customer');
    assert.equal(TERM_LABELS.get('customers.recentOrders'), 'orders');

    for (const key of ['products.name', 'customers.name', 'customers.recentOrders']) {
        assert.ok(found.wrapped[key], `${key} is rendered bare again`);
        assert.equal(found.bare[key], undefined, `${key} has a call site that lost its terminology.term(...)`);
    }
});
