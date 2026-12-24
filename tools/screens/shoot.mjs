/**
 * Render the dashboard's screens against captured API payloads and photograph them.
 *
 * This is how every screen in this repository was actually checked: served by the real
 * application under the real Content-Security-Policy, with the API answered from the fixtures
 * next to this file, and the console read afterwards. It is a tool, not a test — it asserts
 * nothing. What it gives you is a picture and a list of console errors, which between them
 * catch the class of fault a unit test cannot see: a blank panel, a chart that renders behind
 * its own label, a number that came out left-to-right inside an Arabic sentence.
 *
 * Nothing here ships. The route interception lives in this file, never in the application, so
 * there is no path by which a fixture can reach a running dashboard.
 *
 *   cd backend && npm run build && php artisan serve --port=8099 &
 *   node tools/screens/shoot.mjs '["dashboard","/"]' '["notifications","/notifications"]'
 *
 * With no arguments it shoots the dashboard. Each argument is JSON: [name, path, options?],
 * where options may carry `viewport`, `locale` (which also sets the signed-in user's
 * language, because that is what the app reads), `theme` ('light' or 'dark'), `routes`
 * (extra answers, keyed by URL pattern — a fixture filename, a literal body, or a function),
 * `fixtures` (replacement fixture files, keyed by URL pattern), `click` (selectors to press
 * before the shot), `microphone` (grant the microphone, for the recording indicator) and
 * `session` (minutes until the token expires, for the end-of-session warning) for one screen
 * only. A `routes` entry may be `[status, body]` to answer with a refusal.
 */
import { existsSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const FIX = join(here, 'fixtures');
const OUT = process.env.SHOT_DIR ?? join(here, 'shots');
const BASE = process.env.SHOT_BASE ?? 'http://127.0.0.1:8099';

/*
 * Playwright is not a dependency of this project: it is a tool on the machine. Set
 * PLAYWRIGHT_PATH when it is installed somewhere `import` cannot find on its own.
 */
const playwright = await import(process.env.PLAYWRIGHT_PATH ?? 'playwright');
// Playwright is published as CommonJS, so a dynamic import may hand back the namespace with
// everything under `default` instead of alongside it.
const { chromium } = playwright.chromium ? playwright : playwright.default;

const PAGES = JSON.parse(readFileSync(join(here, '../../backend/resources/js/testing/pages.json'), 'utf8'));
const fixture = (name) => JSON.parse(readFileSync(join(FIX, name), 'utf8'));

/*
 * A Statistics Centre panel is answered from `panel-<id>.json` when one was captured, and
 * from the ranking fixture otherwise. Capturing every panel would be a lot of files for no
 * extra information: what the pictures are for is the shapes — a series, a ranking, a plain
 * table — not twenty variations of the same shape.
 */
const panelFixture = (url) => {
  const id = (url.split('/panels/')[1] ?? '').split('?')[0];
  const file = `panel-${id.replace(/_/g, '-')}.json`;
  try {
    return fixture(file);
  } catch {
    return fixture('panel-product-ranking.json');
  }
};

/*
 * A report is answered from `report-<id>.json` when one was captured, and from the sales
 * ranking otherwise. The pictures are for the shapes a report can take — a series, a
 * ranking, a register, a list of figures with their reasons — not for twenty variations of
 * the same table.
 */
const reportFixture = (url) => {
  const id = (url.split('/reports/')[1] ?? '').split('?')[0];
  try {
    return fixture(`report-${id.replace(/_/g, '-')}.json`);
  } catch {
    return fixture('report-sales-by-product.json');
  }
};

/*
 * The app reads its language from the signed-in user's preferences, not from the browser's
 * Accept-Language, so `locale` on the context is not enough to photograph the English
 * screens: without this every "en" shot came back in Arabic.
 */
const meAs = (lang, file = 'me.json') => {
  const me = fixture(file);
  if (lang && me.user?.preferences) me.user.preferences.locale = lang;
  // An owner has every page there is. A narrower fixture says itself which are open.
  if (me.user?.is_owner) me.user.pages ??= Object.fromEntries(PAGES.map(({ id }) => [id, { state: 'open' }]));
  return me;
};

const routes = {
  '**/api/v1/auth/me': () => fixture('me.json'),
  /*
   * The Control Center answers in the language the client asked for, so the fixture follows
   * the request's own `X-Locale` rather than a fixed file. A screen photographed in Arabic
   * with an English payload would hide exactly the defect this harness is for.
   */
  '**/api/v1/ai/status*': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'ai-status-ar.json' : 'ai-status-en.json'),
  /*
   * The dashboard answers by range, because the bucket changes with it: a month of days, a
   * year of months. Two ladders used to disagree here — `last_365_days` was fifty-two weekly
   * points to this payload and twelve monthly ones to the Statistics Centre — so the year
   * capture is kept to photograph the rung that was wrong.
   */
  '**/api/v1/dashboard*': (url) =>
    fixture(url.includes('range=last_365_days') ? 'dashboard-year.json' : 'dashboard.json'),
  '**/api/v1/sales*': () => fixture('sales.json'),
  '**/api/v1/finance*': () => fixture('finance.json'),
  '**/api/v1/inventory*': () => fixture('inventory.json'),
  '**/api/v1/notifications/rules*': () => fixture('notification-rules.json'),
  '**/api/v1/notifications?*': () => fixture('notifications.json'),
  '**/api/v1/notifications': () => fixture('notifications.json'),
  '**/api/v1/customers?*': () => fixture('customers.json'),
  '**/api/v1/customers/*': () => fixture('customer.json'),
  // After the line above, deliberately: Playwright hands a request to the LAST pattern that
  // matches it, and `customers/*` matches both of these.
  '**/api/v1/customers/segments*': () => fixture('customer-segments.json'),
  '**/api/v1/customers/payment-behaviour*': () => fixture('payment-behaviour.json'),
  '**/api/v1/suppliers?*': () => fixture('suppliers.json'),
  '**/api/v1/suppliers/*': () => fixture('supplier.json'),
  '**/api/v1/purchase-orders?*': () => fixture('purchase-orders.json'),
  '**/api/v1/purchase-orders': () => fixture('purchase-orders.json'),
  '**/api/v1/purchase-orders/*': () => fixture('purchase-order.json'),
  '**/api/v1/orders?*': () => fixture('orders.json'),
  '**/api/v1/orders': () => fixture('orders.json'),
  '**/api/v1/orders/*': () => fixture('order.json'),
  '**/api/v1/invoices?*': () => fixture('invoices.json'),
  '**/api/v1/invoices': () => fixture('invoices.json'),
  '**/api/v1/invoices/*': () => fixture('invoice.json'),
  '**/api/v1/products?*': () => fixture('products.json'),
  '**/api/v1/products': () => fixture('products.json'),
  '**/api/v1/products/*': () => fixture('product.json'),
  '**/api/v1/inventory/balances*': () => fixture('inventory-balances.json'),
  '**/api/v1/inventory/lots*': () => fixture('inventory-lots.json'),
  // After the broader `inventory*` pattern above, deliberately: Playwright gives the last
  // matching route the request, so a narrower path has to be registered later to win.
  '**/api/v1/inventory/warehouses*': () => fixture('inventory-warehouses.json'),
  '**/api/v1/payments?*': () => fixture('payments.json'),
  '**/api/v1/payments': () => fixture('payments.json'),
  '**/api/v1/payments/*': () => fixture('payment.json'),
  '**/api/v1/deliveries?*': () => fixture('deliveries.json'),
  '**/api/v1/deliveries': () => fixture('deliveries.json'),
  '**/api/v1/deliveries/*': () => fixture('delivery.json'),
  '**/api/v1/reports': () => fixture('reports.json'),
  '**/api/v1/reports?*': () => fixture('reports.json'),
  // After the two above, deliberately: Playwright gives the last matching route the
  // request, so the narrower path has to be registered later to win.
  '**/api/v1/reports/*': (url) => reportFixture(url),
  // And after that one, for the same reason: `reports/*` would otherwise answer the saved
  // list and the schedule list with a report.
  '**/api/v1/reports/saved': () => fixture('reports-saved.json'),
  '**/api/v1/reports/saved?*': () => fixture('reports-saved.json'),
  '**/api/v1/reports/schedules': () => fixture('reports-schedules.json'),
  '**/api/v1/reports/schedules?*': () => fixture('reports-schedules.json'),
  // Running a saved setup answers with a report, like running the report itself does.
  '**/api/v1/reports/saved/*/run*': () => fixture('report-sales-by-product.json'),
  '**/api/v1/targets*': () => fixture('targets.json'),
  '**/api/v1/exports': () => fixture('exports.json'),
  '**/api/v1/exports?*': () => fixture('exports.json'),
  '**/api/v1/kpis/definitions': () => fixture('definitions.json'),
  '**/api/v1/companies': () => fixture('companies.json'),
  /*
   * The dashboard builder. Four routes, in this order on purpose: `dashboards/*` matches
   * `dashboards/catalogue` too, and Playwright hands a request to the LAST pattern that
   * matches, so the catalogue has to be registered after the one that would otherwise eat it.
   */
  '**/api/v1/dashboards': () => fixture('dashboards.json'),
  '**/api/v1/dashboards/*': () => fixture('dashboard-show.json'),
  '**/api/v1/dashboards/catalogue*': () => fixture('dashboard-catalogue.json'),
  '**/api/v1/dashboards/*/render*': () => fixture('dashboard-render.json'),
  '**/api/v1/search*': () => fixture('search.json'),
  '**/api/v1/auth/sessions': () => fixture('sessions.json'),
  '**/api/v1/auth/devices': () => fixture('devices.json'),
  '**/api/v1/admin/users*': () => fixture('admin-users.json'),
  // After the line above, not before it: Playwright gives a request to the LAST pattern that
  // matches, so the narrower route has to be registered second or it never sees anything.
  '**/api/v1/admin/users/*/permissions*': () => fixture('user-permissions.json'),
  '**/api/v1/admin/users/*/company-permissions': () => fixture('user-company-permissions.json'),
  '**/api/v1/admin/roles': () => fixture('admin-roles.json'),
  '**/api/v1/admin/companies': () => fixture('admin-companies.json'),
  // The Integration Centre's own list. `odoo/*` does not match a bare `odoo`, so without
  // this row the page asked the real server, was answered 401, and was logged out — which
  // is why this screen could not be photographed at all.
  '**/api/v1/admin/odoo': () => fixture('admin-odoo-accounts.json'),
  '**/api/v1/admin/odoo/*/capabilities': () => fixture('admin-odoo-capabilities.json'),
  // The account's own diagnosis, including the capability ladder the screen draws. Before the
  // single-segment pattern below, which does not match a two-segment path but is easy to read as
  // though it did.
  '**/api/v1/admin/odoo/*/diagnostics': () => fixture('admin-odoo-diagnostics.json'),
  '**/api/v1/admin/odoo/*': () => fixture('admin-odoo.json'),
  // After `odoo/*`, not before it — the LAST matching pattern wins, as the dashboard rows above
  // say twice. Registered first, this was eaten by `odoo/*` and the authorised-hosts panel asked
  // the real server, which answered 401.
  '**/api/v1/admin/odoo/hosts': () => fixture('admin-odoo-hosts.json'),
  '**/api/v1/admin/sync/status': () => fixture('admin-sync-status.json'),
  '**/api/v1/admin/sync/errors*': () => fixture('admin-sync-errors.json'),
  '**/api/v1/admin/sync/completeness': () => fixture('admin-sync-completeness.json'),
  '**/api/v1/admin/brands': () => fixture('admin-brands.json'),
  '**/api/v1/admin/thresholds*': () => fixture('admin-thresholds.json'),
  /*
   * The tax settings screen. Both files are captured by `Tests\Feature\Tax\TaxScreenFixtureTest`
   * from the real controller rather than from a server, because `premier:generate-demo`
   * produces no `account.tax` records — a demo server would photograph an empty screen. That
   * test also fails if either file stops matching the shape the API answers with.
   */
  '**/api/v1/tax/settings': () => fixture('tax-settings.json'),
  '**/api/v1/tax/consistency*': () => fixture('tax-consistency.json'),
  '**/api/v1/admin/audit-log*': () => fixture('admin-audit-log.json'),

  /*
   * §30's quality conditions, §31's comparison and §26/§37's account classification. All three
   * read the mirror and what earlier runs wrote down; only the reconciliation's own `run` call
   * would touch Odoo, and no screenshot presses it.
   */
  '**/api/v1/admin/data-quality*': () => fixture('data-quality.json'),
  '**/api/v1/admin/reconciliation': () => fixture('reconciliation.json'),
  '**/api/v1/admin/reconciliation?*': () => fixture('reconciliation.json'),
  '**/api/v1/admin/expense-categories*': () => fixture('expense-categories.json'),
  '**/api/v1/admin/revenue-categories*': () => fixture('revenue-categories.json'),

  /*
   * §40's benchmark centre. `benchmarks.json` is the live overview of this installation, which
   * has no AI provider configured and so lists no models; `benchmarks-models.json` and
   * `benchmarks-history-sample.json` add the model list and a finished run, because the
   * authorisation gate and the score table are the parts of this screen worth looking at and
   * neither can be produced here without paying a hosted provider.
   */
  '**/api/v1/ai/benchmarks': () => fixture('benchmarks.json'),
  '**/api/v1/ai/benchmarks?*': () => fixture('benchmarks.json'),
  '**/api/v1/ai/benchmarks/history*': () => fixture('benchmarks-history.json'),

  /*
   * The Insights Centre and the assistant. Both answer in the language the client asked for —
   * the detector sentences and the answer blocks are resolved server-side — so the fixture
   * follows `X-Locale` rather than a fixed file, the same way the Control Center's does.
   */
  '**/api/v1/insights*': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'insights-ar.json' : 'insights-en.json'),
  /*
   * §39's decision workspace. Registered AFTER the findings above, deliberately: Playwright
   * hands a request to the last pattern that matches, and `/insights/decisions` matches both.
   * Registered before it, the workspace would have been served a list of findings.
   */
  '**/api/v1/insights/decisions*': () => fixture('insight-decisions.json'),
  /*
   * What the server will accept, and what this reader may ask about.
   *
   * The attachment half is language-neutral — extensions and byte limits. The `ask_about`
   * half is not: the action labels and the word for each kind are written on the server in
   * the reader's language, which is the whole point of them being there rather than in each
   * client's own translation file. So this follows `X-Locale` too.
   */
  '**/api/v1/ai/capabilities*': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'ai-capabilities-ar.json' : 'ai-capabilities.json'),
  '**/api/v1/ai/conversations': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'ai-conversations-ar.json' : 'ai-conversations-en.json'),
  // After the line above, deliberately: Playwright hands a request to the LAST pattern that
  // matches, so the single-conversation path has to be registered after the list.
  // Those about one company of the strategic center, and one of them.
  '**/api/v1/ai/conversations?about=*': () => fixture('strategy/conversations.json'),
  '**/api/v1/ai/conversations/*': (url, request) =>
    /\/conversations\/7001\b/.test(url) ? fixture('strategy/conversation.json') : fixture(request?.headers()['x-locale'] === 'ar' ? 'ai-conversation-ar.json' : 'ai-conversation-en.json'),
  /*
   * One asked question. Registered after the two above so it wins the path it shares with
   * them, and it answers in the reader's language because the question itself was composed
   * on the server — a contextual question has no client-side text to fall back on.
   */
  '**/api/v1/ai/conversations/ask': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'ai-ask-ar.json' : 'ai-ask-en.json'),

  // The Business Intelligence engine.
  '**/api/v1/statistics': () => fixture('statistics.json'),
  '**/api/v1/statistics?*': () => fixture('statistics.json'),
  '**/api/v1/statistics/panels/*': (url) => panelFixture(url),
  '**/api/v1/statistics/explore*': () => fixture('explore.json'),
  '**/api/v1/analytics/metrics*': () => fixture('analytics-metrics.json'),
  '**/api/v1/analytics/dimensions*': () => fixture('analytics-dimensions.json'),
  '**/api/v1/analytics/coverage*': () => fixture('statistics.json'),
  /*
   * One door, two questions: the ranking panel asks for a dimension and the calendar for a
   * daily grain, and both arrive at /analytics/query. The request itself is read to tell
   * them apart, which is why a handler takes the request as well as the URL.
   */
  '**/api/v1/analytics/query*': (url, request) => {
    const body = request?.postDataJSON?.() ?? {};
    if (body?.grain === 'day') return fixture('analytics-daily.json');
    /*
     * A ranking is answered from the dimension it asked for where one was captured. Keys
     * have to match the dimension or a drilled row has nothing to drill on, which is how a
     * drilldown can appear to work in a picture and do nothing in a browser.
     */
    const dimension = body?.dimensions?.[0];
    if (dimension) {
      try {
        return fixture(`analytics-ranking-${dimension.replace(/_/g, '-')}.json`);
      } catch {
        // Fall through to the customer ranking, which is the shape they all share.
      }
    }
    return fixture('analytics-ranking.json');
  },
  // One pattern, not two: a trailing `*` matches the bare path as well as a query, and a
  // second exact entry registered after it would quietly win over a `fixtures` swap.
  '**/api/v1/legal/control-tower*': () => fixture('legal-control-tower.json'),
  '**/api/v1/legal/approvals': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'legal-approvals.json' : 'legal-approvals-en.json'),
  '**/api/v1/legal/approvals?*': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'legal-approvals.json' : 'legal-approvals-en.json'),
  /*
   * The strategic center: an address behind one of its doors is answered by the file of the same words,
   * `strategy/companies/7/brands/3` by `fixtures/strategy/brands-3.json`, else `brands-one.json`, for whichever
   * company, and `strategy/center/switch` by `center-switch.json`. One that has no file answers 404.
   */
  '**/api/v1/strategy/**': (url, request) => {
    const [, door, rest] = /\/strategy\/(center|group|companies\/\d+)\/([^?]*)/.exec(url) ?? [null, '', ''];
    const words = rest.replaceAll('/', '-');
    const name = door.startsWith('companies') ? words : `${door}-${words}`;
    const file = [name, name.replace(/-\d+/g, '-one')].find((one) => existsSync(join(FIX, 'strategy', `${one}.json`)));

    return file ? fixture(`strategy/${file}.json`) : [404, { message: `No fixture strategy/${name}.json for ${request?.method()}` }];
  },
  '**/api/v1/legal/entities': () => fixture('legal-entities.json'),
  '**/api/v1/legal/entities?*': () => fixture('legal-entities.json'),
  // §18's register. The two entity-scoped reads are matched before the generic entity routes
  // above would swallow them, which is the same ordering note as the comment above this block.
  '**/api/v1/legal/governance-act-kinds': () => fixture('legal-governance-act-kinds.json'),
  '**/api/v1/legal/entities/*/governance-acts': () => fixture('legal-governance-acts.json'),
  '**/api/v1/legal/entities/*/governance-acts?*': () => fixture('legal-governance-acts.json'),
  '**/api/v1/legal/entities/*/governance-standing': () => fixture('legal-governance-standing.json'),
  // Registered after the two above, because the first pattern that matches answers: a bare
  // `entities*` would otherwise swallow the tax position's own URL.
  '**/api/v1/legal/entities/*/thresholds*': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'legal-thresholds.json' : 'legal-thresholds-en.json'),
  '**/api/v1/legal/entities/*/tax-position*': (url, request) =>
    fixture(request?.headers()['x-locale'] === 'ar' ? 'legal-tax-position.json' : 'legal-tax-position-en.json'),
  '**/api/v1/analytics/forecast*': () => fixture('analytics-forecast.json'),
  '**/api/v1/saved-analyses': () => fixture('saved-analyses.json'),
  '**/api/v1/saved-analyses?*': () => fixture('saved-analyses.json'),

  /*
   * The V3 decision engines. Order matters here as it does above: `cash-flow/assumptions` is
   * registered before `cash-flow*`, and `subscriptions/*` before nothing, because the first
   * pattern that matches a URL is the one that answers it.
   */
  '**/api/v1/analytics/subscriptions/movement*': () => fixture('subscriptions-movement.json'),
  '**/api/v1/analytics/subscriptions/renewals*': () => fixture('subscriptions-renewals.json'),
  '**/api/v1/analytics/subscriptions/cohorts*': () => fixture('subscriptions-cohorts.json'),
  '**/api/v1/analytics/subscriptions/coverage*': () => fixture('subscriptions-coverage.json'),
  '**/api/v1/analytics/subscriptions/series*': () => fixture('subscriptions-series.json'),
  '**/api/v1/analytics/cash-flow/assumptions*': () => fixture('cash-flow-assumptions.json'),
  '**/api/v1/analytics/cash-flow*': () => fixture('cash-flow.json'),
  '**/api/v1/analytics/abc/options*': () => fixture('abc-options.json'),
  '**/api/v1/analytics/abc*': () => fixture('abc.json'),
  '**/api/v1/analytics/what-if/levers*': () => fixture('what-if-levers.json'),
  '**/api/v1/analytics/what-if': () => fixture('what-if.json'),
  '**/api/v1/analytics/reorder*': () => fixture('reorder.json'),
  '**/api/v1/budgets/measures*': () => fixture('budgets-measures.json'),
  '**/api/v1/budgets': () => fixture('budgets.json'),
  '**/api/v1/budgets?*': () => fixture('budgets.json'),
};

/*
 * `--all` shoots the committed list in `screens.json`, which is generated from the router and
 * holds every route the product serves. It exists so that a claim of "rendered" names an
 * invocation someone else can repeat: before it, every such claim rested on a command line
 * nobody had written down.
 *
 *   node tools/screens/shoot.mjs --all
 *   node tools/screens/shoot.mjs --all --theme=dark --locale=en
 */
const argv = process.argv.slice(2);
const flags = Object.fromEntries(
  argv.filter((a) => a.startsWith('--')).map((a) => a.replace(/^--/, '').split('=')),
);
const explicit = argv.filter((a) => !a.startsWith('--')).map((a) => JSON.parse(a));

const targets = 'all' in flags
  ? JSON.parse(readFileSync(join(here, 'screens.json'), 'utf8')).map(([name, path, opts = {}]) => [
      name,
      path,
      {
        ...opts,
        ...(flags.theme ? { theme: flags.theme } : {}),
        ...(flags.locale ? { locale: flags.locale } : {}),
      },
    ])
  : explicit;

if (targets.length === 0) targets.push(['dashboard', '/']);

/*
 * A fake microphone, so the assistant's recording indicator can actually be photographed.
 *
 * Chromium's fake capture device produces a tone, which is all this needs: the indicator is
 * driven by `MediaRecorder` starting and by the amplitude it reports, and neither cares what
 * the audio is. Without `--use-fake-ui-for-media-stream` the permission prompt blocks the
 * page, and the recording screens would be unphotographable.
 */
const browser = await chromium.launch({
  args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
});
const errors = [];

for (const [name, path, opts = {}] of targets) {
  const context = await browser.newContext({
    viewport: opts.viewport ?? { width: 1440, height: 1100 },
    // 2, because a person looks at these. Use 1 for a measurement in pixels.
    deviceScaleFactor: 2,
    // Arabic is the default locale of the product, so it is the default here too.
    locale: opts.locale ?? opts.lang ?? 'ar',
  });
  // Granted only where a shot asks for it, so a screen that should not be able to record is
  // photographed as a screen that cannot.
  if (opts.microphone) await context.grantPermissions(['microphone'], { origin: BASE });

  const page = await context.newPage();
  page.on('console', (m) => { if (m.type() === 'error') errors.push(`${name}: ${m.text()}`); });
  page.on('pageerror', (e) => errors.push(`${name}: ${e.message}`));

  const lang = opts.lang ?? opts.locale ?? 'ar';

  /*
   * `fixtures` swaps one captured answer for another by name, so a screen can be photographed
   * in a state the demo dataset does not happen to be in — a report whose source is empty,
   * for instance. The replacement is still a captured answer, never a hand-written one.
   */
  const swapped = Object.fromEntries(
    Object.entries(opts.fixtures ?? {}).map(([pattern, file]) => [
      pattern,
      // A swapped `me` still has to answer in the language being photographed. Without this
      // every picture of a narrower role came back in whatever language its fixture carried.
      pattern.endsWith('/auth/me') ? () => meAs(lang, file) : () => fixture(file),
    ]),
  );

  for (const [pattern, body] of Object.entries({
    ...routes,
    '**/api/v1/auth/me': () => meAs(lang),
    ...swapped,
    ...(opts.routes ?? {}),
  })) {
    await page.route(pattern, (route) => {
      // The URL is handed to the handler so one pattern can answer a family of paths.
      // A bare string is the name of a fixture, not a body: every answer here is JSON, and
      // `{"**/api/v1/insights*": "insights-quiet.json"}` used to serve the *filename* as the
      // response. The page then rendered an empty screen with no console error, which looked
      // exactly like a product defect and cost an afternoon.
      const answer = typeof body === 'function'
        ? body(route.request().url(), route.request())
        : (typeof body === 'string' ? fixture(body) : body);
      // `[status, body]` answers with a refusal; anything else is a 200.
      const [status, payload] = Array.isArray(answer) && typeof answer[0] === 'number'
        ? answer
        : [200, answer];

      /*
       * Status 0 is not a status: it is the request never arriving. `useResource` tells a
       * dropped connection from a server error by exactly that — `ApiError.status === 0` —
       * and renders "you appear to be offline" rather than "something went wrong", so the
       * harness needs a way to produce it. `[0, null]` aborts the request the way a lost
       * network does.
       */
      if (status === 0) return route.abort('failed');

      return route.fulfill({
        status,
        contentType: 'application/json',
        body: JSON.stringify(payload),
      });
    });
  }

  /*
   * `signedOut` photographs the screens a visitor sees before any of this: no token is
   * planted and /auth/me answers 401, which is exactly what the app meets on a cold visit.
   * Without it every path redirects to the dashboard and the sign-in screen is unphotographable.
   */
  if (opts.signedOut) {
    await page.route('**/api/v1/auth/me', (route) => route.fulfill({
      status: 401,
      contentType: 'application/json',
      body: JSON.stringify({ error: 'unauthenticated', message: 'unauthenticated' }),
    }));
  }

  // A token the fixtures do not check, so the app gets past its own guard and asks the API.
  // The theme is set before the app boots, because switching it afterwards would photograph
  // the transition rather than the screen.
  const theme = opts.theme ?? 'light';
  await page.addInitScript(({ chosen, signedOut, endsInMinutes, language }) => {
    if (!signedOut) sessionStorage.setItem('premier.token', 'fixture-token');
    /*
     * The language, before the first paint.
     *
     * The app reads it from the signed-in user's preferences, so `meAs()` above is enough for
     * every screen behind the sign-in — and no use at all for the two in front of it, where
     * /auth/me answers 401 and there is no user to read. Those two came out in Arabic
     * whichever language was asked for. `premier.locale` is where the language switch writes
     * a reader's own choice, and it is read before the server's preference, so setting it
     * here photographs the screen in the language requested.
     */
    localStorage.setItem('premier.locale', language);
    // `session` photographs the end-of-session warning, which exists only when the token's
    // own expiry is close: minutes from now, the way the sign-in response writes it.
    if (endsInMinutes !== undefined) {
      sessionStorage.setItem(
        'premier.token_expires_at',
        new Date(Date.now() + endsInMinutes * 60000).toISOString(),
      );
    }
    localStorage.setItem('premier.theme', chosen);
  }, { chosen: theme, signedOut: Boolean(opts.signedOut), endsInMinutes: opts.session, language: lang });

  await page.goto(BASE + path, { waitUntil: 'networkidle' });
  // Charts animate in. Without this the picture catches them halfway.
  await page.waitForTimeout(900);

  /*
   * `type` photographs a screen in a state a person has to reach: the search dropdown is open
   * only while someone is typing into it, so it cannot be captured by loading a URL. Give it
   * a selector and the text to enter.
   */
  if (opts.type) {
    await page.fill(opts.type.selector, opts.type.text);
    await page.waitForTimeout(opts.type.settle ?? 600);
  }

  /*
   * `select` photographs a state behind a dropdown. The ranking panel is a different
   * question for every choice of grouping, and a screenshot of its default says nothing
   * about whether the other choices work. Each entry is a selector and the value to pick.
   */
  for (const step of opts.select ?? []) {
    await page.selectOption(step.selector, String(step.value));
    await page.waitForTimeout(step.settle ?? 900);
  }

  /*
   * `click` reaches the states behind an action rather than a URL: the re-authentication
   * prompt only exists after a request has been refused, so it cannot be photographed any
   * other way. Each entry is a selector, optionally with `nth` and `settle`.
   */
  for (const step of opts.click ?? []) {
    const target = typeof step === 'string' ? { selector: step } : step;
    const locator = page.locator(target.selector).nth(target.nth ?? 0);
    await locator.click();
    await page.waitForTimeout(target.settle ?? 600);
  }
  /*
   * `measure` reads the rendered DOM rather than the picture. A screenshot cannot tell you
   * that a table is wider than its container — the clipped column simply is not in the
   * frame — so a layout claim is checked here with the numbers the browser itself holds.
   * Each entry is a name and an expression evaluated in the page.
   */
  for (const [label, expression] of Object.entries(opts.measure ?? {})) {
    const value = await page.evaluate(`(() => (${expression}))()`);
    console.log(`${name} · ${label}:`, JSON.stringify(value));
  }

  /*
   * The whole scrollable page by default, because a cropped shot is how the previous audit
   * missed defects below the fold. `clip` narrows it to one element when the page is long
   * and the question is about a particular card; the element photographs itself, so this
   * stays correct in a right-to-left layout where page coordinates do not.
   */
  if (opts.clip) {
    await page.locator(opts.clip).first().screenshot({ path: join(OUT, `${name}.png`) });
  } else {
    await page.screenshot({ path: join(OUT, `${name}.png`), fullPage: true });
  }
  console.log(name, '->', join(OUT, `${name}.png`));
  await context.close();
}

await browser.close();

if (errors.length > 0) {
  console.log('--- console errors ---');
  for (const error of errors) console.log(error);
  process.exitCode = 1;
} else {
  console.log('no console errors');
}
