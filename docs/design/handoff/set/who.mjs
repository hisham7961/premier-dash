// who.mjs READER=PATH … : what one reader finds on a page in the release before (8400) and now (AFTER, 8560): its words, what can be pressed, what can be filled in
import { createRequire } from 'node:module';
import { readFileSync } from 'node:fs';
const { onThatDay } = await import((process.env.TREE ?? process.cwd()) + '/tools/screens/looks/day.mjs');
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')), most = Number(process.env.N ?? 700);
const browser = await chromium.launch();
const isThere = () => Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility());
const look = () => {
    const main = document.querySelector('main') ?? document.body, said = (el) => (el.getAttribute('aria-label') ?? el.innerText ?? '').replace(/\s+/g, ' ').trim().slice(0, 60);
    const own = [...document.querySelectorAll('input, select, textarea, button, a[href]')].filter((el) => (main.contains(el) || el.closest('#bar-acts, #row-acts, #bar-scope, #row-scope, #bar-kept, #row-kept')) && el.checkVisibility());
    const text = main.innerText.replace(/[\u2066-\u2069]/g, ''); return { amounts: text.split('\n').flatMap((line) => (line.match(/\d[\d,]*\.\d{2,3}\b/g) ?? []).map((n) => `${n} «${line.trim().slice(0, 60)}»`)), at: location.pathname + location.search, words: main.innerText.replace(/\s+/g, ' ').trim(), acts: own.filter((el) => el.matches('button, a[href]')).map((el) => `${el.localName === 'a' ? '→' : ''}${said(el)}`), fields: own.filter((el) => el.matches('input, select, textarea')).map((el) => `${el.type}:${el.labels?.[0]?.innerText.trim().slice(0, 30) ?? said(el)}`) };
};
await Promise.all(process.argv.slice(2).map(async (ask) => {
    const [reader, ...rest] = ask.split('='), path = rest.join('='), out = [`\n######## ${reader} ${path}`];
    for (const [name, port] of [['BEFORE', 8400], ['NOW', process.env.AFTER ?? 8560]]) {
        const context = await browser.newContext({ bypassCSP: true, locale: 'en', reducedMotion: 'reduce', viewport: { width: 1440, height: 900 } });
        await context.addInitScript({ content: onThatDay('2027-01-01T06:00:00Z') });
        await context.addInitScript((token) => { sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', 'en'); localStorage.setItem('premier.theme', 'dark'); }, tokens[reader]);
        const page = await context.newPage(), refused = [];
        page.on('response', (one) => { if (one.status() >= 400 && one.url().includes('/api/')) refused.push(`${one.status()} ${new URL(one.url()).pathname.replace('/api/v1', '')}`); });
        try { await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }); await page.waitForFunction(isThere, null, { timeout: 30000 }); await page.waitForTimeout(500); const s = await page.evaluate(look); out.push(`-- ${name} ${s.at}${refused.length ? ` refused: ${[...new Set(refused)].join(', ')}` : ''}`, `   words: ${s.words.slice(0, most)}`, `   acts ${s.acts.length}: ${s.acts.slice(0, 30).join(' | ')}`, `   fields ${s.fields.length}: ${s.fields.slice(0, 14).join(' | ')}`, `   amounts ${s.amounts.length}: ${s.amounts.slice(-12).join(' ')}`); } catch (error) { out.push(`-- ${name}: ${error.message.split('\n')[0]}`); }
        await context.close();
    }
    console.log(out.join('\n'));
}));
await browser.close();
