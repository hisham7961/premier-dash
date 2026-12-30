// shift.mjs PORT CORNER PATH… : what moves on a page while it comes, and which pieces moved
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, corner, ...paths] = process.argv.slice(2); const [locale, theme, w] = corner.split('-'); const narrow = Number(w) < 600;
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch();
for (const path of paths) {
  const c = await b.newContext({ bypassCSP: true, viewport: { width: Number(w), height: narrow ? 844 : 900 }, isMobile: narrow, hasTouch: narrow, colorScheme: theme });
  await c.addInitScript(([t, l, th]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th);
    window.__s = []; const name = (n) => { if (!n || n.nodeType !== 1) return n?.nodeName ?? 'gone'; const p = n.closest?.('.piece, section, header, nav'); return `${n.tagName.toLowerCase()}.${[...n.classList].slice(0, 3).join('.')} in ${p ? `${p.tagName.toLowerCase()}.${[...p.classList].slice(0, 3).join('.')}` : ''}`; };
    new PerformanceObserver((list) => { for (const e of list.getEntries()) window.__s.push({ at: Math.round(e.startTime), v: e.value, had: e.hadRecentInput, src: e.sources.map((s) => `${name(s.node)}  ${[s.previousRect.x, s.previousRect.y, s.previousRect.width, s.previousRect.height].map(Math.round)} → ${[s.currentRect.x, s.currentRect.y, s.currentRect.width, s.currentRect.height].map(Math.round)}`) }); }).observe({ type: 'layout-shift', buffered: true });
  }, [tokens.owner, locale, theme]);
  const p = await c.newPage(); const s = await c.newCDPSession(p); if (process.env.SLOW) await s.send('Emulation.setCPUThrottlingRate', { rate: Number(process.env.SLOW) });
  await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(2500);
  const all = await p.evaluate(() => window.__s); console.log(`== ${path} ${corner} port ${port}: ${all.filter((e) => !e.had).reduce((n, e) => n + e.v, 0).toFixed(3)}`);
  for (const e of all.filter((e) => e.v > 0.002)) { console.log(`  ${e.at} ms ${e.v.toFixed(4)}`); for (const x of e.src) console.log(`      ${x}`); }
  await c.close();
}
await b.close();
