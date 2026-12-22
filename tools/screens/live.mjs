/**
 * Photograph screens against a running application and its real API.
 *
 * `shoot.mjs` answers the API from captured fixtures, which is right for a screen whose payload is
 * settled. The Legal Center's screens are still being built, and a fixture photographs the payload
 * somebody captured rather than the one the server sends. This signs in with a token from
 * `demo/legal.php` and lets every request through.
 *
 *   SHOT_TOKENS=/somewhere/tokens.json SHOT_DIR=/somewhere/shots \
 *     node tools/screens/live.mjs '["entities","/legal/entities"]' '["tax","/legal/tax-position",{"as":"reader"}]'
 *
 * Each screen is taken in Arabic and English, light and dark, on a desktop and a phone, unless its
 * options narrow it: `locales`, `themes`, `sizes` (`desktop`, `phone`), `as` (`owner`, `reader`),
 * `click` and `select` as in `shoot.mjs`. A state the demo data is never in is asked for by name:
 * `"answers":{"/legal/sources":403}` for a refusal, or a body in place of the number. It exits non-zero on a console error, on an API answer of
 * 4xx or 5xx, and where the page is wider than the window, which are the parts a machine can judge.
 */
import { mkdirSync, readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';

const BASE = process.env.SHOT_BASE ?? 'http://127.0.0.1:8099';
const OUT = process.env.SHOT_DIR ?? join(process.cwd(), 'shots');
const tokens = JSON.parse(readFileSync(process.env.SHOT_TOKENS, 'utf8'));
// `require` rather than `import`, because a browser installed for every project is found on
// `NODE_PATH`, which only `require` reads.
const { chromium } = createRequire(import.meta.url)(process.env.PLAYWRIGHT_PATH ?? 'playwright');
const SIZES = { desktop: { width: 1440, height: 1000 }, phone: { width: 390, height: 844 } };

mkdirSync(OUT, { recursive: true });

const browser = await chromium.launch();
const faults = [];

for (const [name, path, opts = {}] of process.argv.slice(2).map((a) => JSON.parse(a))) {
  for (const locale of opts.locales ?? ['ar', 'en']) {
    for (const theme of opts.themes ?? ['light', 'dark']) {
      for (const size of opts.sizes ?? ['desktop', 'phone']) {
        const shot = `${name}-${locale}-${theme}-${size}`;
        const context = await browser.newContext({
          viewport: SIZES[size], locale, deviceScaleFactor: opts.scale ?? 1, reducedMotion: 'reduce',
        });
        const page = await context.newPage();

        const wanted = (address) => new URL(address, BASE).pathname.replace('/api/v1', '') in (opts.answers ?? {});
        page.on('console', (m) => { if (m.type() === 'error' && !wanted(m.location().url)) faults.push(`${shot}: ${m.text()}`); });
        page.on('pageerror', (e) => faults.push(`${shot}: ${e.message}`));
        page.on('response', (r) => {
          if (r.url().includes('/api/') && r.status() >= 400 && !wanted(r.url())) {
            faults.push(`${shot}: ${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}`);
          }
        });

        for (const [asked, answer] of Object.entries(opts.answers ?? {})) {
          await page.route((url) => url.pathname === `/api/v1${asked}`, (route) => route.fulfill(typeof answer === 'number'
            ? { status: answer, json: { message: 'Asked for by the photographer' } }
            : { json: answer }));
        }

        await page.addInitScript(({ token, language, chosen }) => {
          sessionStorage.setItem('premier.token', token);
          localStorage.setItem('premier.locale', language);
          localStorage.setItem('premier.theme', chosen);
        }, { token: tokens[opts.as ?? 'owner'], language: locale, chosen: theme });

        await page.goto(BASE + path, { waitUntil: 'networkidle' });
        await page.waitForTimeout(opts.settle ?? 500);

        for (const step of opts.select ?? []) {
          await page.selectOption(step.selector, String(step.value));
          await page.waitForTimeout(700);
        }
        for (const step of opts.click ?? []) {
          await page.locator(typeof step === 'string' ? step : step.selector).nth(step.nth ?? 0).click();
          await page.waitForTimeout(700);
        }

        const wide = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
        if (wide > 1) faults.push(`${shot}: the page is ${wide}px wider than the window`);

        await page.screenshot({ path: join(OUT, `${shot}.png`), fullPage: true });
        console.log(shot);
        await context.close();
      }
    }
  }
}

await browser.close();

if (faults.length > 0) {
  console.log('--- faults ---');
  for (const fault of [...new Set(faults)]) console.log(fault);
  process.exitCode = 1;
}
