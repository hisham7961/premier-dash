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
 * where options may carry `viewport`, `locale` and `routes` (extra fixtures, keyed by URL
 * pattern) for one screen only.
 */
import { readFileSync } from 'node:fs';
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

const fixture = (name) => JSON.parse(readFileSync(join(FIX, name), 'utf8'));

const routes = {
  '**/api/v1/auth/me': () => fixture('me.json'),
  '**/api/v1/dashboard*': () => fixture('dashboard.json'),
  '**/api/v1/sales*': () => fixture('sales.json'),
  '**/api/v1/finance*': () => fixture('finance.json'),
  '**/api/v1/inventory*': () => fixture('inventory.json'),
  '**/api/v1/notifications/rules*': () => fixture('notification-rules.json'),
  '**/api/v1/notifications?*': () => fixture('notifications.json'),
  '**/api/v1/notifications': () => fixture('notifications.json'),
};

const targets = process.argv.slice(2).map((a) => JSON.parse(a));
if (targets.length === 0) targets.push(['dashboard', '/']);

const browser = await chromium.launch();
const errors = [];

for (const [name, path, opts = {}] of targets) {
  const context = await browser.newContext({
    viewport: opts.viewport ?? { width: 1440, height: 1100 },
    // 2, because a person looks at these. Use 1 for a measurement in pixels.
    deviceScaleFactor: 2,
    // Arabic is the default locale of the product, so it is the default here too.
    locale: opts.locale ?? 'ar',
  });
  const page = await context.newPage();
  page.on('console', (m) => { if (m.type() === 'error') errors.push(`${name}: ${m.text()}`); });
  page.on('pageerror', (e) => errors.push(`${name}: ${e.message}`));

  for (const [pattern, body] of Object.entries({ ...routes, ...(opts.routes ?? {}) })) {
    await page.route(pattern, (route) => route.fulfill({
      status: 200,
      contentType: 'application/json',
      body: JSON.stringify(typeof body === 'function' ? body() : body),
    }));
  }

  // A token the fixtures do not check, so the app gets past its own guard and asks the API.
  await page.addInitScript(() => {
    sessionStorage.setItem('premier.token', 'fixture-token');
    localStorage.setItem('premier.theme', 'light');
  });

  await page.goto(BASE + path, { waitUntil: 'networkidle' });
  // Charts animate in. Without this the picture catches them halfway.
  await page.waitForTimeout(900);
  await page.screenshot({ path: join(OUT, `${name}.png`), fullPage: true });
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
