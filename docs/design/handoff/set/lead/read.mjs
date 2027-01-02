// read.mjs PORT PATH locale-width [WORD]: the words of a page (a stretch around WORD)
import { readFileSync } from 'node:fs';
import { createRequire } from 'node:module';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, corner, word] = process.argv.slice(2); const [locale, width] = corner.split('-');
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const p = await (await b.newContext({ viewport: { width: Number(width), height: 900 }, bypassCSP: true })).newPage();
await p.addInitScript(({ t, l }) => { localStorage.clear(); sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); }, { t: tokens.owner, l: locale });
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 60000 }).catch(() => {}); await p.waitForTimeout(600);
const text = (await p.evaluate(() => (document.querySelector('main') ?? document.body).innerText)).replace(/\s*\n\s*/g, ' · ');
const at = word ? text.indexOf(word) : 0; console.log(text.length, at, text.slice(Math.max(0, at - 300), Math.max(0, at - 300) + 1100));
await b.close();
