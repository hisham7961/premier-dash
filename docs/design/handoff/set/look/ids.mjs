// ids.mjs PORT PATH LANG W ['PRESS'…] : ids that stand twice, once the page is there and after each press
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, locale, w, ...presses] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: Number(w), height: 900 }, reducedMotion: 'reduce' });
await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); }, [tokens[process.env.AS ?? 'owner'], locale]);
const p = await c.newPage();
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {}); await p.locator('main button').nth(3).waitFor({ timeout: 40000 }).catch(() => console.log('few buttons')); await p.waitForTimeout(2500);
const twice = () => p.evaluate(() => { const all = {}; for (const el of document.querySelectorAll('[id]')) (all[el.id] ??= []).push(el.outerHTML.slice(0, 150)); return Object.entries(all).filter(([, x]) => x.length > 1).map(([id, x]) => `${id}: ${x.join('  ||  ')}`); });
console.log('opened:', await twice());
const all = presses.length ? presses : await p.evaluate(() => [...document.querySelectorAll('main button:not([type=submit]), main summary, main [role=tab]')].filter((el) => el.checkVisibility() && !el.matches(':disabled')).map((el) => (el.getAttribute('aria-label') || el.textContent).replace(/\s+/g, ' ').trim()));
console.log('to press:', all.join(' | ').slice(0, 700));
for (const one of [...new Set(all)].slice(0, 40)) {
  await p.getByRole('button', { name: one, exact: true }).or(p.getByRole('tab', { name: one, exact: true })).or(p.locator('summary', { hasText: one })).first().click({ timeout: 2500 }).catch(() => {});
  await p.waitForTimeout(900); const now = await twice(); if (now.length) { console.log(`after "${one}":`, now); break; }
  await p.keyboard.press('Escape'); await p.waitForTimeout(200);
  if (!p.url().includes(path)) { await p.goto(`http://127.0.0.1:${port}${path}`); await p.waitForTimeout(4000); }
}
await b.close();
