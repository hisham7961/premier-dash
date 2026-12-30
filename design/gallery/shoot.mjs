// node design/gallery/shoot.mjs OUT [section …]     every section in Arabic dark, Arabic light and English light, at 1440 and 375
//   Movement is off, so that a picture shows where a drawing ends and not how far it has come.
//   LOOKS=ar-dark WIDTHS=1440 node … narrows it, SCALE=2 takes them twice as fine. FONTS=… names the folder of the fonts.
import { createRequire } from 'node:module'; import { mkdir } from 'node:fs/promises'; import { fileURLToPath, pathToFileURL } from 'node:url';
const web = createRequire(new URL('../../backend/package.json', import.meta.url)), { chromium } = createRequire('/')('playwright');
const { createServer } = await import(pathToFileURL(web.resolve('vite')));
const config = (await import('./vite.config.mjs')).default;
const [out, ...only] = process.argv.slice(2), looks = (process.env.LOOKS || 'ar-dark,ar-light,en-light').split(','), widths = (process.env.WIDTHS || '1440,375').split(',').map(Number);
const server = await createServer({ ...config, server: { ...config.server, port: 0 }, logLevel: 'error' }); await server.listen();
const base = server.resolvedUrls.local[0], browser = await chromium.launch(); await mkdir(out, { recursive: true }); let wrong = 0;
for (const width of widths) for (const look of looks) {
  const page = await browser.newPage({ viewport: { width, height: 900 }, deviceScaleFactor: Number(process.env.SCALE) || (width < 500 ? 2 : 1), hasTouch: width < 500, reducedMotion: 'reduce' }), faults = new Set();
  page.on('console', (m) => ['error', 'warning'].includes(m.type()) && faults.add(m.text().slice(0, 300))); page.on('pageerror', (e) => faults.add(e.message.slice(0, 300)));
  page.setDefaultTimeout(300000); // All sections at once are slow to come while the machine has other work.
  await page.goto(`${base}#${look}${only.length ? `&${only.join(',')}` : ''}`); await page.waitForSelector('.g > section').catch((e) => { console.log([...faults].join('\n')); throw e; }); await page.evaluate(() => document.fonts.ready); await page.waitForTimeout(500);
  const wide = await page.evaluate(() => { const over = document.documentElement.scrollWidth - innerWidth; return over > 0 ? `${over}px wider than the window: ${[...document.querySelectorAll('.g *')].filter((e) => { const r = e.getBoundingClientRect(); return r.right > innerWidth + 1 || r.left < -1; }).slice(0, 4).map((e) => e.className?.baseVal ?? e.className).join(' | ')}` : ''; }); if (wide) faults.add(wide);
  for (const section of await page.$$('.g > section')) await section.screenshot({ path: `${out}/${await section.getAttribute('id')}-${look}-${width}.png` });
  if (faults.size) { wrong = 1; console.log(look, width, [...faults].slice(0, 6).join('\n   ')); } await page.close();
}
await browser.close(); await server.close(); process.exitCode = wrong;
