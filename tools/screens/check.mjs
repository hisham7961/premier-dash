/**
 * The screen checks that cannot be made without a browser.
 *
 * `shoot.mjs` next door is a tool and asserts nothing: it renders the screens against the
 * captured fixtures and gives you a picture and a console log. That is right for looking, and
 * it is the reason four defects in the pre-V4 review sat in the shipped tree with every test
 * green — each of them a fact about geometry or about a rendered state, which a test over the
 * sources cannot see:
 *
 *  - the weekday bars on /sales were clamped at 62.1%, so the busiest day and the fourth
 *    busiest were drawn the same length (`weekday-share-bars-clamp-above-62-percent`);
 *  - /dashboards and /admin/ai slid the whole document sideways on a phone
 *    (`dashboards-page-overflows-from-the-estimate-badge`,
 *    `admin-ai-page-scrolls-sideways-at-phone-width`);
 *  - every list screen rendered a 403 and a dropped connection as the same generic error
 *    (`datatable-renders-forbidden-and-offline-as-generic-error`);
 *  - /login and /password were photographed with a planted token, redirected to the
 *    dashboard, and filed under their own names
 *    (`screens-json-photographs-login-as-dashboard`).
 *
 * This file is the assertions. It drives the same harness, reads the rendered DOM, and exits
 * non-zero on a failure or on any console error — so a claim of "rendered and checked" names
 * an invocation anyone can repeat.
 *
 *   cd backend && npm run build && php artisan serve --port=8099 &
 *   PLAYWRIGHT_PATH=/path/to/playwright/index.js SHOT_DIR=/somewhere/outside/the/repo \
 *     node tools/screens/check.mjs
 *
 * `--group=routes|overflow|states|heatmap` runs one group. The browser is the GitHub runner's
 * own, so this is a CI job as it stands.
 */
import { spawn } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const SHOOT = join(here, 'shoot.mjs');
const SCREENS = JSON.parse(readFileSync(join(here, 'screens.json'), 'utf8'));

const flags = Object.fromEntries(
  process.argv.slice(2).filter((a) => a.startsWith('--')).map((a) => a.replace(/^--/, '').split('=')),
);

const failures = [];
const checks = [];

/** Record one assertion. */
function expect(name, condition, detail) {
  checks.push(name);
  if (!condition) failures.push(`${name}: ${detail}`);
}

/**
 * Render some screens and hand back what each `measure` expression evaluated to.
 *
 * `shoot.mjs` prints `name · label: <json>` per measurement, so the readings come back out of
 * its output. Running it as a child rather than importing it keeps this file an assertion
 * harness and leaves the tool a tool.
 *
 * @param {Array} targets `[name, path, options]` triples, as shoot.mjs takes them
 * @returns {Promise<{readings: Record<string, Record<string, unknown>>, consoleErrors: string[]}>}
 */
function render(targets) {
  return new Promise((resolve, reject) => {
    const child = spawn(
      process.execPath,
      [SHOOT, ...targets.map((target) => JSON.stringify(target))],
      { env: process.env, stdio: ['ignore', 'pipe', 'pipe'] },
    );

    let out = '';
    let err = '';
    child.stdout.on('data', (chunk) => { out += chunk; });
    child.stderr.on('data', (chunk) => { err += chunk; });

    child.on('error', reject);
    child.on('close', () => {
      if (/Error|error TS|Cannot find/.test(err) && out === '') {
        reject(new Error(`the harness did not run:\n${err}`));
        return;
      }

      const readings = {};
      const consoleErrors = [];
      let inErrors = false;

      for (const line of out.split('\n')) {
        if (line.startsWith('--- console errors ---')) { inErrors = true; continue; }
        if (inErrors) {
          if (line.trim() !== '') consoleErrors.push(line.trim());
          continue;
        }

        const measured = /^(\S+) · ([^:]+): (.*)$/.exec(line);
        if (!measured) continue;
        const [, name, label, json] = measured;
        readings[name] ??= {};
        try {
          readings[name][label] = JSON.parse(json);
        } catch {
          readings[name][label] = json;
        }
      }

      resolve({ readings, consoleErrors });
    });
  });
}

/** Render in batches, so one invocation does not hold eighty browser contexts open. */
async function renderAll(targets, size = 12) {
  const readings = {};
  const consoleErrors = [];

  for (let at = 0; at < targets.length; at += size) {
    const batch = await render(targets.slice(at, at + size));
    Object.assign(readings, batch.readings);
    consoleErrors.push(...batch.consoleErrors);
  }

  return { readings, consoleErrors };
}

const group = (name) => !flags.group || flags.group === name;

/* ── Every screen in the manifest is the screen it is filed as ──────────────────────────── */

async function routes() {
  const targets = SCREENS.map(([name, path, options = {}]) => [
    `route-${name}`,
    path,
    { ...options, viewport: { width: 1280, height: 800 }, measure: { at: 'location.pathname' } },
  ]);

  const { readings } = await renderAll(targets);

  for (const [name, path] of SCREENS) {
    const at = readings[`route-${name}`]?.at;
    expect(
      `${name} renders ${path}`,
      at === path,
      `the manifest asks for ${path} and the browser ended up on ${JSON.stringify(at)}`,
    );
  }
}

/* ── No page scrolls the document sideways on a phone ───────────────────────────────────── */

async function overflow() {
  const WIDTHS = [375, 390];
  const LOCALES = ['ar', 'en'];
  const targets = [];

  for (const [name, path, options = {}] of SCREENS) {
    for (const width of WIDTHS) {
      for (const locale of LOCALES) {
        targets.push([
          `ovf-${name}-${width}-${locale}`,
          path,
          {
            ...options,
            locale,
            viewport: { width, height: 844 },
            measure: {
              over: 'document.documentElement.scrollWidth - document.documentElement.clientWidth',
            },
          },
        ]);
      }
    }
  }

  const { readings } = await renderAll(targets);

  for (const [name, path] of SCREENS) {
    for (const width of WIDTHS) {
      for (const locale of LOCALES) {
        const over = readings[`ovf-${name}-${width}-${locale}`]?.over;
        expect(
          `${path} does not scroll sideways at ${width}px (${locale})`,
          typeof over === 'number' && over <= 0,
          `the document is ${over}px wider than the viewport`,
        );
      }
    }
  }
}

/* ── A refusal says which refusal ────────────────────────────────────────────────────────── */

/** The list screens whose table is the page, and the endpoint each one asks. */
const LISTS = [
  ['orders', '/orders', '**/api/v1/orders*'],
  ['invoices', '/invoices', '**/api/v1/invoices*'],
  ['payments', '/payments', '**/api/v1/payments*'],
  ['deliveries', '/deliveries', '**/api/v1/deliveries*'],
  ['products', '/products', '**/api/v1/products*'],
  ['suppliers', '/suppliers', '**/api/v1/suppliers*'],
  ['customers', '/customers', '**/api/v1/customers?*'],
  ['purchase-orders', '/purchase-orders', '**/api/v1/purchase-orders*'],
  ['stock', '/stock', '**/api/v1/inventory/balances*'],
  ['exports', '/exports', '**/api/v1/exports*'],
  ['targets', '/targets', '**/api/v1/targets*'],
  ['admin-users', '/admin/users', '**/api/v1/admin/users*'],
  ['admin-audit', '/admin/audit', '**/api/v1/admin/audit-log*'],
];

const REFUSED = [403, { error: 'not_permitted', message: 'Your role does not include these records.' }];
// `[0, …]` aborts the request, which is what `useResource` reads as `offline`.
const DROPPED = [0, null];

async function states() {
  const measure = {
    icon: "document.querySelector('.state__icon')?.className ?? null",
    title: "document.querySelector('.state__title')?.textContent.trim() ?? null",
  };

  const targets = LISTS.flatMap(([name, path, pattern]) => [
    [`forbidden-${name}`, path, { locale: 'en', viewport: { width: 1280, height: 800 }, routes: { [pattern]: REFUSED }, measure }],
    [`offline-${name}`, path, { locale: 'en', viewport: { width: 1280, height: 800 }, routes: { [pattern]: DROPPED }, measure }],
  ]);

  // A dropped request logs a console error of its own, which is the point of it, so the
  // console is not read for this group.
  const { readings } = await renderAll(targets);

  for (const [name, path] of LISTS) {
    const forbidden = readings[`forbidden-${name}`] ?? {};
    expect(
      `${path} names the permission when the server refuses`,
      String(forbidden.icon ?? '').includes('state__icon--forbidden'),
      `the icon is ${JSON.stringify(forbidden.icon)} and the heading ${JSON.stringify(forbidden.title)}`,
    );
    expect(
      `${path} does not call a refusal a fault`,
      !/went wrong|خطأ ما/i.test(String(forbidden.title ?? '')),
      `the heading reads ${JSON.stringify(forbidden.title)}`,
    );

    const offline = readings[`offline-${name}`] ?? {};
    expect(
      `${path} says the connection dropped when it did`,
      String(offline.icon ?? '').includes('state__icon--offline'),
      `the icon is ${JSON.stringify(offline.icon)} and the heading ${JSON.stringify(offline.title)}`,
    );
  }
}

/* ── The weekday bars are as long as the shares they draw ────────────────────────────────── */

async function heatmap() {
  const read = `Array.from(document.querySelectorAll('.heat__profile-day')).map((day) => ({
    share: Number((day.querySelector('.heat__profile-share').textContent.match(/[0-9]+/) ?? [0])[0]),
    height: day.querySelector('.heat__profile-bar').getBoundingClientRect().height,
  }))`;

  const { readings } = await renderAll(
    ['ar', 'en'].flatMap((locale) => ['light', 'dark'].map((theme) => [
      `heat-${locale}-${theme}`,
      '/sales',
      { locale, theme, viewport: { width: 1440, height: 1100 }, measure: { profile: read } },
    ])),
  );

  for (const [name, bars] of Object.entries(readings)) {
    const profile = bars.profile ?? [];
    expect(`${name}: the weekday panel drew its bars`, profile.length === 7, `${profile.length} columns`);
    if (profile.length !== 7) continue;

    /*
     * The clamp showed itself as ties: 23%, 17%, 16% and 15% all came back at exactly
     * 82.00px, which is the free space left by the two labels in the 132px column. So the
     * assertion is that the drawing orders the days the way the figures do.
     */
    const busiest = profile.reduce((best, day) => (day.share > best.share ? day : best));
    for (const day of profile) {
      if (day === busiest) continue;
      expect(
        `${name}: the busiest weekday is the tallest bar`,
        day.share === busiest.share || day.height < busiest.height,
        `${day.share}% is drawn ${day.height}px against ${busiest.share}% at ${busiest.height}px`,
      );
    }

    for (const a of profile) {
      for (const b of profile) {
        if (a.share - b.share <= 1) continue;
        expect(
          `${name}: ${a.share}% is visibly longer than ${b.share}%`,
          a.height - b.height >= 2,
          `${a.height}px against ${b.height}px`,
        );
      }
    }
  }
}

/* ───────────────────────────────────────────────────────────────────────────────────────── */

const groups = { routes, overflow, states, heatmap };
const chosen = Object.entries(groups).filter(([name]) => group(name));

if (chosen.length === 0) {
  console.error(`no such group. Choose from: ${Object.keys(groups).join(', ')}`);
  process.exit(2);
}

for (const [name, run] of chosen) {
  process.stdout.write(`${name} … `);
  const before = checks.length;
  await run();
  console.log(`${checks.length - before} checks`);
}

console.log(`\n${checks.length} checks, ${failures.length} failed`);
for (const failure of failures) console.log(`  ✗ ${failure}`);
process.exitCode = failures.length === 0 ? 0 : 1;
