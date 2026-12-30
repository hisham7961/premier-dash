/*
 * What axe-core says of the pages as they stand: names, roles, order, contrast, what a keyboard reaches. A second pair of eyes beside the
 * judge of the tour (`tour/judge.mjs`), written by others.
 *
 *   node tools/screens/access.mjs --axe=/path/axe-core/axe.min.js --port=8590 --tokens=/path/tokens.json [--as=owner] [--corners=ar-dark-1440,en-light-390] /legal /finance …
 *   … --pages=FILE     addresses one a line
 *   … --now=2026-12-30T06:00:00Z   the day of the world that is shown
 *   … --press='.bar__map'   presses this before it looks, for a dialog
 *
 * Axe is no part of the product and is fetched by whoever runs this. It prints each kind once, with how often, where first, and on how many pages.
 */
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
import { onThatDay } from './looks/day.mjs';

const args = process.argv.slice(2);
const opt = (name, other) => args.find((one) => one.startsWith(`--${name}=`))?.slice(name.length + 3) ?? other;
const { chromium } = createRequire(opt('playwright', '/opt/node22/lib/node_modules/'))('playwright');
const [axe, tokens] = [readFileSync(opt('axe'), 'utf8'), JSON.parse(readFileSync(opt('tokens'), 'utf8'))];
const pages = [...args.filter((one) => !one.startsWith('--')), ...(opt('pages') ? readFileSync(opt('pages'), 'utf8').split('\n').filter(Boolean) : [])];
const base = `http://127.0.0.1:${opt('port', '8590')}`;
const browser = await chromium.launch();
const all = new Map(); let looked = 0;

/** Runs in the browser: whether the page has come. */
const isThere = () => Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility());
for (const corner of opt('corners', 'ar-dark-1440').split(',')) {
    const [locale, theme, width] = corner.split('-');
    const context = await browser.newContext({ bypassCSP: true, locale, reducedMotion: 'reduce', viewport: { width: Number(width), height: Number(width) < 600 ? 844 : 900 }, hasTouch: Number(width) < 600 });
    if (opt('now')) await context.addInitScript({ content: onThatDay(opt('now')) });
    await context.addInitScript(({ token, locale: language, theme: ground }) => {
        sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', language); localStorage.setItem('premier.theme', ground);
    }, { token: tokens[opt('as', 'owner')], locale, theme });
    const queue = [...pages];
    await Promise.all(Array.from({ length: Number(opt('workers', 2)) }, async () => {
        while (queue.length > 0) {
            const path = queue.shift(), page = await context.newPage();
            try {
                await page.goto(base + path, { waitUntil: 'networkidle', timeout: 60_000 });
                await page.waitForFunction(isThere, null, { timeout: 30_000 });
                if (opt('press')) { await page.locator(opt('press')).first().click(); await page.waitForTimeout(500); }
                await page.evaluate(axe);
                const { violations, incomplete } = await page.evaluate(() => globalThis.axe.run(document, { resultTypes: ['violations', 'incomplete'] }));
                looked += 1;
                for (const [sure, some] of [[true, violations], [false, args.includes('--unsure') ? incomplete : []]]) for (const { id, impact, help, nodes } of some) for (const node of nodes) {
                    const key = `${sure ? '' : '? '}${id}`;
                    const one = all.get(key) ?? all.set(key, { impact, help, times: 0, on: new Set(), first: new Map() }).get(key);
                    one.times += 1; one.on.add(`${path} (${corner})`);
                    const mark = node.html.replace(/\s+/g, ' ').replace(/ data-v-\w+=""/g, '').slice(0, 170);
                    if (one.first.size < 6 && ![...one.first.keys()].some((other) => other.slice(0, 40) === mark.slice(0, 40))) one.first.set(mark, `${path}: ${(node.any[0] ?? node.all[0] ?? node.none[0])?.message.slice(0, 150) ?? ''}`);
                }
            } catch (error) { console.log(`${path} (${corner}): ${error.message.split('\n')[0].slice(0, 140)}`); }
            await page.close();
        }
    }));
    await context.close();
}
await browser.close();
console.log(`${looked} pages looked at, ${all.size} kinds of findings.`);
for (const [id, { impact, help, times, on, first }] of [...all].sort(([, a], [, b]) => b.on.size - a.on.size)) {
    console.log(`\n${id} [${impact}] ${help}: ${times} times on ${on.size} pages`);
    for (const [mark, where] of first) console.log(`  ${where}\n    ${mark}`);
    console.log(`  on ${[...new Set([...on].map((one) => one.split(' (')[0]))].join('  ')}`);
}
