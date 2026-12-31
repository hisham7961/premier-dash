// shots.mjs : pages of both releases as a person sees them, at twice the density: owner/before|after/NAME.jpg
import { createRequire } from 'node:module'; import { readFileSync, mkdirSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const jobs = process.argv.slice(2).map((one) => one.split('|'));
const b = await chromium.launch();
for (const [side, port] of [['before', 8400], ['after', 8590]]) {
  mkdirSync(side, { recursive: true });
  for (const [name, path, corner] of jobs) {
    const [locale, theme, w] = corner.split('-'); const narrow = Number(w) < 600;
    const c = await b.newContext({ viewport: { width: Number(w), height: narrow ? 844 : 900 }, deviceScaleFactor: 2, colorScheme: theme, isMobile: narrow, hasTouch: narrow });
    await c.addInitScript(([t, l, th]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', th); }, [tokens.owner, locale, theme]);
    const p = await c.newPage(); await p.clock.setFixedTime?.(new Date('2026-12-30T06:00:00Z')).catch(() => {});
    await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle' }).catch(() => {}); await p.waitForTimeout(1800);
    await p.screenshot({ path: `${side}/${name}.jpg`, type: 'jpeg', quality: 86 }); await c.close(); console.log(side, name);
  }
}
await b.close();
