// sweep.mjs PORT CORNER OUT FILE : what moves on each page of a list while it comes; one line a page: sum, then what moved most
import { createRequire } from 'node:module'; import { readFileSync, writeFileSync, appendFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, corner, out, file] = process.argv.slice(2); const [locale, theme, w] = corner.split('-'); const narrow = Number(w) < 600;
const paths = readFileSync(file, 'utf8').split('\n').map((l) => l.trim().split(/\s+/)[0]).filter((l) => l.startsWith('/'));
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
writeFileSync(out, '');
let b = await chromium.launch(); let n = 0;
for (const path of paths) {
  if (n++ % 40 === 39) { await b.close(); b = await chromium.launch(); }
  const c = await b.newContext({ bypassCSP: true, viewport: { width: Number(w), height: narrow ? 844 : 900 }, isMobile: narrow, hasTouch: narrow, colorScheme: theme });
  await c.addInitScript(([t, l, th]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th);
    window.__s = []; const name = (n) => { if (!n || n.nodeType !== 1) return n?.nodeName ?? 'gone'; const p = n.closest?.('.piece, section, header, nav'); return `${n.tagName.toLowerCase()}.${[...n.classList].slice(0, 2).join('.')}${p && p !== n ? ` in ${p.tagName.toLowerCase()}.${[...p.classList].slice(0, 2).join('.')}` : ''}`; };
    new PerformanceObserver((list) => { for (const e of list.getEntries()) window.__s.push({ at: Math.round(e.startTime), v: e.value, had: e.hadRecentInput, src: e.sources.slice(0, 3).map((s) => `${name(s.node)} ${[s.previousRect.x, s.previousRect.y, s.previousRect.width, s.previousRect.height].map(Math.round)}>${[s.currentRect.x, s.currentRect.y, s.currentRect.width, s.currentRect.height].map(Math.round)}`) }); }).observe({ type: 'layout-shift', buffered: true });
  }, [tokens.owner, locale, theme]);
  try {
    const p = await c.newPage(); await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 12000 }).catch(() => {}); await p.waitForTimeout(700);
    const all = (await p.evaluate(() => window.__s)).filter((e) => !e.had); const sum = all.reduce((x, e) => x + e.v, 0); const most = all.sort((x, y) => y.v - x.v).slice(0, 2).filter((e) => e.v > 0.004);
    appendFileSync(out, `${sum.toFixed(3)}\t${path}\t${most.map((e) => `${e.v.toFixed(3)} at ${e.at}: ${e.src.join(' ; ')}`).join('  ||  ')}\n`);
  } catch (error) { appendFileSync(out, `?\t${path}\t${String(error).slice(0, 80)}\n`); }
  await c.close();
}
await b.close();
