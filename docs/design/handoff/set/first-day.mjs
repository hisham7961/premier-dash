// first-day.mjs PORT OUT FILE [ar|en] [dark|light]: every address of FILE in a house of first-day.sh that is served on PORT, 1440 wide: a small picture in OUT, and in OUT/seen.tsv how far down the page goes,
// how much of the first window says or shows something (in per cent), how many pieces it has, its states, and where it led
import { createRequire } from 'node:module';
import { mkdirSync, readFileSync, appendFileSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, out, file, lang = 'ar', theme = 'dark'] = process.argv.slice(2);
mkdirSync(out, { recursive: true });
const token = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens-first.json', 'utf8')).owner;
const queue = readFileSync(file, 'utf8').split('\n').map((one) => one.trim()).filter((one) => one.startsWith('/'));
const browser = await chromium.launch();
const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 0.5, locale: 'en-US', timezoneId: 'Asia/Kuwait', reducedMotion: 'reduce', bypassCSP: true });
await context.addInitScript(([t, l, th]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, [token, lang, theme]);
writeFileSync(`${out}/seen.tsv`, '');
const look = () => {
    const main = document.querySelector('main') ?? document.body, cells = new Set(); let low = 0;
    const add = (r) => { if (r.width < 2 || r.height < 2) return; low = Math.max(low, r.bottom); for (let y = Math.max(3, Math.floor(r.top / 30)); y <= Math.min(29, Math.floor((r.bottom - 1) / 30)); y++) for (let x = Math.max(0, Math.floor(r.left / 30)); x <= Math.min(47, Math.floor((r.right - 1) / 30)); x++) cells.add(x + 48 * y); };
    const walk = document.createTreeWalker(main, NodeFilter.SHOW_TEXT);
    for (let n = walk.nextNode(); n; n = walk.nextNode()) if (n.data.trim() && n.parentElement?.checkVisibility()) { const range = document.createRange(); range.selectNodeContents(n); for (const r of range.getClientRects()) add(r); }
    for (const el of main.querySelectorAll('svg, canvas, img, button, input, select, .block, .ink')) if (el.checkVisibility()) add(el.getBoundingClientRect());
    const states = [...main.querySelectorAll('[class*="state"]')].filter((el) => /(^|\s)state(\s|$|--)/.test(el.className?.baseVal ?? el.className) && el.checkVisibility()).map((el) => (el.className?.baseVal ?? el.className).replace(/\s+/g, ' ').slice(0, 40));
    return [Math.round(low), Math.round((cells.size / (48 * 27)) * 100), main.querySelectorAll('.piece, .sheet').length, states.slice(0, 3).join(' | '), location.pathname];
};
const lane = async () => {
    const page = await context.newPage();
    for (let path = queue.shift(); path; path = queue.shift()) {
        await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 25000 }).catch(() => {});
        await page.waitForTimeout(700);
        const said = await page.evaluate(look).catch((error) => [error.message.slice(0, 60)]);
        await page.screenshot({ path: `${out}/${path.replace(/^\//, '').replace(/[^a-z0-9]+/gi, '-') || 'home'}.jpg`, type: 'jpeg', quality: 60, timeout: 9000 }).catch(() => {});
        appendFileSync(`${out}/seen.tsv`, `${path}\t${said.join('\t')}\n`);
    }
};
await Promise.all([lane(), lane()]);
await browser.close();
