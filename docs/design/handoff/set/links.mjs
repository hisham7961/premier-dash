// node links.mjs PORT PATH locale-width WORD: links of a page whose address or name holds WORD, with where they stand
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, corner, word] = process.argv.slice(2); const [locale, width] = corner.split('-');
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const p = await (await b.newContext({ viewport: { width: Number(width), height: 900 }, bypassCSP: true })).newPage();
await p.addInitScript(({ t, l }) => { localStorage.clear(); sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', 'light'); }, { t: tokens.owner, l: locale });
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {}); await p.waitForTimeout(800);
console.log(JSON.stringify(await p.evaluate((w) => [...document.querySelectorAll('a,button')].filter((a) => (a.getAttribute('href') ?? '').includes(w) || a.textContent.includes(w)).map((a) => ({ href: a.getAttribute('href'), text: a.textContent.replace(/\s+/g, ' ').trim().slice(0, 70), label: a.getAttribute('aria-label'), by: a.getAttribute('aria-labelledby'), cls: a.className.slice(0, 50), at: Math.round(a.getBoundingClientRect().top), w: Math.round(a.getBoundingClientRect().width) })), word), null, 0).replace(/\},/g, '},\n'));
await b.close();
