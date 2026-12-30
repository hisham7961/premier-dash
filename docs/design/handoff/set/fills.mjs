// fills.mjs PORT CORNER PATH [DEEP] : how the parts of a page stand while it comes, one line each time something changed (top + height; * waits for its answer, (h) has its place and is not seen yet). FROM="SELECTOR" begins there, CUT= cuts the lines.
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, corner, path, deep = '2'] = process.argv.slice(2); const [locale, theme, w] = corner.split('-'); const narrow = Number(w) < 600;
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ bypassCSP: true, viewport: { width: Number(w), height: narrow ? 844 : 900 }, isMobile: narrow, hasTouch: narrow, colorScheme: theme });
await c.addInitScript(([t, l, th, deep, from]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th);
  window.__f = []; window.__from = from; let last = '';
  const one = (n) => { const r = n.getBoundingClientRect(); return `${n.tagName.toLowerCase()}.${[...n.classList].slice(0, 3).join('.')}${n.hasAttribute('data-coming') ? '*' : ''}[${Math.round(r.top)}+${Math.round(r.height)}]${getComputedStyle(n).visibility === 'hidden' ? '(h)' : ''}`; };
  const FROM = window.__from; const all = (n, d) => [...n.children].filter((x) => x.getBoundingClientRect().height > 0).map((x) => one(x) + (d > 1 && x.children.length ? `{ ${all(x, d - 1)} }` : '')).join(' ');
  const look = () => { const body = FROM ? document.querySelector(FROM) : document.querySelector('main .body') ?? document.querySelector('main'); if (body) { const now = all(body, Number(deep)); if (now !== last) { last = now; window.__f.push([Math.round(performance.now()), now]); } } requestAnimationFrame(look); };
  requestAnimationFrame(look);
}, [tokens.owner, locale, theme, deep, process.env.FROM ?? '']);
const p = await c.newPage(); await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
for (const [at, now] of await p.evaluate(() => window.__f)) console.log(at, now.slice(0, Number(process.env.CUT ?? 700)));
await b.close();
