// raised.mjs PORT WIDTH LANG LIST [OUT] : opens every address of LIST, waits until the page has come, and names those where the page itself raised a fault, an answer of 500 or more came, or nothing came in 45 s. Ends with "done N".
// Env TOKENS=file, AS=reader, WORKERS=2. What a page of a real person raised stands in the house's own log: platform_error_groups, platform_error_events.
import { createRequire } from 'node:module'; import { appendFileSync, readFileSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, width, locale, list, out] = process.argv.slice(2);
const who = JSON.parse(readFileSync(process.env.TOKENS ?? '/tmp/premier-v4/tmp/design/tokens.json', 'utf8'))[process.env.AS ?? 'owner'];
const paths = readFileSync(list, 'utf8').split('\n').map((line) => line.split('\t')[0].trim()).filter((line) => line.startsWith('/'));
const isHand = Number(width) < 600;
if (out) writeFileSync(out, '');
const say = (line) => { console.log(line); if (out) appendFileSync(out, `${line}\n`); };
const browser = await chromium.launch();
let opened = 0;
await Promise.all(Array.from({ length: Number(process.env.WORKERS ?? 2) }, async () => {
    const context = await browser.newContext({ viewport: { width: Number(width), height: 900 }, isMobile: isHand, hasTouch: isHand });
    await context.addInitScript(([token, l]) => { sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', l); }, [who.token ?? who, locale]);
    for (let path = paths.shift(); path; path = paths.shift()) {
        const page = await context.newPage(), raised = new Set();
        page.on('pageerror', (error) => raised.add(error.message.slice(0, 160)));
        page.on('console', (one) => { if (one.type() === 'error' && !/Permissions-Policy|Failed to load resource/.test(one.text())) raised.add(one.text().split('\n')[0].slice(0, 160)); });
        page.on('response', (one) => { if (one.status() >= 500) raised.add(`${one.status()} ${new URL(one.url()).pathname}`); });
        await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch((error) => raised.add(error.message.split('\n')[0]));
        await page.waitForFunction(() => (document.querySelector('main')?.innerText ?? '').length > 60 && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()), null, { timeout: 45000 }).catch(() => raised.add('did not come in 45 s'));
        await page.waitForTimeout(500);
        if (raised.size > 0) say(`${path}\t${[...raised].join(' || ')}`);
        opened++; await page.close();
    }
    await context.close();
}));
say(`done ${opened}`); await browser.close();
