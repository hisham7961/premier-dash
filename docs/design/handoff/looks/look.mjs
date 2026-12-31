// look.mjs OUT.jpg 'NAME|PATH|corner,corner|press;press|imp.mjs?state' ... : pictures one after another, answers handed in by a file of states.
// A press is a selector; 'js:...' runs in the page; the last part exports `answers(state)` => [[regex, body or fn(url, answer), status?]].
import { createRequire } from 'node:module';
import { readFileSync, mkdirSync } from 'node:fs';
import { execFileSync } from 'node:child_process';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
const here = dirname(fileURLToPath(import.meta.url)), [sheet, ...jobs] = process.argv.slice(2).filter((a) => !a.startsWith('--'));
const opt = (n, o) => (process.argv.find((a) => a.startsWith(`--${n}=`)) ?? `--${n}=${o}`).split('=').slice(1).join('=');
const base = `http://127.0.0.1:${opt('port', '8520')}`, tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
if (opt('turn', '1') === '1') await (await import('/tmp/premier-v4/tools/turn.mjs')).turn('look', 3);
const browser = await chromium.launch({ args: ['--renderer-process-limit=1', '--disable-gpu', '--js-flags=--max-old-space-size=700'] });
mkdirSync(join(here, 'out'), { recursive: true });
const files = [];
for (const job of jobs) {
  const [name, path, corners, presses = '', stub = ''] = job.split('|');
  for (const corner of corners.split(',')) {
    const [locale, theme, w, h] = corner.split('-'), width = Number(w), phone = width < 600, height = Number(h ?? (phone ? 844 : 900)), said = new Set();
    for (let turn = 0; turn < 3; turn += 1) {
      const context = await browser.newContext({ bypassCSP: true, viewport: { width, height }, locale, reducedMotion: 'reduce', hasTouch: phone });
      try {
        const page = await context.newPage(); said.clear();
        page.on('pageerror', (e) => said.add(e.message.slice(0, 200)));
        page.on('console', (m) => { if (m.type() === 'error') said.add(m.text().slice(0, 200)); });
        if (stub) {
          const [file, state] = stub.split('?'), { answers } = await import(join(here, file));
          await page.route((u) => u.pathname.includes('/api/'), async (route) => {
            const url = new URL(route.request().url()), hit = (await answers(state)).find(([re]) => re.test(url.pathname + url.search));
            if (!hit) return route.continue();
            let body = hit[1];
            if (typeof body === 'function') { const real = await route.fetch().catch(() => null); body = await body(url, real ? await real.json().catch(() => null) : null); }
            if (body === 'never') return undefined;
            return route.fulfill({ status: hit[2] ?? 200, contentType: 'application/json', body: JSON.stringify(body) });
          });
        }
        await page.addInitScript(({ t, l, th }) => { localStorage.clear(); sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, { t: tokens[opt('as', 'owner')], l: locale, th: theme });
        await page.goto(base + path, { waitUntil: 'domcontentloaded', timeout: 60000 });
        await page.waitForFunction(() => { const m = document.querySelector('main'); return Boolean(m?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()); }, null, { timeout: Number(opt('for', 40000)), polling: 200 }).catch(() => said.add('still on its way'));
        await page.waitForTimeout(900);
        for (const press of presses.split(';').filter(Boolean)) {
          if (press.startsWith('js:')) console.log(name, corner, JSON.stringify(await page.evaluate(press.slice(3)))); else await page.locator(press).first().click({ timeout: 4000 }).catch(() => said.add(`cannot press ${press}`));
          await page.waitForTimeout(600);
        }
        const tall = await page.evaluate(() => ({ h: document.documentElement.scrollHeight, over: document.documentElement.scrollWidth - innerWidth }));
        const file = join(here, 'out', `${name}.${corner}.png`), full = !presses || opt('full', '0') === '1';
        await page.screenshot({ path: file, fullPage: full, ...(full ? { clip: { x: 0, y: 0, width, height: Math.min(tall.h, 4200) } } : {}) });
        if (tall.over > 1) said.add(`wider by ${tall.over}`);
        files.push(file); console.log(file, `${width}x${tall.h}`, [...said].join(' | '));
        await context.close(); break;
      } catch (e) { console.log(name, corner, 'again:', e.message.split('\n')[0].slice(0, 120)); await context.close().catch(() => null); await new Promise((r) => setTimeout(r, 4000)); }
    }
  }
}
await browser.close();
if (files.length) execFileSync('python3', ['/tmp/premier-v4/tools/sheet.py', sheet, ...files]);
