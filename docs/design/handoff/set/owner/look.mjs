import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const b = await chromium.launch();
for (const [name, width, height, scheme, full] of [['d', 1440, 900, 'light', true], ['p', 390, 844, 'dark', true]]) {
  const c = await b.newContext({ viewport: { width, height }, colorScheme: scheme }), p = await c.newPage();
  p.on('pageerror', (e) => console.log('fault', e.message));
  await p.goto(`file://${readFileSync('/tmp/premier-v4/scratchpad', 'utf8').trim()}/owner/gallery/index.html`); await p.waitForTimeout(900);
  const wide = await p.evaluate(() => [document.documentElement.scrollWidth, innerWidth, document.documentElement.scrollHeight]); console.log(name, wide);
  await p.evaluate(async () => { for (let y = 0; y < document.body.scrollHeight; y += 500) { scrollTo(0, y); await new Promise((r) => setTimeout(r, 60)); } scrollTo(0, 0); });
  await p.screenshot({ path: `look-${name}.jpg`, type: 'jpeg', quality: 70, fullPage: full });
  if (name === 'd') { await p.click('[data-big="legal"]'); await p.waitForTimeout(300); await p.screenshot({ path: 'look-big.jpg', type: 'jpeg', quality: 60 }); }
  await c.close();
}
await b.close();
