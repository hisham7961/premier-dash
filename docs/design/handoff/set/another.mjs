// another.mjs --port=N --pages=FILE [--part=1/4] [--workers=4] [--shown] [/path …]: on every page that lets one choose a company, chooses another and asks whether the page then says what a fresh opening of that address says, and whether it asked the server for the company chosen.
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
const { onThatDay } = await import((process.env.TREE ?? process.cwd()) + '/tools/screens/looks/day.mjs');
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const arg = (name, or) => process.argv.find((one) => one.startsWith(`--${name}=`))?.split('=').slice(1).join('=') ?? or;
const port = arg('port', 8560), token = JSON.parse(readFileSync(arg('tokens', '/tmp/premier-v4/tmp/design/tokens.json'), 'utf8'))[arg('reader', 'owner')];
let pages = process.argv.slice(2).filter((one) => one.startsWith('/'));
if (arg('pages')) pages.push(...readFileSync(arg('pages'), 'utf8').split('\n').map((one) => one.trim().split(/\s+/)[0]).filter((one) => one.startsWith('/')));
pages = [...new Set(pages)];
const [part, of] = arg('part', '1/1').split('/').map(Number); pages = pages.filter((_, at) => at % of === part - 1);
const browser = await chromium.launch();
const isThere = () => Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility());
const lines = () => { const main = document.querySelector('main') ?? document.body; return main.innerText.replace(/[\u2066-\u2069\u200e\u200f]/g, '').split('\n').map((one) => one.replace(/\s+/g, ' ').trim()).filter((one) => one && !/\b(just now|seconds? ago|minutes? ago)\b/i.test(one)); };
const choosers = () => [...document.querySelectorAll('select')].filter((el) => el.checkVisibility() && !el.disabled && !el.closest('dialog')).map((el, n) => {
    el.dataset.chooser = String(n); const label = (el.labels?.[0]?.innerText ?? el.getAttribute('aria-label') ?? '').split('\n')[0].trim();
    return { n, label, value: el.value, options: [...el.options].filter((one) => !one.disabled && one.value && one.value !== el.value).map((one) => ({ value: one.value, text: one.text.trim() })) };
}).filter((one) => /compan|entity|office|house|books of/i.test(one.label) && one.options.length > 0);
// A page is at rest when it has asked the server nothing for 600 ms, and nothing on it says that it waits.
const settle = async (page) => { const end = Date.now() + 45000; while (Date.now() < end) { const quiet = page.under.size === 0 && Date.now() - page.last > 600; if (quiet && await page.evaluate(isThere).catch(() => false)) return; await page.waitForTimeout(120); } };
const watch = (page) => { page.under = new Set(); page.last = Date.now(); page.on('request', (ask) => { page.under.add(ask); page.last = Date.now(); }); for (const end of ['requestfinished', 'requestfailed']) page.on(end, (ask) => { page.under.delete(ask); page.last = Date.now(); }); return page; };
const read = async (page) => { const tall = await page.evaluate(() => document.documentElement.scrollHeight); for (let at = 0; at < Math.min(tall, 24000); at += 1000) { await page.evaluate((y) => scrollTo(0, y), at); await page.waitForTimeout(60); } page.last = Date.now(); await settle(page); await page.evaluate(() => scrollTo(0, 0)); await page.waitForTimeout(80); return page.evaluate(lines); };
const open = async (context, path) => { const page = watch(await context.newPage()); await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 }); await settle(page); return page; };
let chosen = 0, differ = 0; const without = [];
const one = async (path) => {
    const context = await browser.newContext({ bypassCSP: true, locale: 'en', reducedMotion: 'reduce', viewport: { width: 1440, height: 1200 } });
    await context.addInitScript({ content: onThatDay(arg('now', '2027-01-01T06:00:00Z')) });
    await context.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'en'); localStorage.setItem('premier.theme', 'dark'); }, token);
    try {
        const page = await open(context, path), found = await page.evaluate(choosers);
        if (found.length === 0) { without.push(path); return; }
        for (const one of found.slice(0, 2)) {
            // The one chosen is the last that can be: the first beside the present one is often "all of them".
            const to = one.options.find((some) => /^\d+$/.test(some.value)) ?? one.options[0], asked = [];
            const note = (ask) => { const url = new URL(ask.url()); if (url.pathname.startsWith('/api/')) asked.push(`${ask.method()} ${url.pathname.replace('/api/v1', '')}${decodeURIComponent(url.search)}`); };
            const before = await page.evaluate(lines); page.on('request', note);
            await page.selectOption(`select[data-chooser="${one.n}"]`, to.value); page.last = Date.now(); await settle(page); page.off('request', note);
            const at = await page.evaluate(() => location.pathname + location.search), now = await read(page);
            const fresh = await open(context, at), then = await read(fresh); await fresh.close();
            const only = (a, b) => { const left = [...b]; return a.filter((line) => { const i = left.indexOf(line); if (i < 0) return true; left.splice(i, 1); return false; }); };
            const stale = only(now, then), missing = only(then, now), isSame = now.join('\n') === before.join('\n'); chosen += 1;
            if (stale.length + missing.length > 0 || asked.length === 0) { differ += 1; console.log(`## ${path} · ${one.label} → ${to.text.slice(0, 40)} · ${at}\n   asked ${asked.length}: ${asked.slice(0, 4).join(' | ').slice(0, 300)}${isSame ? '\n   the page says the same as before' : ''}\n   only after the choice ${stale.length}: ${stale.slice(0, 5).join(' ‖ ').slice(0, 320)}\n   only when opened anew ${missing.length}: ${missing.slice(0, 5).join(' ‖ ').slice(0, 320)}`); }
            if (at.split('?')[0] !== path.split('?')[0]) break; // The choice has led to another page: what else is chosen there belongs to that one.
            await page.evaluate(choosers);
        }
        await page.close();
    } catch (error) { console.log(`## ${path}: ${error.message.split('\n')[0]}`); } finally { await context.close(); }
};
// --shown: the same for what stands over every page, the companies shown and the days: chosen in their sheet, and the page then beside itself loaded anew.
const SHOWN = [['companies', arg('company', 'Cedarline Trading FZ')], ['days', arg('days', 'Last quarter')]];
const shown = async (path) => {
    const context = await browser.newContext({ bypassCSP: true, locale: 'en', reducedMotion: 'reduce', viewport: { width: 1440, height: 1200 } });
    await context.addInitScript({ content: onThatDay(arg('now', '2027-01-01T06:00:00Z')) });
    await context.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'en'); localStorage.setItem('premier.theme', 'dark'); }, token);
    try {
        const page = await open(context, path), pill = page.locator('.scope > .pill').first();
        if (!await pill.isVisible().catch(() => false)) { without.push(path); return; }
        for (const [what, name] of SHOWN) {
            const asked = [], note = (ask) => { const url = new URL(ask.url()); if (url.pathname.startsWith('/api/')) asked.push(`${ask.method()} ${url.pathname.replace('/api/v1', '')}${decodeURIComponent(url.search)}`); };
            const before = await read(page);
            await pill.click(); const press = page.locator('.preset', { hasText: new RegExp(`^\\s*${name}\\s*$`) }).first();
            await press.waitFor({ state: 'visible', timeout: 8000 }); await press.click(); page.on('request', note);
            await page.getByRole('button', { name: 'Apply', exact: true }).click(); page.last = Date.now(); await settle(page); page.off('request', note);
            const at = await page.evaluate(() => location.pathname + location.search), now = await read(page);
            page.last = Date.now(); await page.reload({ waitUntil: 'domcontentloaded' }); await settle(page); const then = await read(page);
            const only = (a, b) => { const left = [...b]; return a.filter((line) => { const i = left.indexOf(line); if (i < 0) return true; left.splice(i, 1); return false; }); };
            const stale = only(now, then), missing = only(then, now); chosen += 1;
            if (stale.length + missing.length > 0) { differ += 1; console.log(`## ${path} · ${what} → ${name} · ${at}\n   asked ${asked.length}: ${asked.slice(0, 4).join(' | ').slice(0, 300)}${now.join() === before.join() ? '\n   the page says the same as before' : ''}\n   only after the choice ${stale.length}: ${stale.slice(0, 5).join(' ‖ ').slice(0, 320)}\n   only when loaded anew ${missing.length}: ${missing.slice(0, 5).join(' ‖ ').slice(0, 320)}`); }
        }
    } catch (error) { console.log(`## ${path}: ${error.message.split('\n')[0]}`); } finally { await context.close(); }
};
const go = process.argv.includes('--shown') ? shown : one;
const queue = [...pages]; await Promise.all(Array.from({ length: Number(arg('workers', 4)) }, async () => { while (queue.length) await go(queue.shift()); }));
await browser.close(); console.log(`${pages.length} pages, ${pages.length - without.length} with a choice, ${chosen} choices, ${differ} differ`);
