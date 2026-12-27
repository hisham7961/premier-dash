// Look at a direction. node shoot.mjs a OUT [page …]   pictures of web (1440x900) and phone (390x844), Arabic and English, light and dark
//                      node shoot.mjs a --measure       what the audit asks: place of the first figure, boxes, overflow, console, frames
import { createServer } from 'node:http'; import { readFile, mkdir } from 'node:fs/promises'; import { extname, join, normalize } from 'node:path'; import { fileURLToPath } from 'node:url'; import { createRequire } from 'node:module';
const { chromium } = createRequire('/')('playwright');
const here = fileURLToPath(new URL('.', import.meta.url)), type = { '.html': 'text/html; charset=utf-8', '.js': 'text/javascript', '.css': 'text/css', '.woff2': 'font/woff2', '.svg': 'image/svg+xml' };
const server = createServer(async (q, a) => { try { const p = normalize(decodeURIComponent(new URL(q.url, 'http://x').pathname)); const b = await readFile(join(here, p)); a.writeHead(200, { 'content-type': type[extname(p)] || 'application/octet-stream' }); a.end(b); } catch { a.writeHead(404); a.end(); } }).listen(0);
await new Promise((r) => server.once('listening', r)); const base = `http://127.0.0.1:${server.address().port}/`;
const [d, out, ...only] = process.argv.slice(2), pages = only.length ? only : ['home', 'finance', 'customers', 'agents'];
const browser = await chromium.launch(), views = { web: { width: 1440, height: 900 }, phone: { width: 390, height: 844 } };
const open = async (kind, hash, extra = {}) => { const p = await browser.newPage({ viewport: views[kind], ...extra }), wrong = []; p.on('console', (m) => m.type() === 'error' && wrong.push(m.text())); p.on('pageerror', (e) => wrong.push(e.message)); await p.goto(`${base}${d}/${kind}.html#${hash}`); await p.evaluate(() => document.fonts.ready); await p.waitForTimeout(900); return [p, wrong]; };
if (out === '--measure') {
  for (const kind of ['web', 'phone']) for (const page of pages) for (const lang of ['ar', 'en']) {
    const [p, wrong] = await open(kind, `${lang}-light-${page}`);
    const m = await p.evaluate(async () => {
      const seen = (e) => { const r = e.getBoundingClientRect(); return r.width > 0 && r.height > 0; };
      const big = [...document.querySelectorAll('bdi.n')].filter((e) => seen(e) && parseFloat(getComputedStyle(e).fontSize) >= 28).map((e) => Math.round(e.getBoundingClientRect().top)).filter((y) => y >= 0);
      const boxes = [...document.querySelectorAll('body *')].filter((e) => { const r = e.getBoundingClientRect(), s = getComputedStyle(e); return seen(e) && r.top < innerHeight && r.width > 180 && r.height > 70 && parseFloat(s.borderRadius) > 2 && (s.borderTopWidth !== '0px' || s.boxShadow !== 'none' || s.backgroundColor !== 'rgba(0, 0, 0, 0)'); }).length;
      const sizes = new Set([...document.querySelectorAll('body *')].filter((e) => seen(e) && [...e.childNodes].some((n) => n.nodeType === 3 && n.data.trim())).map((e) => getComputedStyle(e).fontSize));
      let frames = 0; const t0 = performance.now(), gaps = []; let last = t0; await new Promise((r) => { const f = (n) => { frames++; gaps.push(n - last); last = n; n - t0 < 1500 ? requestAnimationFrame(f) : r(); }; requestAnimationFrame(f); [...document.querySelectorAll('[data-period]')].at(-1)?.click(); });
      return { figureAt: big.length ? Math.min(...big) : null, boxes, sizes: sizes.size, small: [...sizes].filter((s) => parseFloat(s) < 12), wide: document.documentElement.scrollWidth - innerWidth, tall: document.documentElement.scrollHeight, fps: Math.round(frames / 1.5), worst: Math.round(Math.max(...gaps)) };
    });
    console.log(kind, page, lang, JSON.stringify(m), wrong.length ? `ERRORS ${wrong.slice(0, 2).join(' | ').slice(0, 200)}` : ''); await p.close();
  }
} else {
  await mkdir(out, { recursive: true });
  const jobs = ['web', 'phone'].flatMap((kind) => pages.flatMap((page) => ['ar-light', 'ar-dark', 'en-light'].map((look) => [kind, page, look])));
  const hand = async () => { for (let j; (j = jobs.shift());) { const [kind, page, look] = j, [p, wrong] = await open(kind, `${look}-${page}`, { deviceScaleFactor: +(process.env.DPR || 1) }); await p.screenshot({ path: join(out, `${d}-${kind}-${page}-${look}.png`) }); if (wrong.length) console.log(page, look, wrong[0].slice(0, 200)); await p.close(); } };
  await Promise.all([hand(), hand(), hand()]);
}
await browser.close(); server.close();
