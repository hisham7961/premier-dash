// snap.mjs — pictures of named pages of a running tree, quickly.
// node snap.mjs --port=8501 --out=DIR [--as=owner] [--scale=1] [--moving] JOB…
// --filters='{"range":"this_year"}' sets the period (or companies) of the filter every page of figures shares.
// A JOB is NAME|PATH|locale-theme-width[-height][|full][|click:SELECTOR…], e.g. "home|/|ar-light-1440|full"
// A press saves nothing: what would be written is held back and named, unless --saves lets it through.
// Several corners at once: "home|/|ar-light-1440,ar-dark-1440,en-light-390,ar-light-390". --sheet=FILE.jpg lays all of them on one picture (sheet.py).
import { mkdirSync, readFileSync, writeFileSync, existsSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
const args = process.argv.slice(2);
const opt = (name, other) => (args.find((a) => a.startsWith(`--${name}=`)) ?? `--${name}=${other}`).split('=').slice(1).join('=');
const out = opt('out', 'snaps'), base = `http://127.0.0.1:${opt('port', '8501')}`, scale = Number(opt('scale', '1')), moving = args.includes('--moving');
mkdirSync(out, { recursive: true });
const tokens = JSON.parse(readFileSync(opt('tokens', '/tmp/premier-v4/tmp/design/tokens.json'), 'utf8'));
// A tree that is served by its development server (dev.sh) hands out its parts from another port, which the policy of the page does not name.
const dev = await fetch(`${base}/`).then((r) => r.text()).then((t) => t.includes('/@vite/client')).catch(() => false);
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
// The release before asks a font server for its letters; they are handed over from a folder.
const S = '/tmp/premier-v4', hand = existsSync(`${S}/tmp/design/letters/fonts.css`) ? (await import(`${S}/wt/design/tools/screens/tour/letters.mjs`)).letters(`${S}/tmp/design/letters`) : null;
// What the lead has to say to whoever builds is said here once to each (loud.sh does the same).
for (const [about, file] of [['all', 'design'], [`port ${opt('port', '')}`, `port-${opt('port', '')}`]]) {
    try { const note = readFileSync(`${S}/tmp/machine/notes/${file}.txt`, 'utf8'); writeFileSync(`${S}/tmp/machine/told/port-${opt('port', '')}.${file}.${note.length}`, '', { flag: 'wx' }); console.log(`FROM THE LEAD to ${about} (said once): ${note}`); } catch { /* nothing to say, or said */ }
}
// Three look at a time, and the others wait their turn: each is done sooner so, and no page is pictured half drawn.
await (await import('./turn.mjs')).turn('look', 3);
const browser = await chromium.launch();
const jobs = args.filter((a) => !a.startsWith('--')).map((a) => a.split('|')).flatMap(([name, path, corners, ...rest]) => corners.split(',').map((corner) => [name, path, corner, ...rest]));
const files = jobs.map(([name, , corner]) => join(out, `${name}.${corner}.${opt('type', 'png')}`));
let bad = 0;
// One window for each corner: what the first page fetched of the program is there for the next.
const windows = new Map();
const windowOf = (corner) => {
    const [locale, , w, h] = corner.split('-'), width = Number(w), phone = width < 600, height = Number(h ?? (phone ? 844 : 900));
    if (!windows.has(corner)) windows.set(corner, browser.newContext({ bypassCSP: dev, viewport: { width, height }, locale, deviceScaleFactor: scale, reducedMotion: moving ? 'no-preference' : 'reduce', hasTouch: phone }).then(async (context) => { if (hand && !dev) await hand(context); return context; }));
    return windows.get(corner);
};
/** Runs in the browser: whether the page has come, with words on it and nothing on it that says it is still under way. */
const isThere = () => { const main = document.querySelector('main, [role="dialog"], form'); return Boolean(main?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()); };
async function one([name, path, corner, ...rest]) {
    const [locale, theme, w, h] = corner.split('-');
    const width = Number(w), phone = width < 600, height = Number(h ?? (phone ? 844 : 900));
    const context = await windowOf(corner);
    const page = await context.newPage(); const said = new Set();
    page.on('pageerror', (e) => said.add(e.message.slice(0, 140)));
    page.on('console', (m) => { if (m.type() === 'error') said.add(m.text().slice(0, 140)); });
    page.on('response', (r) => { if (r.url().includes('/api/') && r.status() >= 400) said.add(`${r.status()} ${new URL(r.url()).pathname}`); });
    await page.addInitScript(({ t, l, th, f }) => { localStorage.clear(); if (t) sessionStorage.setItem('premier.token', t); if (f) sessionStorage.setItem('premier.filters', f); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, { t: opt('as', 'owner') === 'guest' ? null : tokens[opt('as', 'owner')], l: locale, th: theme, f: opt('filters', '') });
    if (/^file:|^http/.test(path)) await page.goto(path, { waitUntil: 'networkidle', timeout: 60000 }).catch((e) => said.add(e.message.slice(0, 90)));
    else await page.goto(base + path, { waitUntil: 'networkidle', timeout: 60000 }).catch((e) => said.add(e.message.slice(0, 90)));
    if (!/^file:|^http/.test(path)) await page.waitForFunction(isThere, null, { timeout: 40000, polling: 200 }).catch(() => said.add('still on its way after 40 seconds'));
    await page.waitForTimeout(Number(opt("wait", moving ? 1600 : 700)));
    if (!args.includes('--saves') && rest.some((s) => s.startsWith('click:'))) await page.route((url) => url.pathname.startsWith('/api/'), (route) => {
        const [method, at] = [route.request().method(), new URL(route.request().url()).pathname];
        if (['GET', 'HEAD', 'OPTIONS'].includes(method) || at.endsWith('/query')) return route.continue();
        said.add(`held back: ${method} ${at}`); return route.abort();
    });
    for (const step of rest.filter((s) => s.startsWith('click:'))) { await page.locator(step.slice(6)).first().click({ timeout: 4000 }).catch(() => said.add(`cannot press ${step.slice(6)}`)); await page.waitForTimeout(700); }
    const tall = await page.evaluate(() => ({ h: document.documentElement.scrollHeight, over: document.documentElement.scrollWidth - innerWidth }));
    const file = join(out, `${name}.${corner}.${opt('type', 'png')}`);
    await page.screenshot({ path: file, fullPage: rest.includes('full'), type: opt('type', 'png') === 'jpg' ? 'jpeg' : 'png', ...(rest.includes('full') ? { clip: { x: 0, y: 0, width, height: Math.min(tall.h, 5200) } } : {}) });
    if (tall.over > 1) said.add(`wider than the window by ${tall.over}`);
    console.log(file, `${width}x${tall.h}`, [...said].join(' | ')); if (said.size) bad += 1;
    await page.close();
}
const queue = [...jobs];
await Promise.all([1, 2].map(async () => { while (queue.length) await one(queue.shift()).catch((e) => { bad += 1; console.log(e.message.slice(0, 200)); }); }));
await browser.close();
if (opt('sheet', '')) { const { execFileSync } = await import('node:child_process'); console.log(execFileSync('python3', [new URL('./sheet.py', import.meta.url).pathname, opt('sheet', ''), ...files.filter((f) => existsSync(f))], { encoding: 'utf8' }).trim()); }
process.exit(bad ? 1 : 0);
