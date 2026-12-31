// say.mjs PORT PATH LANG W ['WORDS TO PRESS'…] : what a page says once it has come, and after each press. AS=reader CUT=chars FROM=chars GREP=regex (only lines that match, with the press)
import { createRequire } from 'node:module'; import { readFileSync } from 'node:fs';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const [port, path, locale, w, ...presses] = process.argv.slice(2);
const tokens = JSON.parse(readFileSync('/tmp/premier-v4/tmp/design/tokens.json', 'utf8'));
const b = await chromium.launch(); const c = await b.newContext({ viewport: { width: Number(w), height: 900 }, isMobile: Number(w) < 600, hasTouch: Number(w) < 600 });
await c.addInitScript(([t, l]) => { sessionStorage.setItem('premier.token', t); localStorage.setItem('premier.locale', l); localStorage.setItem('premier.theme', 'light'); }, [tokens[process.env.AS ?? 'owner'].token ?? tokens[process.env.AS ?? 'owner'], locale]);
const p = await c.newPage(); const asked = []; p.on('request', (r) => { if (r.url().includes('/api/')) asked.push(`${r.method()} ${new URL(r.url()).pathname.replace('/api/v1', '')}${decodeURIComponent(new URL(r.url()).search)}`); });
const read = () => p.evaluate(() => [...document.querySelectorAll('main, [role=dialog], dialog[open]')].map((n) => n.innerText).join('\n---\n').replace(/[\u2066-\u2069\u200e\u200f]/g, '').replace(/\n{2,}/g, '\n'));
const still = async (ms = 45000) => { const from = Date.now(); let was = '', since = Date.now(); while (Date.now() - from < ms) { const now = await read(); if (now !== was || now.length < 150) { was = now; since = Date.now(); } else if (Date.now() - since > 1800) break; await p.waitForTimeout(300); } return was; };
const show = (text) => process.env.GREP ? text.split('\n').filter((l) => new RegExp(process.env.GREP).test(l)).join('\n') : text.slice(Number(process.env.FROM ?? 0), Number(process.env.FROM ?? 0) + Number(process.env.CUT ?? 2500));
await p.goto(`http://127.0.0.1:${port}${path}`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(() => {});
console.log(`== ${port}${path} ${locale} ${w}\n${show(await still())}`);
for (const words of presses) {
  asked.length = 0; const exact = words.startsWith('='), say = exact ? words.slice(1) : words;
  const at = words.startsWith('css:') ? p.locator(words.slice(4)).first() : p.getByRole('button', { name: say, exact }).or(p.getByRole('tab', { name: say, exact })).or(p.getByRole('link', { name: say, exact })).or(p.getByText(say, { exact })).first();
  await at.click({ timeout: 8000 }).catch((e) => console.log('NOT PRESSED', words, String(e).split('\n')[0]));
  console.log(`\n-- after "${words}"\n${show(await still())}\nasked: ${asked.slice(0, 6).join(' | ')}`);
}
if (process.env.SHOT) await p.screenshot({ path: process.env.SHOT, fullPage: true });
await b.close();
