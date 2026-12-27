/*
 * Opens each page as one person and presses everything on it that can be pressed, one at a time.
 * Prints what the server refused. For an adviser from outside nothing may be printed but 404 of a
 * record that is not there and 409 of a file that waits: each refusal stands in a log of the business.
 *
 *   SHOT_BASE=http://127.0.0.1:PORT SHOT_TOKENS=TOKENS.json node press.mjs LIST.json adviser
 *
 * LIST.json is the list of tour.mjs: [name, address]. A form that asks for more is only opened.
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
const { chromium } = createRequire(import.meta.url)('playwright');
const [list, who] = process.argv.slice(2);
const base = process.env.SHOT_BASE;
const token = JSON.parse(readFileSync(process.env.SHOT_TOKENS, 'utf8'))[who];
const pages = JSON.parse(readFileSync(list, 'utf8'));
const browser = await chromium.launch();
const refused = new Map();
const parts = 'main button:visible, main summary:visible, main [role=tab]:visible';
await Promise.all([0, 1, 2, 3].map(async (lane) => {
    const context = await browser.newContext({ viewport: { width: 1440, height: 1000 }, reducedMotion: 'reduce' });
    await context.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'en'); }, token);
    const page = await context.newPage();
    let doing = '';
    page.on('response', (r) => { if (r.url().includes('/api/') && r.status() >= 400 && r.status() !== 422) { const k = `${doing}: ${r.request().method()} ${new URL(r.url()).pathname} ${r.status()}`; refused.set(k, (refused.get(k) ?? 0) + 1); } });
    const open = async (address) => { await page.goto(base + address, { waitUntil: 'networkidle' }); await page.waitForTimeout(500); };
    for (let i = lane; i < pages.length; i += 4) {
        const [name, address] = pages[i];
        doing = name; await open(address);
        const words = [...new Set((await page.locator(parts).allInnerTexts()).map((x) => x.trim()).filter(Boolean))].slice(0, 25);
        for (const word of words) {
            doing = `${name} [${word.replace(/\s+/g, ' ').slice(0, 40)}]`;
            const one = page.locator(parts).filter({ hasText: word }).first();
            if (!await one.isEnabled({ timeout: 800 }).catch(() => false)) continue;
            await one.click({ timeout: 1500 }).catch(() => {}); await page.waitForTimeout(500);
            if (await page.locator('[role=dialog]').count() > 0 || new URL(page.url()).pathname !== new URL(base + address).pathname) await open(address);
        }
    }
}));
for (const [what, times] of refused) console.log(times, what);
console.log(`${pages.length} pages, ${refused.size} refusals`);
await browser.close();
