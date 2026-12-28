// node design/gallery/frames.mjs [name …]     how even the frames run while figures change and things move, in the built gallery
//   Every button that changes something is pressed six times; the frames of the 400 ms after each are timed.
import { createRequire } from 'node:module'; import { fileURLToPath, pathToFileURL } from 'node:url';
const web = createRequire(new URL('../../backend/package.json', import.meta.url)), { chromium } = createRequire('/')('playwright');
const { build, preview } = await import(pathToFileURL(web.resolve('vite')));
const config = (await import('./vite.config.mjs')).default;
await build({ ...config, logLevel: 'error' });
const server = await preview({ ...config, preview: { port: 0, host: '127.0.0.1' }, logLevel: 'error' });
const browser = await chromium.launch(), page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
await page.goto(`${server.resolvedUrls.local[0]}#ar-dark`); await page.waitForSelector('.g > section'); await page.waitForTimeout(800);
const kinds = await page.$$eval('[data-change], [data-move]', (all) => all.map((el) => (el.dataset.move ? `move ${el.dataset.move}` : `change ${el.closest('.g > section').id}`)));
const only = process.argv.slice(2);
for (const kind of new Set(kinds.filter((one) => only.length === 0 || only.some((part) => one.includes(part))))) {
  const [what, name] = kind.split(' '), css = what === 'move' ? `[data-move="${name}"]` : `#${name} [data-change]`, gaps = [];
  for (let turn = 0; turn < 6; turn += 1) {
    const all = page.locator(css), el = all.nth(turn % (await all.count())); await el.scrollIntoViewIfNeeded(); await page.waitForTimeout(120);
    gaps.push(...await el.evaluate((button) => new Promise((done) => { const at = []; const step = (now) => { at.push(now); if (now - at[0] < 400) requestAnimationFrame(step); else done(at.slice(1).map((one, i) => one - at[i])); }; requestAnimationFrame((now) => { at.push(now); button.click(); requestAnimationFrame(step); }); })));
  }
  gaps.sort((a, b) => a - b); const mean = gaps.reduce((a, b) => a + b, 0) / gaps.length;
  console.log(kind.padEnd(20), `${(1000 / mean).toFixed(1)} a second`, `95 of 100 within ${gaps[Math.floor(gaps.length * 0.95)].toFixed(1)} ms`, `longest ${gaps.at(-1).toFixed(1)} ms`, `late ${gaps.filter((one) => one > 25).length} of ${gaps.length}`);
}
await browser.close(); await server.close();
