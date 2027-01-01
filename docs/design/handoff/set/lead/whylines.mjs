// whylines.mjs PORT FILE OUT : on which pages the leading piece says why a figure is not known, and whether the page says the same sentence elsewhere too
import { createRequire } from 'node:module'; import { readFileSync, appendFileSync, writeFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, file, out] = process.argv.slice(2), token = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8')).owner;
const paths = readFileSync(file, 'utf8').split('\n').filter(Boolean); writeFileSync(out, '');
const browser = await chromium.launch(); let at = 0, seen = 0;
const look = () => { const whys = [...document.querySelectorAll('.area__why')]; if (!whys.length) return null; const body = document.querySelector('main')?.innerText.replace(/[\u2066-\u2069]/g, '') ?? ''; return whys.map((w) => w.innerText.replace(/[\u2066-\u2069]/g, '').split('\n').filter(Boolean)).flat().map((line) => { const told = line.slice(line.indexOf(': ') + 2).split(' · ')[0]; return { line, times: body.split(told).length - 1 }; }); };
await Promise.all(Array.from({ length: 3 }, async () => {
  const context = await browser.newContext({ bypassCSP: true, locale: 'en', reducedMotion: 'reduce', viewport: { width: 1440, height: 1200 } });
  await context.addInitScript((t) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', 'en'); localStorage.setItem('premier.theme', 'light'); }, token);
  while (at < paths.length) { const path = paths[at++], page = await context.newPage(); try { await page.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'networkidle', timeout: 45000 }); await page.waitForFunction(() => Boolean(document.querySelector('main, form')?.innerText.trim()) && ![...document.querySelectorAll('[aria-busy="true"]')].some((el) => el.checkVisibility()), null, { timeout: 20000 }); await page.waitForTimeout(200); const said = await page.evaluate(look); seen++; if (said) for (const { line, times } of said) appendFileSync(out, `${times}\t${path}\t${line}\n`); } catch (e) { appendFileSync(out, `!\t${path}\t${String(e.message).slice(0, 80)}\n`); } await page.close(); }
}));
appendFileSync(out, `# ${seen} of ${paths.length}\n`); await browser.close();
