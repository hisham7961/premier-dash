/**
 * tour.mjs OUT LIST.json COMBOS [WORKERS] — open every page of a list and write down what a machine can judge.
 *   LIST: [["name","/path",{…}], …]   COMBOS: ar-light-desktop,en-dark-phone,…
 * Faults: console errors, API answers of 4xx/5xx, a page wider than its window, a dictionary key, a code or
 * "undefined"/"NaN" in the words people read, and a sentence in English on an Arabic page.
 */
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { join } from 'node:path';
const [OUT, LIST, COMBOS, W = '4'] = process.argv.slice(2);
const BASE = process.env.SHOT_BASE ?? 'http://127.0.0.1:8098';
const tokens = JSON.parse(readFileSync(process.env.SHOT_TOKENS, 'utf8'));
const { chromium } = createRequire(import.meta.url)('playwright');
const SIZES = { desktop: { width: 1440, height: 1000 }, phone: { width: 390, height: 844 }, tablet: { width: 820, height: 1180 } };
mkdirSync(OUT, { recursive: true });
const browser = await chromium.launch();
const faults = [];
const jobs = JSON.parse(readFileSync(LIST, 'utf8')).flatMap(([name, path, opts = {}]) => COMBOS.split(',').map((c) => [name, path, opts, ...c.split('-')]));
const say = (shot, text) => faults.push(`${shot}: ${text}`);
async function one([name, path, opts, locale, theme, size]) {
  const shot = `${name}-${locale}-${theme}-${size}`;
  const context = await browser.newContext({ viewport: SIZES[size], locale, deviceScaleFactor: 1, reducedMotion: 'reduce' });
  const page = await context.newPage();
  page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) say(shot, `console ${m.text().slice(0, 300)}`); });
  page.on('pageerror', (e) => say(shot, `error ${e.message.slice(0, 300)}`));
  page.on('response', (r) => { if (r.url().includes('/api/') && r.status() >= 400) say(shot, `${r.status()} ${r.request().method()} ${new URL(r.url()).pathname}${new URL(r.url()).search.slice(0, 80)}`); });
  await page.addInitScript(({ token, language, chosen }) => {
    sessionStorage.setItem('premier.token', token); localStorage.setItem('premier.locale', language); localStorage.setItem('premier.theme', chosen);
  }, { token: tokens[opts.as ?? 'owner'], language: locale, chosen: theme });
  try {
    await page.goto(BASE + path, { waitUntil: 'networkidle', timeout: 45000 });
    await page.waitForTimeout(opts.settle ?? 400);
    for (const step of opts.click ?? []) { await page.locator(typeof step === 'string' ? step : step.selector).nth(step.nth ?? 0).click({ timeout: 5000 }); await page.waitForTimeout(700); }
    const seen = await page.evaluate((arabic) => {
      const out = [];
      const wide = document.documentElement.scrollWidth - window.innerWidth;
      if (wide > 1) out.push(`the page is ${wide}px wider than the window`);
      const root = document.querySelector('main') ?? document.body;
      const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
      const words = new Set();
      while (walk.nextNode()) {
        const node = walk.currentNode; const text = node.textContent.trim();
        if (!text || !node.parentElement || ['SCRIPT', 'STYLE'].includes(node.parentElement.tagName)) continue;
        if (node.parentElement.closest('code, pre, .mono, [data-code]')) continue;
        const box = node.parentElement.getBoundingClientRect(); if (box.width === 0) continue;
        if (/\bundefined\b|\bNaN\b|\[object |\bnull\b/.test(text)) words.add(`says "${text.slice(0, 90)}"`);
        if (/(^|\s)[a-z][A-Za-z]+(\.[a-z][A-Za-z_]+){1,5}(\s|$)/.test(text) && !/\.(com|org|gov|test|pdf|xml|json|example|kw|ae)\b/.test(text)) words.add(`key? "${text.slice(0, 90)}"`);
        if (/(^|\s)[a-z]+(_[a-z]+)+(\s|$|\.|,)/.test(text)) words.add(`code "${text.slice(0, 90)}"`);
        if (arabic && /[A-Za-z]{2,}(\s+[A-Za-z]{2,}){4,}/.test(text)) words.add(`english "${text.slice(0, 110)}"`);
        if (/\b\d{4}-\d{2}-\d{2}T\d/.test(text)) words.add(`raw time "${text.slice(0, 60)}"`);
      }
      return [...out, ...words];
    }, locale === 'ar');
    for (const s of seen) say(shot, s);
    await page.screenshot({ path: join(OUT, `${shot}.png`), fullPage: true });
  } catch (e) { say(shot, `did not open: ${e.message.split('\n')[0].slice(0, 200)}`); }
  await context.close();
}
await Promise.all(Array.from({ length: Number(W) }, async () => { while (jobs.length) await one(jobs.shift()); }));
await browser.close();
writeFileSync(join(OUT, '_faults.txt'), [...new Set(faults)].sort().join('\n') + '\n');
console.log(`${[...new Set(faults)].length} faults, see ${OUT}/_faults.txt`);
