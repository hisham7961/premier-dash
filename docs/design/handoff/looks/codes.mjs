// codes.mjs PORT SELECTOR CORNER OUTDIR [/regex of view/] : the views of the connected companies whose tables still show a code of a source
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
  const k = [...new Set((await p.locator('main').innerText()).match(/\b[a-z]+(?:_[a-z0-9]+)+\b/g) ?? [])]; if (k.length) console.log(v, k.slice(0, 6).join(' ')); } }));
await b.close();
