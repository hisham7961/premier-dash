// having.mjs PORT SELECTOR CORNER OUTDIR [/regex of view/] : every view of the connected companies that has SELECTOR, its size, a picture of it
import { createRequire } from 'node:module'; import { readFileSync, mkdirSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, sel, corner, out, only = '.'] = process.argv.slice(2); mkdirSync(out, { recursive: true });
const t = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')).owner;
const src = readFileSync(new URL('./views-enterprise.txt', import.meta.url), 'utf8').trim().split('\n').filter((v) => new RegExp(only).test(v));
const [lang, theme, w, h] = corner.split('-'); const b = await chromium.launch();
const c = await b.newContext({ bypassCSP: true, reducedMotion: 'reduce', locale: lang, viewport: { width: +w, height: +(h ?? 900) } });
await c.addInitScript(([t, l, th]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, [t, lang, theme]);
const q = [...src]; await Promise.all([1, 2, 3].map(async () => { const p = await c.newPage(); while (q.length) { const v = q.shift(); const a = v.split('.')[0];
  await p.goto(`http://127.0.0.1:${port}/enterprise${a === 'tower' ? '' : '/' + a}?view=${v}`); await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(400);
  const e = p.locator(sel).first(); if (await e.count()) { const x = await e.boundingBox(); const f = `${out}/${v}.png`; await e.screenshot({ path: f }); console.log(v, Math.round(x.width) + 'x' + Math.round(x.height)); } } }));
await b.close();
