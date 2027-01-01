import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const token = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')).owner, b = await chromium.launch(), [path, words, shot] = process.argv.slice(2);
const c = await b.newContext({ locale: 'en', reducedMotion: 'reduce', viewport: { width: 1440, height: 1200 } }); await c.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'en'); localStorage.setItem('premier.theme', 'light'); }, token);
const p = await c.newPage(); await p.goto(`http://127.0.0.1:8560${path}`, { waitUntil: 'networkidle', timeout: 40000 }); await p.waitForTimeout(500);
const text = (await p.locator('main').innerText()).replace(/[\u2066-\u2069]/g, '').split('\n').filter((l) => l.trim());
text.forEach((l, i) => { if (l.includes(words)) console.log(i, '|', text.slice(Math.max(0, i - 3), i + 2).join(' ⏎ ').slice(0, 420)); });
if (shot) await p.screenshot({ path: shot, clip: { x: 0, y: 0, width: 1440, height: 1100 } }); await b.close();
