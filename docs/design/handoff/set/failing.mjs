// node failing.mjs PORT OUTDIR "NAME|PATH|API-PATH|corner,corner" …: a page as it stands while one of its answers fails (500). An API-PATH that begins with ~ is a pattern; `-` lets everything answer and prints what the page asks. Writes nothing: whatever is not a GET is held back.
import { readFileSync, mkdirSync } from 'node:fs';
import { createRequire } from 'node:module';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, out, ...jobs] = process.argv.slice(2);
mkdirSync(out, { recursive: true });
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const browser = await chromium.launch();
const all = jobs.flatMap((job) => { const [name, path, api, corners] = job.split('|').map((part) => part.replaceAll('¦', '|')); return corners.split(',').map((corner) => async () => {
    const [locale, theme, width] = corner.split('-');
    const context = await browser.newContext({ viewport: { width: Number(width), height: 900 }, bypassCSP: true });
    const page = await context.newPage();
    await page.addInitScript(({ t, l, th }) => { localStorage.clear(); sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, { t: tokens.owner, l: locale, th: theme });
    await page.route((url) => url.pathname.startsWith('/api/'), (route) => {
        const at = new URL(route.request().url()).pathname.replace('/api/v1', '');
        if (api === '-' && route.request().method() === 'GET') console.log(name, at);
        if (api.startsWith('~') ? new RegExp(api.slice(1)).test(at) : at === api) return route.fulfill({ status: 500, contentType: 'application/json', body: JSON.stringify({ message: 'Something went wrong.' }) });
        return route.request().method() === 'GET' ? route.continue() : route.abort();
    });
    await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {});
    await page.waitForTimeout(900);
    await page.screenshot({ path: `${out}/${name}.${corner}.png` });
    await context.close();
}); });
// Three at a time: the machine is shared.
for (let n = 0; n < all.length; n += 3) await Promise.all(all.slice(n, n + 3).map((one) => one()));
await browser.close();
