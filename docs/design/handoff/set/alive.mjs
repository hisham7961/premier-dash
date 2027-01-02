// alive.mjs PORT CORNER OUT FILE [N] : opens every address of FILE on the built site (xserve.sh), N at a time (3), and says which do not answer any more.
// A part that draws itself over and over is stopped by Vue in the source (dev.sh) and not in the built site: there the page hangs, and no picture, no test and no proof by words names why.
// One line a page that is not in order: HANGS (no answer within eight seconds after it came), or the faults it threw.
import { createRequire } from 'node:module'; import { readFileSync, writeFileSync, appendFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, corner, out, file, many = '3'] = process.argv.slice(2); const [locale, theme, w] = corner.split('-'); const narrow = Number(w) < 600;
const paths = [...new Set(readFileSync(file, 'utf8').split('\n').map((l) => l.trim().split(/\s+/)[0]).filter((l) => l.startsWith('/')))];
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const within = (work, ms) => Promise.race([work, new Promise((done) => { setTimeout(() => done('HANGS'), ms); })]);
writeFileSync(out, ''); let at = 0; let opened = 0; let bad = 0;
await Promise.all(Array.from({ length: Number(many) }, async () => {
  let b = null; let n = 0;
  while (at < paths.length) {
    const path = paths[at++]; if (n++ % 30 === 0) { await b?.close(); b = await chromium.launch(); }
    const c = await b.newContext({ bypassCSP: true, viewport: { width: Number(w), height: narrow ? 844 : 900 }, isMobile: narrow, hasTouch: narrow, colorScheme: theme });
    await c.addInitScript(([t, l, th]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, [tokens.owner, locale, theme]);
    const faults = [];
    try {
      const p = await c.newPage(); p.on('pageerror', (e) => faults.push(String(e).slice(0, 160))); p.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) faults.push(m.text().slice(0, 160)); });
      await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 15000 }).catch(() => {});
      const said = await within(p.evaluate(() => document.querySelector('main')?.innerText.length ?? 0), 8000); opened += 1;
      if (said === 'HANGS') { faults.unshift('HANGS'); await b.close().catch(() => {}); b = await chromium.launch(); n = 1; } else if (said < 40) faults.unshift(`SAYS NOTHING (${said})`);
    } catch (error) { faults.push(`? ${String(error).slice(0, 100)}`); }
    if (faults.length > 0) { bad += 1; appendFileSync(out, `${path}\t${[...new Set(faults)].slice(0, 3).join(' || ')}\n`); }
    await Promise.race([c.close().catch(() => {}), new Promise((done) => { setTimeout(done, 3000); })]);
  }
  await b?.close().catch(() => {});
}));
console.log(`${opened} of ${paths.length} pages opened, ${bad} not in order`);
