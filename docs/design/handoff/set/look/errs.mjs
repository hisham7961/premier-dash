// errs.mjs PORT PATH [LANG] [W] : what the browser says went wrong while a page came (FIRST=1: the house of the first day)
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, locale = 'ar', w = '1440'] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync(process.env.FIRST ? '/tmp/premier-v4/tmp/design/tokens-first.json' : '/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ bypassCSP: true, viewport: { width: Number(w), height: 900 } });
await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); }, [tokens[process.env.AS ?? 'owner'].token ?? tokens[process.env.AS ?? 'owner'], locale]);
const p = await c.newPage(); p.on('pageerror', (e) => console.log('PAGEERROR', e.stack.slice(0, 900))); p.on('console', async (m) => { if (['error', 'warning'].includes(m.type())) console.log('CONSOLE', m.text().slice(0, 700)); });
p.on('request', (r) => { if (r.method() === 'POST' && /client|error/.test(r.url())) console.log('SENT', (r.postData() ?? '').slice(0, 1200)); });
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 90000 }).catch(() => {}); await p.waitForTimeout(4000);
console.log(await p.evaluate(() => (document.querySelector('main') ?? document.body).innerText.replace(/\s*\n\s*/g, ' · ').slice(0, 700)));
if (process.env.SHOT) await p.screenshot({ path: process.env.SHOT, fullPage: true });
await b.close();
