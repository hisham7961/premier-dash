// count.mjs PORT SELECTOR CORNER : counts a part on every view of the connected companies on the second day of a house (XDB=pd_second, first-day.sh)
import { createRequire } from 'node:module'; import { readFileSync, mkdirSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, sel, corner, out, only = '.'] = process.argv.slice(2); mkdirSync(out, { recursive: true });
const t = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens-first.json', 'utf8')).owner;
const src = readFileSync(new URL('./views-enterprise.txt', import.meta.url), 'utf8').trim().split('\n').filter((v) => new RegExp(only).test(v));
const [lang, theme, w, h] = corner.split('-'); const b = await chromium.launch();
const c = await b.newContext({ bypassCSP: true, reducedMotion: 'reduce', locale: lang, viewport: { width: +w, height: +(h ?? 900) } });
await c.addInitScript(([t, l, th]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, [t, lang, theme]);
const q = [...src]; await Promise.all([1, 2, 3].map(async () => { const p = await c.newPage(); while (q.length) { const v = q.shift(); const a = v.split('.')[0];
  await p.goto(`http://127.0.0.1:${port}/enterprise${a === 'tower' ? '' : '/' + a}?view=${v}`); await p.waitForLoadState('networkidle').catch(() => {}); await p.waitForTimeout(400);
  const k = await p.locator(sel).count(); console.log(v, k); } }));
await b.close();
