// cut.mjs PORT LANG OUT ADDRESSES-FILE : on which pages a choice in the bar has less room than it needs, in five windows
import { createRequire } from 'node:module'; import { readFileSync, appendFileSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const t = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json','utf8')).owner;
const [port, lang, out, file] = process.argv.slice(2); const paths = readFileSync(file, 'utf8').split('\n').map((x) => x.trim()).filter(Boolean);
writeFileSync(out, '');
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: 1440, height: 900 }, locale: lang, reducedMotion: 'reduce' });
await c.addInitScript(([t, lang]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', lang); localStorage.setItem('premier.theme','dark'); }, [t, lang]);
const next = [...paths];
await Promise.all([0, 1].map(async () => { const p = await c.newPage(); let path;
  while ((path = next.shift())) {
    try { await p.setViewportSize({ width: 1440, height: 900 }); await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 30000 }).catch(() => {}); await p.waitForTimeout(300);
      for (const w of [1920, 1680, 1440, 1240, 1024]) { await p.setViewportSize({ width: w, height: 900 }); await p.waitForTimeout(120);
        const said = await p.evaluate(() => { const s = document.querySelector('#bar-scope'); if (!s || s.children.length === 0) return null; const cut = [];
          for (const e of [s, ...s.querySelectorAll('*')]) { if (!e.matches('.sr-only, .company__name') && e.scrollWidth > e.clientWidth + 3 && e.clientWidth > 0 && getComputedStyle(e).overflowX !== 'visible' && getComputedStyle(e).display !== 'inline') cut.push(`${e.tagName.toLowerCase()}.${String(e.className?.baseVal ?? e.className).split(' ')[0]} ${e.clientWidth}<${e.scrollWidth}`); }
          const r = s.getBoundingClientRect(), bar = s.closest('.bar')?.getBoundingClientRect(); if (bar && (r.left < bar.left - 1 || r.right > bar.right + 1)) cut.push('out of the bar'); return { n: s.children.length, cut }; });
        if (said?.cut.length) appendFileSync(out, `${path}\t${w}\t${said.n}\t${said.cut.join('; ')}\n`); } }
    catch (e) { appendFileSync(out, `${path}\tERROR ${String(e).slice(0, 80)}\n`); } } }));
appendFileSync(out, 'END\n'); await b.close();
