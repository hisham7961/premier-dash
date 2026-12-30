// Which names in the row of pages take three lines on a phone: node names390.mjs PORT LOCALE [W] < addresses. One page load, then the router's own ways.
import { readFileSync } from 'node:fs'; import { createRequire } from 'node:module';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, locale, w = '390'] = process.argv.slice(2); const token = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')).owner;
const paths = readFileSync(0, 'utf8').split('\n').filter(Boolean);
const browser = await chromium.launch(); const context = await browser.newContext({ bypassCSP: true, viewport: { width: Number(w), height: 844 }, locale, reducedMotion: 'reduce' });
await context.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', 'light'); }, [token, locale]);
const page = await context.newPage();
await page.route('**/api/v1/me/preferences**', (route) => route.request().method() === 'GET' ? route.continue() : route.fulfill({ status: 200, body: '{}' }));
await page.goto(`http://127.0.0.1:${port}/`, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {});
await page.evaluate((l) => { document.documentElement.lang = l; }, locale);
const said = new Set();
for (const path of paths) {
    const r = await page.evaluate(async (to) => {
        const router = document.querySelector('#app').__vue_app__.config.globalProperties.$router;
        await Promise.race([router.push(to).catch(() => {}), new Promise((ok) => setTimeout(ok, 8000))]);
        await new Promise((ok) => setTimeout(ok, 260));
        const els = [...document.querySelectorAll('.pages--one .drop__opener, .pages .center__switch, .pages [data-switch] , .center .drop__opener')].filter((el) => el.checkVisibility());
        return [...new Set(els)].map((el) => { const b = el.getBoundingClientRect(); const line = parseFloat(getComputedStyle(el).lineHeight) || 18; const range = document.createRange(); range.selectNodeContents(el); const tops = new Set([...range.getClientRects()].filter((c) => c.width > 4 && c.height > 8).map((c) => Math.round(c.top))); return { words: el.innerText.replace(/\s+/g, ' ').trim(), high: Math.round(b.height), wide: Math.round(b.width), lines: tops.size }; });
    }, path);
    for (const one of r) if (one.high > 42) { const key = `${one.words}|${one.high}|${one.wide}`; if (!said.has(key)) { said.add(key); console.log([path, one.words, `${one.wide}×${one.high}`].join('\t')); } }
}
console.log('looked at', paths.length);
await browser.close();
